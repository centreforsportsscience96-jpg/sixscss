import { after, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import type { AddressInfo } from 'node:net';
import { groupBookingProblem } from '../src/lib/groupSessions';

const booking = { departmentId: 1, staffId: 2, date: '2099-06-10', time: '10:00', patientIds: [1, 2], capacity: 2 };

test('a group booking needs its patients, specialist and a big enough maximum', () => {
  assert.equal(groupBookingProblem(booking), null);
  assert.match(groupBookingProblem({ ...booking, capacity: 1 })!, /maximum for this group is 1/);
  assert.match(groupBookingProblem({ ...booking, capacity: 0 })!, /between 1 and 200/);
  assert.match(groupBookingProblem({ ...booking, patientIds: [] })!, /at least one/);
  assert.match(groupBookingProblem({ ...booking, patientIds: [1, -5] })!, /not saved yet/);
  assert.match(groupBookingProblem({ ...booking, staffId: 0 })!, /specialist/);
});

// A pretend Supabase, so the portal's booking can be tried without a database
let refusal: string | null = null;
let requestFails = false;
let calls: { method: string; table: string; body: any }[] = [];
const rows: Record<string, any> = {
  registrations: { id: 5, full_name: 'Pat', category: 'Athlete', allotted_staff_id: 2, allotted_department_id: 1 },
  departments: [{ id: 1, name: 'Physiotherapy' }],
  staff: [{ id: 2, full_name: 'Sam', primary_department_id: 1 }],
};
const server = createServer((req, res) => {
  let raw = '';
  req.on('data', (c) => (raw += c));
  req.on('end', () => {
    const table = String(req.url).split('?')[0].split('/').pop()!;
    const body = raw ? JSON.parse(raw) : null;
    const send = (status: number, value: unknown) => {
      res.writeHead(status, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify(value));
    };
    if (req.method !== 'GET' && !String(req.url).includes('/rpc/')) calls.push({ method: req.method!, table, body });
    if (req.method === 'POST' && table === 'session_allocations')
      return refusal ? send(400, { code: 'P0001', message: refusal }) : send(201, { id: 77 });
    if (req.method === 'POST' && table === 'appointment_requests')
      return requestFails ? send(500, { code: 'XX000', message: 'down' }) : send(201, { id: 88 });
    if (String(req.url).includes('/rpc/')) return send(200, null);
    const value = rows[table] ?? [];
    const single = String(req.headers.accept).includes('vnd.pgrst.object');
    return send(200, single && Array.isArray(value) ? value[0] ?? null : value);
  });
});
after(() => server.close());

test('the portal books the usual specialist, or asks the HOD when the rules refuse them', async () => {
  await new Promise<void>((done) => server.listen(0, '127.0.0.1', done));
  process.env.SUPABASE_URL = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
  process.env.SUPABASE_ANON_KEY = 'test';
  process.env.SUPABASE_SERVICE_ROLE_KEY = 'test';
  const { submitAppointmentRequestHandler } = await import('../server/portalApi.js');
  const submit = async () => {
    calls = [];
    return submitAppointmentRequestHandler(
      { role: 'Visitor', profile: { registration_id: 5 } },
      { department_id: 1, requested_date: '2099-06-10', slot_start: '10:00' }
    );
  };
  const wrote = (method: string, table: string) => calls.some((c) => c.method === method && c.table === table);

  let res: any = await submit();
  assert.equal(res.json.status, 'auto_assigned');
  assert.ok(wrote('PATCH', 'registrations'));

  refusal = 'Sam cannot be booked at 10:00 AM: Busy at 10:00 AM.';
  res = await submit();
  assert.equal(res.json.status, 'pending');
  assert.ok(!wrote('PATCH', 'registrations'), 'the patient record must not show a booking that was refused');
  assert.equal(calls.find((c) => c.table === 'appointment_requests')!.body.record_payload.assigned_staff_id, null);

  refusal = 'This patient already has an appointment at 10:00 AM on that day.';
  res = await submit();
  assert.equal(res.status, 409);
  assert.ok(!wrote('POST', 'appointment_requests'));

  refusal = null;
  requestFails = true;
  res = await submit();
  assert.equal(res.status, 500);
  assert.ok(wrote('DELETE', 'session_allocations'), 'no half-saved booking is left behind');
});

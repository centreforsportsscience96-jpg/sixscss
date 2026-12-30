import { test } from 'node:test';
import assert from 'node:assert/strict';
import { persistReassignment, persistWaitlist } from '../src/lib/appointmentPersistence';
import {
  findOwnReportForSession,
  isReportAuthor,
  resolveModuleDepartment,
  resolveReportLink,
  sessionReportAction,
} from '../src/lib/reportOwnership';

const RAVI = 7;
const PRIYA = 8;
const DEPARTMENTS = [
  { id: 1, name: 'Physiotherapy & Rehabilitation' },
  { id: 3, name: 'Strength & Conditioning' },
];

/** Just enough of the Supabase client to apply filtered updates to in-memory rows. */
function fakeClient(tables: Record<string, any[]>, failOn?: string) {
  return {
    from: (table: string) => ({
      update: (changes: any) => {
        const filters: Array<(r: any) => boolean> = [];
        const run = () => {
          if (failOn === table) return { data: null, error: { message: 'permission denied' } };
          const hit = tables[table].filter((r) => filters.every((f) => f(r)));
          hit.forEach((r) => Object.assign(r, changes));
          return { data: hit.map((r) => ({ id: r.id })), error: null };
        };
        const q: any = {
          eq: (c: string, v: any) => (filters.push((r) => r[c] === v), q),
          is: (c: string, v: any) => (filters.push((r) => (r[c] ?? null) === v), q),
          not: (c: string, _op: string, list: string) =>
            (filters.push((r) => !list.slice(1, -1).split(',').includes(r[c])), q),
          select: async () => run(),
          then: (ok: any, no: any) => Promise.resolve(run()).then(ok, no),
        };
        return q;
      },
    }),
  };
}

const appointment = (extra = {}): any => ({
  id: 4, registration_id: 50, staff_id: RAVI, department_id: 1, status: 'scheduled',
  scheduled_date: '2027-01-05', scheduled_time: '10:00:00', ...extra,
});
const registration = (extra = {}): any => ({
  id: 50, allotted_staff_id: RAVI, appointment_date: '2027-01-05', appointment_time: '10:00:00', ...extra,
});

test('reassigning moves the appointment, and the patient slot that points at it', async () => {
  const db = { session_allocations: [appointment()], registrations: [registration()] };
  const res = await persistReassignment(fakeClient(db), appointment(), { id: PRIYA, full_name: 'Priya' }, 'Leave');
  assert.equal(res.success, true);
  assert.equal(db.session_allocations[0].staff_id, PRIYA);
  assert.equal(db.session_allocations[0].reassigned_from_staff_id, RAVI);
  assert.equal(db.session_allocations[0].department_id, 1);
  assert.equal(db.registrations[0].allotted_staff_id, PRIYA);
});

test('reassigning a later appointment leaves the patient\'s current slot alone', async () => {
  const db = { session_allocations: [appointment()], registrations: [registration({ appointment_date: '2027-01-02' })] };
  await persistReassignment(fakeClient(db), appointment(), { id: PRIYA, full_name: 'Priya' }, 'Leave');
  assert.equal(db.registrations[0].allotted_staff_id, RAVI);
});

test('a second admin working from an old screen cannot overwrite the first reassignment', async () => {
  const db = { session_allocations: [appointment({ staff_id: PRIYA })], registrations: [registration()] };
  const res = await persistReassignment(fakeClient(db), appointment(), { id: 9, full_name: 'Third' }, 'Leave');
  assert.equal(res.success, false);
  assert.equal(db.session_allocations[0].staff_id, PRIYA);
  assert.equal(db.registrations[0].allotted_staff_id, RAVI);
});

test('completed and cancelled appointments cannot be reassigned or waitlisted', async () => {
  for (const status of ['completed', 'cancelled']) {
    const db = { session_allocations: [appointment({ status })], registrations: [registration()] };
    assert.equal((await persistReassignment(fakeClient(db), appointment(), { id: PRIYA, full_name: 'P' }, 'x')).success, false);
    assert.equal((await persistWaitlist(fakeClient(db), appointment(), 'x')).success, false);
    assert.equal(db.session_allocations[0].status, status);
  }
});

test('a database refusal is reported, not shown as success', async () => {
  const db = { session_allocations: [appointment()], registrations: [registration()] };
  const res = await persistReassignment(fakeClient(db, 'session_allocations'), appointment(), { id: PRIYA, full_name: 'P' }, 'x');
  assert.equal(res.success, false);
  assert.match(res.message || '', /permission denied/);
});

test('an appointment with no specialist yet can be given one', async () => {
  const db = { session_allocations: [appointment({ staff_id: null })], registrations: [registration()] };
  const res = await persistReassignment(fakeClient(db), appointment({ staff_id: null }), { id: PRIYA, full_name: 'P' }, 'x');
  assert.equal(res.success, true);
  assert.equal(db.session_allocations[0].staff_id, PRIYA);
});

test('a replacement cannot change earlier reports but can write a new one', () => {
  assert.equal(isReportAuthor({ id: 1, specialist_id: RAVI }, PRIYA), false);
  assert.equal(isReportAuthor({ id: 1, specialist_id: RAVI }, RAVI), true);
  assert.equal(isReportAuthor({ specialist_id: PRIYA }, PRIYA), true);
  assert.equal(isReportAuthor(null, PRIYA), true);
});

test('new reports take the open appointment; saved reports keep their own', () => {
  const open = { sessionAllocationId: 4, departmentId: 1 };
  assert.deepEqual(resolveReportLink(null, open), { appointmentId: 4, departmentId: 1 });
  assert.deepEqual(resolveReportLink({ id: 9, appointment_id: 2, department_id: 3 }, open), { appointmentId: 2, departmentId: 3 });
  assert.deepEqual(resolveReportLink({ id: 9, session_allocation_id: 2, department_id: 1 }, open), { appointmentId: 2, departmentId: 1 });
  assert.deepEqual(resolveReportLink({ id: 9, department_id: 1 }, open), { appointmentId: null, departmentId: 1 });
});

test('opening an appointment finds only its own report by this specialist', () => {
  const reports = [
    { id: 1, specialist_id: RAVI, appointment_id: 4 },
    { id: 2, specialist_id: PRIYA, appointment_id: 3 },
    { id: 3, specialist_id: PRIYA, session_allocation_id: 4 },
  ];
  assert.equal(findOwnReportForSession(reports, 4, PRIYA)?.id, 3);
  assert.equal(findOwnReportForSession(reports, 5, PRIYA), undefined);
  assert.equal(findOwnReportForSession(reports, null, PRIYA), undefined);
});

test('work done in another department\'s module is not filed under the open appointment', () => {
  assert.deepEqual(resolveModuleDepartment(DEPARTMENTS, 1, 'physio'), { departmentId: 1, matchesSession: true });
  assert.deepEqual(resolveModuleDepartment(DEPARTMENTS, 1, 'snc'), { departmentId: 3, matchesSession: false });
});

test('the appointment button follows its own report', () => {
  const action = (report: any, kind: any) => sessionReportAction(report ? [report] : [], 4, PRIYA, kind);
  const mine = { id: 9, specialist_id: PRIYA, appointment_id: 4 };
  assert.deepEqual(action(null, 'snc'), { label: 'Write Report', reportId: null });
  assert.equal(action({ ...mine, specialist_id: RAVI }, 'snc').label, 'Write Report');
  assert.deepEqual(action({ ...mine, is_completed: false }, 'snc'), { label: 'Continue Report', reportId: null });
  assert.deepEqual(action({ ...mine, is_completed: true }, 'snc'), { label: 'View Report', reportId: 9 });
  assert.equal(action({ ...mine, workflow_status: 'Draft' }, 'physio').label, 'Continue Report');
  assert.equal(action({ ...mine, status: 'Completed' }, 'biomech').label, 'View Report');
  assert.equal(action(mine, 'psych').label, 'View Report');
});

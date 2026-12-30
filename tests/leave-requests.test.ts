import { test } from 'node:test';
import assert from 'node:assert/strict';
import { appointmentsDuring, daysLeftAfter, filterLeaves, leaveTypeLabel, LeaveRow } from '../src/lib/leaveRequests';

const rows: LeaveRow[] = [
  { id: 1, staff_name: 'Asha Rao', department: 'Physiotherapy', start_date: '2026-12-30', end_date: '2027-01-02', status: 'pending' },
  { id: 2, staff_name: 'Ravi K', applicant_role: 'Admin', start_date: '2027-02-01', end_date: '2027-02-01', status: 'Approved' },
];
const none = { search: '', department: '', status: '', month: '' };
const ids = (f: object) => filterLeaves(rows, { ...none, ...f }).map((r) => r.id);

test('leave requests are filtered by name, department, status and month', () => {
  assert.deepEqual(ids({}), [1, 2]);
  assert.deepEqual(ids({ search: ' asha' }), [1]);
  assert.deepEqual(ids({ department: 'Admin' }), [2]);
  assert.deepEqual(ids({ status: 'approved' }), [2]);
  // leave across a month end belongs to both months
  assert.deepEqual(ids({ month: '2026-12' }), [1]);
  assert.deepEqual(ids({ month: '2027-01' }), [1]);
  assert.deepEqual(ids({ month: '2027-03' }), []);
});

test('leave types read the same however they were saved', () => {
  assert.equal(leaveTypeLabel({ leave_type: 'SL', leave_sub_type: 'CL' }), 'Casual Leave');
  assert.equal(leaveTypeLabel({ leave_type: 'Sick' }), 'Sick Leave');
  assert.equal(leaveTypeLabel({ leave_type: 'EL' }), 'Paid (Earned) Leave');
});

test('only open appointments inside the leave dates count', () => {
  const found = appointmentsDuring(
    [
      { id: 1, scheduled_date: '2026-12-31', scheduled_time: '15:00:00', status: 'scheduled' },
      { id: 2, scheduled_date: '2026-12-31', scheduled_time: '09:00:00', status: 'in_progress' },
      { id: 3, scheduled_date: '2027-01-02', scheduled_time: '09:00:00', status: null },
      { id: 4, scheduled_date: '2027-01-01', scheduled_time: '09:00:00', status: 'cancelled' },
      { id: 5, scheduled_date: '2027-01-01', scheduled_time: '10:00:00', status: 'completed' },
      { id: 6, scheduled_date: '2027-01-03', scheduled_time: '09:00:00', status: 'scheduled' },
    ],
    '2026-12-30',
    '2027-01-02'
  );
  assert.deepEqual(found.map((a) => a.id), [2, 1, 3]);
});

test('days left after a leave request', () => {
  const balances: any = {
    bounds: { cycle_start: '2026-04-01', cycle_end: '2027-03-31' },
    el: { carry_forward: 1, earned: 2, used: 5 },
    sl: { entitlement: 8, used: 3 },
    rh: { entitlement: 2, used: 2 }
  };
  const left = (leave_type: string, start_date = '2026-12-30', leave_sub_type = '') =>
    daysLeftAfter({ leave_type, leave_sub_type, start_date }, balances);
  assert.equal(left('EL'), -2);
  assert.equal(left('SL', '2026-12-30', 'CL'), 5);
  assert.equal(left('Casual'), 5);
  assert.equal(left('RH'), 0);
  assert.equal(left('UPL'), null);
  assert.equal(left('EL', '2027-04-01'), null);
});

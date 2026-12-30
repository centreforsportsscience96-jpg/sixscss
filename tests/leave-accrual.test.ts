import assert from 'node:assert/strict';
import test from 'node:test';
import {
  addDays,
  canWithdrawLeave,
  computeLeaveBalances,
  countLeaveWorkingDays,
  cycleAnchorDate,
  formatLeaveCycleRange,
  isWorkedAttendanceStatus,
  leaveYearBounds,
  parseDateInput,
  userLeaveYearBounds,
} from '../src/lib/leaveAccrual';

/** n consecutive attendance rows from `start` with the given status. */
function days(start: string, n: number, status = 'Completed') {
  return Array.from({ length: n }, (_, i) => ({ date: addDays(start, i), status }));
}

const POLICY = {
  annual_entitlement_days: 12,
  working_days_per_leave_day: 20,
  max_carryforward_days: 30,
  restricted_holidays_days: 2,
  sick_leave_days: 8,
};

test('global leave year defaults to 1 April (legacy leave_policy_leave_year_bounds)', () => {
  assert.deepEqual(leaveYearBounds('2026-12-22'), {
    cycle_start: '2026-04-01',
    cycle_end: '2027-03-31',
    prev_cycle_start: '2025-04-01',
    prev_cycle_end: '2026-03-31',
    anchor_year: 2026,
    personal_start: null,
  });
  const beforeAnchor = leaveYearBounds('2026-02-10');
  assert.equal(beforeAnchor.cycle_start, '2025-04-01');
  assert.equal(beforeAnchor.cycle_end, '2026-03-31');
  assert.equal(leaveYearBounds('2026-04-01').cycle_start, '2026-04-01');
  assert.equal(leaveYearBounds('2026-03-31').cycle_start, '2025-04-01');
});

test('configurable cycle start; day is clamped to the month length', () => {
  const jan = leaveYearBounds('2026-12-22', { leave_cycle_start_month: 1, leave_cycle_start_day: 1 });
  assert.equal(jan.cycle_start, '2026-01-01');
  assert.equal(jan.cycle_end, '2026-12-31');
  assert.equal(cycleAnchorDate(2026, 2, 31), '2026-02-28');
  assert.equal(cycleAnchorDate(2028, 2, 31), '2028-02-29');
});

test('personal (probation / reset) cycle is anchored on its own date and never starts before it', () => {
  const fresh = userLeaveYearBounds('2026-12-22', POLICY, '2026-07-15');
  assert.equal(fresh.cycle_start, '2026-07-15');
  assert.equal(fresh.cycle_end, '2027-07-14');
  assert.equal(fresh.prev_cycle_start, '2026-07-15');
  assert.equal(fresh.prev_cycle_end, '2026-07-14'); // empty previous cycle
  assert.equal(fresh.personal_start, '2026-07-15');

  const older = userLeaveYearBounds('2026-12-22', POLICY, '2025-07-15');
  assert.equal(older.cycle_start, '2026-07-15');
  assert.equal(older.prev_cycle_start, '2025-07-15');
  assert.equal(older.prev_cycle_end, '2026-07-14');

  assert.equal(userLeaveYearBounds('2026-12-22', POLICY, null).cycle_start, '2026-04-01');
  assert.equal(userLeaveYearBounds('2026-12-22', POLICY, 'not-a-date').cycle_start, '2026-04-01');
});

test('attended statuses: Present / Out of Office / Completed count; Absent / On Leave do not', () => {
  for (const s of ['Present', 'Out of Office', 'Completed', 'in_office', 'out_of_office', 'completed']) {
    assert.equal(isWorkedAttendanceStatus(s), true, s);
  }
  for (const s of ['Absent', 'On Leave', 'not_marked', '', null]) {
    assert.equal(isWorkedAttendanceStatus(s), false, String(s));
  }
});

test('EL: 1 day per 20 attended days, distinct dates only, up to today', () => {
  const attendance = [
    ...days('2026-04-01', 45),
    { date: '2026-04-01', status: 'Present' }, // duplicate date
    ...days('2026-06-01', 10, 'Absent'),
    ...days('2026-12-23', 30), // after "today": not yet earned
  ];
  const r = computeLeaveBalances({ today: '2026-12-22', policy: POLICY, attendance, leaves: [] });
  assert.equal(r.el.working_days, 45);
  assert.equal(r.el.earned, 2);
  assert.equal(r.el.balance, 2);
});

test('EL earned is capped at the annual entitlement', () => {
  const r = computeLeaveBalances({ today: '2027-03-31', policy: POLICY, attendance: days('2026-04-01', 300), leaves: [] });
  assert.equal(r.el.working_days, 300);
  assert.equal(r.el.earned, 12);
});

test('carry-forward = previous-year earned minus previous-year EL used, capped', () => {
  const attendance = days('2025-04-01', 200); // previous leave year -> 10 earned
  const leaves = [{ leave_type: 'EL', status: 'approved', start_date: '2025-10-01', no_of_days: 3 }];
  const r = computeLeaveBalances({ today: '2026-05-01', policy: POLICY, attendance, leaves });
  assert.equal(r.el.prev_earned, 10);
  assert.equal(r.el.prev_used, 3);
  assert.equal(r.el.carry_forward, 7);
  assert.equal(r.el.balance, 7);

  const capped = computeLeaveBalances({
    today: '2026-05-01',
    policy: { ...POLICY, max_carryforward_days: 5 },
    attendance,
    leaves,
  });
  assert.equal(capped.el.carry_forward, 5);
});

test('personal cycle (reset): no carry-forward and earlier attendance is ignored', () => {
  const attendance = [...days('2025-04-01', 200), ...days('2026-04-01', 60), ...days('2026-12-01', 21)];
  const r = computeLeaveBalances({
    today: '2026-12-22',
    policy: POLICY,
    personalStart: '2026-12-01',
    attendance,
    leaves: [],
  });
  assert.equal(r.bounds.cycle_start, '2026-12-01');
  assert.equal(r.el.carry_forward, 0);
  assert.equal(r.el.working_days, 21);
  assert.equal(r.el.earned, 1);
});

test('used EL: pending + approved in the leave year (incl. future dates), not rejected/withdrawn', () => {
  const attendance = days('2026-04-01', 100); // 5 earned
  const leaves = [
    { leave_type: 'EL', status: 'approved', start_date: '2026-06-01', no_of_days: 1 },
    { leave_type: 'EL', status: 'pending', start_date: '2027-01-10', no_of_days: 2 }, // future, same leave year
    { leave_type: 'EL', status: 'pending', start_date: '2026-08-01', no_of_days: null }, // legacy COALESCE(no_of_days, 1)
    { leave_type: 'EL', status: 'rejected', start_date: '2026-07-01', no_of_days: 4 },
    { leave_type: 'EL', status: 'withdrawn', start_date: '2026-07-02', no_of_days: 4 },
    { leave_type: 'EL', status: 'approved', start_date: '2027-05-01', no_of_days: 9 }, // next leave year
  ];
  const r = computeLeaveBalances({ today: '2026-12-22', policy: POLICY, attendance, leaves });
  assert.equal(r.el.earned, 5);
  assert.equal(r.el.used, 4);
  assert.equal(r.el.balance, 1);
});

test('balance never goes below zero', () => {
  const r = computeLeaveBalances({
    today: '2026-12-22',
    policy: POLICY,
    attendance: [],
    leaves: [{ leave_type: 'EL', status: 'approved', start_date: '2026-05-01', no_of_days: 3 }],
  });
  assert.equal(r.el.balance, 0);
});

test('SL (min 8) and RH balances use the same leave year', () => {
  const leaves = [
    { leave_type: 'SL', status: 'approved', start_date: '2026-05-01', no_of_days: 2 },
    { leave_type: 'SL', status: 'pending', start_date: '2025-05-01', no_of_days: 5 }, // previous year
    { leave_type: 'RH', status: 'approved', start_date: '2026-10-20', no_of_days: 1 },
  ];
  const r = computeLeaveBalances({ today: '2026-12-22', policy: { ...POLICY, sick_leave_days: 6 }, attendance: [], leaves });
  assert.equal(r.sl.entitlement, 8);
  assert.equal(r.sl.balance, 6);
  assert.equal(r.rh.balance, 1);
});

test('leave day count skips Sundays', () => {
  assert.equal(countLeaveWorkingDays('2026-12-19', '2026-12-21'), 2); // Sat, (Sun), Mon
  assert.equal(countLeaveWorkingDays('2026-12-20', '2026-12-20'), 0);
  assert.equal(countLeaveWorkingDays('2026-12-22', '2026-12-21'), 0);
});

test('date input and cycle range formatting (legacy helpers)', () => {
  assert.equal(parseDateInput('2026-07-15'), '2026-07-15');
  assert.equal(parseDateInput('15-07-2026'), '2026-07-15');
  assert.equal(parseDateInput('31-02-2026'), null);
  assert.equal(parseDateInput(''), null);
  assert.equal(formatLeaveCycleRange({ cycle_start: '2026-04-01', cycle_end: '2027-03-31' }), '1 Apr 2026 – 31 Mar 2027');
});

test('IT can withdraw pending leave at any time, and approved leave until 9:30 AM on its first day', () => {
  const now = new Date(2026, 11, 26, 9, 29);
  assert.equal(canWithdrawLeave({ status: 'pending', start_date: '2026-12-20' }, now), true);
  assert.equal(canWithdrawLeave({ status: 'Approved', start_date: '2026-12-27' }, now), true);
  assert.equal(canWithdrawLeave({ status: 'Approved', start_date: '2026-12-26' }, now), true);
  assert.equal(canWithdrawLeave({ status: 'Approved', start_date: '2026-12-26' }, new Date(2026, 11, 26, 9, 30)), false);
  assert.equal(canWithdrawLeave({ status: 'Approved', start_date: '2026-12-25' }, now), false);
  assert.equal(canWithdrawLeave({ status: 'Rejected', start_date: '2026-12-30' }, now), false);
  assert.equal(canWithdrawLeave({ status: 'Withdrawn', start_date: '2026-12-30' }, now), false);
});

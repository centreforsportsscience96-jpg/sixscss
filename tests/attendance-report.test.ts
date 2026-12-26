import assert from 'node:assert/strict';
import test from 'node:test';
import { belongsTo, csvCell, dayResult, leaveCode, monthDates, monthlyReportRows, ReportLeave } from '../src/lib/attendanceReport';

const base = { today: '2026-12-16', nowMinutes: 10 * 60, deadlineMinutes: 570, holidays: [{ holiday_date: '2026-12-10', holiday_name: 'Test Day' }], attendance: [], leaves: [] };
const leave = (extra: Partial<ReportLeave>): ReportLeave => ({ leave_type: 'EL', status: 'Approved', start_date: '2026-12-14', end_date: '2026-12-15', ...extra });

test('leave categories become the report codes', () => {
  assert.equal(leaveCode({ leave_type: 'EL' }), 'PL');
  assert.equal(leaveCode({ leave_type: 'SL', leave_sub_type: 'SL' }), 'SL');
  assert.equal(leaveCode({ leave_type: 'SL', leave_sub_type: 'CL' }), 'CL');
  assert.equal(leaveCode({ leave_type: 'Casual' }), 'CL');
  assert.equal(leaveCode({ leave_type: 'UPL' }), 'UPL');
});

test('a day without attendance is explained', () => {
  const on = (date: string, extra = {}) => dayResult({ ...base, date, ...extra });
  assert.equal(on('2026-12-15').label, 'Absent');
  assert.deepEqual([on('2026-12-15', { leaves: [leave({})] }).label, on('2026-12-15', { leaves: [leave({})] }).code], ['On Leave', 'PL']);
  assert.equal(on('2026-12-15', { leaves: [leave({ status: 'pending' })] }).label, 'Absent (leave pending)');
  assert.equal(on('2026-12-15', { leaves: [leave({ status: 'Rejected' })] }).label, 'Absent');
  assert.equal(on('2026-12-15', { leaves: [leave({ status: 'Withdrawn' })] }).label, 'Absent');
  assert.equal(on('2026-12-13').label, 'Sunday');
  assert.equal(on('2026-12-10').label, 'Holiday: Test Day');
  assert.equal(on('2026-12-17').label, '');
  assert.equal(on('2026-12-16').label, 'Absent'); // 10:00, after the 9:30 deadline
  assert.equal(on('2026-12-16', { nowMinutes: 500 }).label, 'Not marked yet');
  assert.equal(on('2026-12-15', { since: '2026-12-16T05:00:00Z' }).code, 'N/A');
});

test('someone who came in is present, also on a Sunday, a holiday or a leave day', () => {
  const came = (date: string, extra = {}) => dayResult({ ...base, date, attendance: [{ date, status: 'Completed' }], ...extra });
  assert.equal(came('2026-12-13').code, 'P');
  assert.equal(came('2026-12-10').code, 'P');
  assert.equal(came('2026-12-15', { leaves: [leave({})] }).code, 'P');
  assert.equal(came('2026-12-15', { leaves: [leave({ half_day: true })] }).code, 'P/PL');
});

test('records are matched by login, and by name only when a row has no login', () => {
  const person = { id: 'u1', name: 'Asha', role: 'Admin' };
  assert.equal(belongsTo(person, { user_id: 'u1', staff_name: 'Old Name' }), true);
  assert.equal(belongsTo(person, { user_id: 'u2', staff_name: 'Asha' }), false);
  assert.equal(belongsTo(person, { staff_name: 'asha' }), true);
});

test('monthly report adds up every day', () => {
  const attendance = [{ date: '2026-12-01', status: 'Completed' }, { date: '2026-12-02', status: 'Present' }];
  const leaves = [leave({}), leave({ leave_type: 'SL', leave_sub_type: 'CL', start_date: '2026-12-02', end_date: '2026-12-02', half_day: true })];
  const days = monthDates('2026-12').map((date) => dayResult({ ...base, today: '2026-12-31', nowMinutes: 1200, date, attendance, leaves }));
  const [, header, row] = monthlyReportRows('2026-12', [{ person: { id: 'u1', name: 'Asha', role: 'Admin' }, days }]);
  const get = (name: string) => row[header.indexOf(name)];
  assert.equal(header.length, row.length);
  assert.equal(get('Present'), 1.5);
  assert.equal(get('PL'), 2);
  assert.equal(get('CL'), 0.5);
  assert.equal(get('Sundays'), 4);
  assert.equal(get('Holidays'), 2); // the declared day and Christmas
  assert.equal(get('Absent'), 31 - 2 - 2 - 4 - 2);
});

test('csv cells are safe to open in Excel', () => {
  assert.equal(csvCell('He said "hi"'), '"He said ""hi"""');
  assert.equal(csvCell('=1+1'), `"'=1+1"`);
  assert.equal(csvCell(-1), '"-1"');
});

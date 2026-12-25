import { test } from 'node:test';
import assert from 'node:assert/strict';
import { closedDayLabel, localToday, openDatesFrom } from '../src/lib/closedDays';
import { checkDateBlockingReasons, generateAvailableSlots, validateSlotBooking } from '../src/lib/schedulingRules';

const holiday = { id: 1, holiday_date: '2027-03-10', holiday_name: 'Founders Day', holiday_type: 'Centre Mandatory' as const };
const booking = { staffId: 2, departmentName: 'Physiotherapy', sessions: [], now: new Date('2026-12-16T09:00:00') };

test('Sundays, yearly holidays and declared holidays are closed; other days are not', () => {
  assert.equal(closedDayLabel('2027-01-03'), 'Sunday');
  assert.equal(closedDayLabel('2027-01-26'), 'Republic Day');
  assert.equal(closedDayLabel('2030-12-25'), 'Christmas');
  assert.equal(closedDayLabel('2027-03-10', [holiday]), 'Founders Day');
  assert.equal(closedDayLabel('2027-03-10'), null);
  assert.equal(closedDayLabel('2026-12-28'), null);
});

test('opening a date opens only that date, and closing it again closes it', () => {
  const rows = [
    { id: 1, open_date: '2027-01-03', reason: 'Camp' },
    { id: 2, open_date: '2027-01-10', reason: 'Camp', closed_at: '2027-01-01T10:00:00Z' },
  ];
  const open = openDatesFrom(rows);
  assert.equal(closedDayLabel('2027-01-03', [], open), null);
  assert.equal(closedDayLabel('2027-01-10', [], open), 'Sunday');
  assert.equal(closedDayLabel('2027-01-17', [], open), 'Sunday');
});

test('a closed day has no slots and refuses a booking until it is opened', () => {
  const closed = { ...booking, dateStr: '2027-01-03' };
  assert.match(generateAvailableSlots(closed).dateBlockedReason || '', /Sunday/);
  assert.equal(validateSlotBooking(closed, '10:00 AM').ok, false);
  assert.equal(validateSlotBooking({ ...closed, openDates: ['2027-01-03'] }, '10:00 AM').ok, true);
});

test('opening a day does not skip approved leave', () => {
  const reason = checkDateBlockingReasons({
    dateStr: '2027-01-03',
    staffId: 2,
    openDates: ['2027-01-03'],
    leaves: [{ staff_id: 2, status: 'Approved', leave_type: 'Casual', start_date: '2027-01-02', end_date: '2027-01-04' } as any],
  });
  assert.match(reason || '', /leave/);
});

test('today is the local date, also just after midnight', () => {
  assert.equal(localToday(new Date(2027, 0, 4, 0, 30)), '2027-01-04');
});

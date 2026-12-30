import test from 'node:test';
import assert from 'node:assert/strict';
import { hydrateSessionAllocations } from '../src/lib/sessionHydration';
import { getSessionActionWindow, validateSlotBooking } from '../src/lib/schedulingRules';
import { resolveDepartmentKindFromName } from '../src/lib/departmentHelpers';

const lookups = {
  registrations: [
    { id: 9, full_name: 'Asha Rao', athlete_uid: 'ATH-9', sport_type: 'Judo', referred_to_department: 'Nutrition' },
  ],
  staff: [{ id: 2, full_name: 'Coach Dev', primary_department_id: 3, is_active: false }],
  departments: [
    { id: 1, name: 'Physiotherapy & Rehabilitation' },
    { id: 3, name: 'Strength & Conditioning' },
  ],
};
// Exactly what session_allocations returns: ids, no names
const dbRow = {
  id: 1, registration_id: 9, staff_id: 2, department_id: 3,
  scheduled_date: '2026-12-22', scheduled_time: '10:00:00', status: 'scheduled',
};

test('database session rows get their names from ids, including inactive staff', () => {
  const [s] = hydrateSessionAllocations([dbRow], lookups);
  assert.equal(s.athlete_name, 'Asha Rao');
  assert.equal(s.specialist_name, 'Coach Dev');
  assert.equal(s.department_name, 'Strength & Conditioning'); // not the referral department
  assert.equal(resolveDepartmentKindFromName(s.department_name), 'snc');
});

test('hydrated sessions use their own department length for the timer and for booking clashes', () => {
  const sessions = hydrateSessionAllocations([dbRow], lookups);
  const win = getSessionActionWindow(sessions[0], [], sessions, new Date('2026-12-22T10:40:00'));
  assert.equal(win.durationMins, 60);
  assert.equal(win.ended, false);
  // A Physio booking for the same specialist at 10:45 must clash with the 60-minute S&C session.
  const booking = {
    dateStr: '2026-12-22', staffId: 2, departmentName: 'Physiotherapy & Rehabilitation',
    sessions, now: new Date('2026-12-21T09:00:00'),
  };
  assert.equal(validateSlotBooking(booking, '10:45').ok, false);
  assert.equal(validateSlotBooking({ ...booking, sessions: [dbRow as any] }, '10:45').ok, true); // the old bug
});

test('counselling sessions without a department use the specialist department', () => {
  const [s] = hydrateSessionAllocations([{ ...dbRow, department_id: null }], lookups);
  assert.equal(s.department_name, 'Strength & Conditioning');
});

test('placeholders are replaced once the lookups arrive', () => {
  const early = hydrateSessionAllocations([dbRow], {});
  assert.equal(early[0].department_name, 'General Department');
  const late = hydrateSessionAllocations(early, lookups);
  assert.equal(late[0].department_name, 'Strength & Conditioning');
  assert.equal(late[0].specialist_name, 'Coach Dev');
  assert.equal(late[0].athlete_name, 'Asha Rao');
});

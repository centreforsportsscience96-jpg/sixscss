import assert from 'node:assert/strict';
import test from 'node:test';
import { computeExecutiveAnalytics } from '../src/lib/analyticsService';
import { isSessionOver, sessionStatus, sessionStatusLabel } from '../src/lib/schedulingRules';

const now = new Date(2026, 11, 28, 11, 0);
const physio = { scheduled_date: '2026-12-28', scheduled_time: '10:30:00', department_name: 'Physiotherapy & Rehabilitation' };

test('a session is over when its booked time has passed', () => {
  assert.equal(isSessionOver({ ...physio, scheduled_date: '2026-12-27' }, now), true);
  assert.equal(isSessionOver({ ...physio, scheduled_date: '2026-12-29' }, now), false);
  assert.equal(isSessionOver(physio, now), true); // 30 minutes: ends exactly now
  assert.equal(isSessionOver({ ...physio, scheduled_time: '10:31' }, now), false);
  assert.equal(isSessionOver({ ...physio, department_name: 'Strength & Conditioning' }, now), false); // 60 minutes
  assert.equal(isSessionOver({ ...physio, end_time: '11:15:00' }, now), false); // the saved end time wins
  assert.equal(isSessionOver({ ...physio, scheduled_time: '10:00 - 10:30' }, now), true);
});

test('missing or unreadable dates and times are not called over', () => {
  assert.equal(isSessionOver({ scheduled_date: null }, now), false);
  assert.equal(isSessionOver({ ...physio, scheduled_time: '' }, now), false);
});

test('a saved "completed" or "in progress" no longer decides the status', () => {
  const later = { ...physio, scheduled_date: '2026-12-30' };
  assert.equal(sessionStatusLabel({ ...later, status: 'completed' }, now), 'Scheduled');
  assert.equal(sessionStatusLabel({ ...physio, status: 'completed' }, now), 'Session over');
  assert.equal(sessionStatusLabel({ ...physio, status: 'in_progress' }, now), 'Session over');
  assert.equal(sessionStatusLabel({ ...later, status: 'reassignment_required' }, now), 'Needs another specialist');
});

test('a cancelled booking stays cancelled after its time', () => {
  for (const status of ['cancelled', 'Canceled', 'rejected', 'Stopped']) {
    assert.equal(sessionStatus({ ...physio, scheduled_date: '2026-12-01', status }, now), 'cancelled');
  }
});

test('analytics counts sessions without a report, and not cancelled ones', () => {
  const session = { department_id: 1, scheduled_date: '2020-01-10', scheduled_time: '10:00', status: 'scheduled' };
  const result = computeExecutiveAnalytics({
    registrations: [], invoices: [], staff: [], inventoryItems: [],
    departments: [{ id: 1, name: 'Strength & Conditioning' }, { id: 2, name: 'Physiotherapy' }] as any,
    sessions: [session, { ...session, department_id: 2 }, { ...session, department_id: 2, status: 'cancelled' }],
    from: '2020-01-01', to: '2020-01-31', deptId: 0, sportFilter: 'All',
  } as any);
  assert.equal(result.avgClinicalMinutes, 45); // 60 and 30 minutes
});

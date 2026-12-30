import assert from 'node:assert/strict';
import test, { describe, it } from 'node:test';
// @ts-ignore - plain JS server module
import { allowedDepartmentIds, buildDepartmentSlots, clinicTimestamp, computeGlobalCredits, departmentProgramType, validatePortalCancellation } from '../server/portalApi.js';
import { buildSessionExtension } from '../src/lib/schedulingRules';

test('department slots follow get_appointment_slots.php', () => {
  const future = '2999-01-01';
  const physio = buildDepartmentSlots('Physiotherapy & Rehabilitation', future);
  assert.equal(physio[0].label, '09:00 – 09:30');
  assert.equal(physio[1].start, '09:35');
  assert.equal(physio[physio.length - 1].end <= '19:00', true);
  const snc = buildDepartmentSlots('Strength & Conditioning', future);
  assert.deepEqual([snc[0].start, snc[0].end, snc[1].start], ['09:00', '10:00', '10:05']);
  const taken = buildDepartmentSlots('Physiotherapy', future, ['09:00:00']);
  assert.equal(taken[0].start, '09:35');
});

test('slots already in the past today are skipped (clinic time)', () => {
  // 12:00 IST on 2030-05-01 == 06:30 UTC
  const now = new Date('2030-05-01T06:30:00Z');
  const slots = buildDepartmentSlots('Physiotherapy', '2030-05-01', [], now);
  assert.ok(slots.length > 0);
  assert.ok(slots.every((s: any) => s.start > '12:00'), JSON.stringify(slots[0]));
});

test('global credits: recorded vs allocations since the first package', () => {
  const packages = [{ total_sessions: 10, sessions_completed: 2, status: 'active', created_at: '2026-01-01T00:00:00Z' }];
  const allocs = [
    { status: 'scheduled', created_at: '2026-02-01T00:00:00Z' },
    { status: 'completed', created_at: '2026-02-02T00:00:00Z' },
    { status: 'scheduled', created_at: '2026-02-03T00:00:00Z' },
    { status: 'cancelled', created_at: '2026-02-04T00:00:00Z' },
    { status: 'scheduled', created_at: '2025-12-01T00:00:00Z' },
  ];
  assert.deepEqual(computeGlobalCredits(packages, allocs), { total: 10, used: 3, remaining: 7 });
  assert.deepEqual(computeGlobalCredits([], allocs), { total: 0, used: 0, remaining: 0 });
  assert.deepEqual(computeGlobalCredits([{ total_sessions: 2, sessions_completed: 5, status: 'active' }], []), { total: 2, used: 2, remaining: 0 });
});

test('bookable departments follow submit_appointment_request.php', () => {
  const departments = [
    { id: 1, name: 'Physiotherapy & Rehabilitation' },
    { id: 2, name: 'Biomechanics' },
    { id: 3, name: 'Strength & Conditioning' },
    { id: 4, name: 'Sports Nutrition' },
  ];
  const base = { staffRows: [{ id: 9, primary_department_id: 4 }], mappings: [], requests: [], allocations: [], departments };
  const ids = (extra: any, credits = { remaining: 0 }, role = 'Athlete') =>
    allowedDepartmentIds({ ...base, ...extra, credits, role }).sort();
  assert.deepEqual(ids({ registration: { referred_to_department_id: 2 } }), [2]);
  assert.deepEqual(ids({ registration: { allotted_staff_id: 9 } }), [4]);
  assert.deepEqual(ids({ registration: { referred_to_department: 'biomechanics' } }), [2]);
  assert.deepEqual(ids({ registration: {}, requests: [{ department_id: 3 }] }), [3]);
  assert.deepEqual(ids({ registration: {}, allocations: [{ department_id: 4, status: 'cancelled' }] }), []);
  assert.deepEqual(ids({ registration: {} }, { remaining: 2 }), [1, 3], 'package credits open physio / S&C / psych programmes');
  assert.deepEqual(ids({ registration: {} }, { remaining: 2 }, 'Visitor'), [], 'package allowance is athlete-only');
  assert.equal(departmentProgramType('Sports Psychology'), 'psych');
});

test('session extension is chained, pending and overlap-checked (extend_specialist_session.php)', () => {
  const sess: any = { id: 1, registration_id: 5, staff_id: 7, scheduled_date: '2026-12-20', scheduled_time: '10:00', department_name: 'Physiotherapy' };
  const first = buildSessionExtension(sess, 15, [], [sess]);
  assert.ok('record' in first);
  const rec = (first as any).record;
  assert.equal(rec.extension_status, 'pending');
  assert.equal(rec.original_start, '2026-12-20T10:00:00');
  assert.equal(rec.extended_start, '2026-12-20T10:30:00');
  assert.equal(rec.extended_end, '2026-12-20T10:45:00');
  const second = buildSessionExtension(sess, 15, [rec], [sess]);
  assert.equal((second as any).record.extended_start, '2026-12-20T10:45:00', 'chains after the previous extension');
  const declined = { ...rec, extension_status: 'rejected', active_block: false };
  assert.equal((buildSessionExtension(sess, 15, [declined], [sess]) as any).record.extended_start, '2026-12-20T10:30:00');
  const next: any = { id: 2, registration_id: 6, staff_id: 7, scheduled_date: '2026-12-20', scheduled_time: '10:40', athlete_name: 'B' };
  const blocked = buildSessionExtension(sess, 15, [], [sess, next]);
  assert.ok('reason' in blocked && /overlaps/.test((blocked as any).reason));
});

describe('portal self-cancel rules (cancel_session_allocation.php)', () => {
  const start = Date.parse('2027-01-10T15:00:00+05:30');
  const min = 60000;
  it('allows cancelling up to 120 minutes before start, not after', () => {
    assert.equal(validatePortalCancellation(start, [], start - 120 * min).ok, true);
    const late = validatePortalCancellation(start, [], start - 119 * min);
    assert.equal(late.ok, false);
    assert.equal(late.rule, 'CANCELLATION_TIME_WINDOW');
  });
  it('applies X−1−20 to the specialist’s previous session', () => {
    const early = start - 6 * 60 * min;
    assert.equal(validatePortalCancellation(start, [{ start: start - 50 * min, end: start - 20 * min }], early).ok, true);
    const tight = validatePortalCancellation(start, [{ start: start - 40 * min, end: start - 10 * min }], early);
    assert.equal(tight.rule, 'X-1-20');
    assert.equal(validatePortalCancellation(start, [{ start: start + 30 * min, end: start + 60 * min }], early).ok, true, 'later sessions ignored');
  });
  it('reads clinic-local times as IST', () => {
    assert.equal(clinicTimestamp('2027-01-10', '15:00'), start);
    assert.equal(clinicTimestamp('', ''), null);
  });
});

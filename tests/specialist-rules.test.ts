import test from 'node:test';
import assert from 'node:assert/strict';
import {
  SCHEDULING_CONSTANTS,
  canCancelSession,
  canExtendSession,
  canStopSession,
  generateAvailableSlots,
  getBookingBufferMinutesForDepartment,
  validateSlotBooking
} from '../src/lib/schedulingRules';
import {
  calculateAcwrMetrics,
  calculateNutritionHeiScore,
  categorizeFpi6Score,
  deptSessionDefaultDurationMinutes,
  deptSessionKindMatchesName
} from '../src/lib/departmentHelpers';
import { evaluateReportEditAccess } from '../src/lib/reportEditAccess';
import {
  ANTERIOR_PAIN_REGIONS,
  JOINT_DATA,
  JOINT_HAS_SIDE,
  MMT_SELECT_JOINTS,
  POSTERIOR_PAIN_REGIONS,
  ROM_SELECT_JOINTS
} from '../src/lib/physioConstants';
import { EXERCISE_LIBRARY, SPECIAL_TESTS_LIBRARY } from '../src/lib/physioLibraries';
import type { SessionAllocation } from '../src/types';

function makeSession(overrides: Partial<SessionAllocation>): SessionAllocation {
  return {
    id: 1,
    registration_id: 10,
    athlete_name: 'Test Athlete',
    athlete_uid: 'CSS-ATH-001',
    sport_type: 'Athletics',
    staff_id: 2,
    specialist_name: 'Dr. Kavita Iyer',
    department_id: 1,
    department_name: 'Physiotherapy',
    scheduled_date: '2026-11-12',
    scheduled_time: '10:00 AM',
    session_type: 'Rehab',
    appointment_type: 'In-Person',
    status: 'scheduled',
    ...overrides
  };
}

test('Department matching & duration defaults match legacy PHP specs', () => {
  assert.equal(deptSessionKindMatchesName('physio', 'Physiotherapy & Rehabilitation'), true);
  assert.equal(deptSessionKindMatchesName('snc', 'S&C Performance'), true);
  assert.equal(deptSessionKindMatchesName('biomech', 'Sports Biomechanics'), true);
  assert.equal(deptSessionKindMatchesName('psych', 'Sports Psychology'), true);
  assert.equal(deptSessionKindMatchesName('nutrition', 'Clinical Nutrition'), true);

  assert.equal(deptSessionDefaultDurationMinutes('Physiotherapy'), 30);
  assert.equal(deptSessionDefaultDurationMinutes('Strength & Conditioning'), 60);
  assert.equal(deptSessionDefaultDurationMinutes('Biomechanics'), 60);
  assert.equal(deptSessionDefaultDurationMinutes('Psychology'), 45);
  assert.equal(deptSessionDefaultDurationMinutes('Nutrition'), 45);
});

test('Scheduling buffer differs for Physio (5m) vs other departments (10m)', () => {
  assert.equal(getBookingBufferMinutesForDepartment('Physiotherapy'), 5);
  assert.equal(getBookingBufferMinutesForDepartment('Strength & Conditioning'), 10);
  assert.equal(getBookingBufferMinutesForDepartment('Biomechanics'), 10);
  assert.equal(SCHEDULING_CONSTANTS.BOOKING_BUFFER_MINUTES_PHYSIO, 5);
  assert.equal(SCHEDULING_CONSTANTS.BOOKING_BUFFER_MINUTES, 10);
});

test('Slot validation rejects overlapping session + buffer and allows adjacent valid slot', () => {
  const existing = [
    makeSession({
      id: 1,
      staff_id: 2,
      department_name: 'Physiotherapy',
      scheduled_date: '2026-11-16',
      scheduled_time: '10:00 AM' // 30m + 5m buffer -> busy until 10:35 AM
    })
  ];

  // 10:30 AM collides with 5m turnover buffer (10:00 + 30 + 5 = 10:35)
  const bad = validateSlotBooking(
    {
      dateStr: '2026-11-16',
      staffId: 2,
      departmentName: 'Physiotherapy',
      sessions: existing,
      now: new Date('2026-11-15T08:00:00')
    },
    '10:30 AM'
  );
  assert.equal(bad.ok, false);

  // 10:35 AM succeeds cleanly
  const ok = validateSlotBooking(
    {
      dateStr: '2026-11-16',
      staffId: 2,
      departmentName: 'Physiotherapy',
      sessions: existing,
      now: new Date('2026-11-15T08:00:00')
    },
    '10:35 AM'
  );
  assert.equal(ok.ok, true);
});

test('Same-day 41m booking cutoff enforces restriction unless HOD override is checked', () => {
  const now = new Date('2026-11-16T09:30:00'); // 10:00 AM is only 30m away (< 41m)
  const blocked = validateSlotBooking(
    {
      dateStr: '2026-11-16',
      staffId: 2,
      departmentName: 'Physiotherapy',
      sessions: [],
      overrideSameDayCutoff: false,
      now
    },
    '10:00 AM'
  );
  assert.equal(blocked.ok, false);
  assert.match(blocked.message || '', /41 mins/);

  const overridden = validateSlotBooking(
    {
      dateStr: '2026-11-16',
      staffId: 2,
      departmentName: 'Physiotherapy',
      sessions: [],
      overrideSameDayCutoff: true,
      now
    },
    '10:00 AM'
  );
  assert.equal(overridden.ok, true);
});

test('Sundays and national holidays block slot generation', () => {
  const sunday = generateAvailableSlots({
    dateStr: '2026-11-15', // Sunday
    staffId: 2,
    departmentName: 'Physiotherapy',
    sessions: []
  });
  assert.ok(sunday.dateBlockedReason);
  assert.equal(sunday.slots.length, 0);

  const holiday = generateAvailableSlots({
    dateStr: '2026-08-15', // Independence Day (Sat)
    staffId: 2,
    departmentName: 'Physiotherapy',
    sessions: []
  });
  assert.ok(holiday.dateBlockedReason);
  assert.equal(holiday.slots.length, 0);
});

test('Stop session (first 15 mins), cancellation (120m lead), and extension overlap checks', () => {
  // Within first 15m -> allowed
  assert.equal(
    canStopSession('2026-11-16', '10:00 AM', 'scheduled', new Date('2026-11-16T10:12:00')).allowed,
    true
  );
  // After 15m -> rejected
  assert.equal(
    canStopSession('2026-11-16', '10:00 AM', 'scheduled', new Date('2026-11-16T10:20:00')).allowed,
    false
  );

  // Cancel >= 120m prior -> allowed, < 120m -> rejected
  assert.equal(
    canCancelSession('2026-11-16', '02:00 PM', new Date('2026-11-16T11:30:00')).allowed,
    true
  );
  assert.equal(
    canCancelSession('2026-11-16', '02:00 PM', new Date('2026-11-16T12:30:00')).allowed,
    false
  );

  // Extension collision check
  const cur = makeSession({
    id: 101,
    staff_id: 2,
    department_name: 'Physiotherapy',
    scheduled_date: '2026-11-16',
    scheduled_time: '10:00 AM' // 10:00 - 10:30; +15m extends to 10:45 + 5m buf = 10:50
  });
  const nextBusy = makeSession({
    id: 102,
    staff_id: 2,
    department_name: 'Physiotherapy',
    scheduled_date: '2026-11-16',
    scheduled_time: '10:45 AM'
  });
  assert.equal(canExtendSession(cur, 15, [cur, nextBusy]).allowed, false);
  assert.equal(canExtendSession(cur, 10, [cur, nextBusy]).allowed, true);
});

test('Biomechanics FPI-6, S&C ACWR, Nutrition HEI, and Report Edit Access governance', () => {
  assert.equal(categorizeFpi6Score(3), 'Neutral');
  assert.equal(categorizeFpi6Score(7), 'Slightly Pronated');
  assert.equal(categorizeFpi6Score(11), 'Increased Pronation');
  assert.equal(categorizeFpi6Score(-3), 'Slight Supination');
  assert.equal(categorizeFpi6Score(-8), 'Increased Supination');

  const acwr = calculateAcwrMetrics(
    [
      { session_date: '2026-11-11', session_load: 700, duration_mins: 60, session_rpe: 8 },
      { session_date: '2026-11-10', session_load: 700, duration_mins: 60, session_rpe: 8 }
    ],
    '2026-11-12'
  );
  assert.equal(acwr.acuteLoadAvg, 200);
  assert.equal(acwr.chronicLoadAvg, 50);
  assert.equal(acwr.acwrRatio, 4);
  assert.equal(acwr.zone, 'High Risk');

  const heiHigh = calculateNutritionHeiScore({ hei_score: 85 });
  assert.equal(heiHigh.title, 'Good');

  const heiNeeds = calculateNutritionHeiScore({ hei_score: 60 });
  assert.equal(heiNeeds.title, 'Needs Improvement');

  const heiPoor = calculateNutritionHeiScore({ hei_score: 40 });
  assert.equal(heiPoor.title, 'Poor');

  // IT Report Edit Governance: 1 free edit, then locked unless Granted
  const freeEdit = evaluateReportEditAccess(10, true, false, [], 'physio');
  assert.equal(freeEdit.canEdit, true);
  assert.equal(freeEdit.showRequestButton, false);

  const locked = evaluateReportEditAccess(10, true, true, [], 'physio');
  assert.equal(locked.canEdit, false);
  assert.equal(locked.showRequestButton, true);

  const granted = evaluateReportEditAccess(
    10,
    true,
    true,
    [
      {
        id: 1,
        context_type: 'physio',
        context_id: 10,
        requester_name: 'Dr. Kavita',
        subject: 'Fix VAS score',
        description: 'Typo',
        status: 'Granted'
      }
    ],
    'physio'
  );
  assert.equal(granted.canEdit, true);
  assert.equal(granted.hasActiveGrant, true);
});

test('Legacy PHP Physio body pain map, joints, and libraries match exact counts', () => {
  assert.equal(ANTERIOR_PAIN_REGIONS.length, 40);
  assert.equal(POSTERIOR_PAIN_REGIONS.length, 41);
  assert.equal(Object.keys(JOINT_DATA).length, 14);
  assert.equal(Boolean(JOINT_HAS_SIDE['Cervical Spine']), false);
  assert.equal(Boolean(JOINT_HAS_SIDE['Shoulder']), true);
  assert.equal(ROM_SELECT_JOINTS.length, 12);
  assert.equal(MMT_SELECT_JOINTS.length, 14);

  assert.equal(SPECIAL_TESTS_LIBRARY.byJoint.length, 12);
  assert.equal(SPECIAL_TESTS_LIBRARY.byCondition.length, 21);
  assert.equal(
    SPECIAL_TESTS_LIBRARY.byCondition.some(
      (c) => c.category.includes('Cervical Myelopathy') && c.red_flag === true
    ),
    true
  );

  assert.equal(EXERCISE_LIBRARY.byJoint.length, 12);
  assert.equal(EXERCISE_LIBRARY.byCondition.length, 13);
});

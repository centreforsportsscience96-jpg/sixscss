import test from 'node:test';
import assert from 'node:assert/strict';
import {
  SCHEDULING_CONSTANTS,
  buildSessionExtension,
  canCancelSession,
  canExtendSession,
  canStopSession,
  generateAvailableSlots,
  getBookingBufferMinutesForDepartment,
  getSessionActionWindow,
  validateSlotBooking,
  isOnlineSession,
  modifySessionExtension,
  normalizeAppointmentType,
  resolveMeetingHostUrl
} from '../src/lib/schedulingRules';
import {
  calculateAcwrMetrics,
  calculateNutritionHeiScore,
  categorizeFpi6Score,
  deptSessionDefaultDurationMinutes,
  deptSessionKindMatchesName
} from '../src/lib/departmentHelpers';
import { evaluateReportEditAccess, isReportFinal } from '../src/lib/reportEditAccess';
import {
  ANTERIOR_PAIN_REGIONS,
  JOINT_DATA,
  JOINT_HAS_SIDE,
  MMT_SELECT_JOINTS,
  POSTERIOR_PAIN_REGIONS,
  ROM_SELECT_JOINTS
} from '../src/lib/physioConstants';
import { EXERCISE_LIBRARY, SPECIAL_TESTS_LIBRARY } from '../src/lib/physioLibraries';
import { filterTicketsForViewer, isItSupportRole } from '../src/lib/ticketsVisibility';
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

  // A draft is free; a final report needs an approval by IT Support that is unused and not expired
  const now = new Date('2026-12-29T10:00:00Z');
  const request = (over: object) => ({
    id: 1,
    context_type: 'physio_report' as const,
    context_id: 7,
    report_key: '10',
    requester_name: 'Dr. Kavita',
    subject: 'Edit',
    description: 'Typo',
    status: 'Granted' as const,
    expires_at: '2026-12-30T09:00:00Z',
    created_at: '2026-12-29T09:00:00Z',
    ...over
  });
  const access = (own: boolean, final: boolean, requests: any[] = []) =>
    evaluateReportEditAccess(10, own, final, requests, 'physio_report', now);

  assert.equal(access(true, false).canEdit, true);
  assert.equal(access(false, false).canEdit, false);
  assert.equal(access(true, true).canEdit, false);
  assert.equal(access(true, true).showRequestButton, true);
  assert.equal(access(false, true).showRequestButton, false);
  assert.equal(access(true, true, [request({})]).canEdit, true);
  assert.equal(access(false, true, [request({})]).canEdit, false);
  assert.equal(access(true, true, [request({ expires_at: '2026-12-29T09:59:00Z' })]).canEdit, false);
  assert.equal(access(true, true, [request({ expires_at: null })]).canEdit, false);
  assert.equal(access(true, true, [request({ status: 'Used' })]).canEdit, false);
  assert.equal(access(true, true, [request({ report_key: '11' })]).canEdit, false);
  assert.equal(access(true, true, [request({ context_type: 'snc_report' })]).canEdit, false);
  assert.equal(access(true, true, [request({ status: 'Pending' })]).showRequestButton, false);
  assert.equal(access(true, true, [request({ status: 'Rejected', decline_reason: 'No' })]).declinedReason, 'No');

  assert.equal(isReportFinal('physio_report', { id: 1, workflow_status: 'Draft' }), false);
  assert.equal(isReportFinal('physio_report', { id: 1 }), true);
  assert.equal(isReportFinal('snc_report', { id: 1, is_completed: false }), false);
  assert.equal(isReportFinal('biomech_case', { id: 1, status: 'Testing' }), false);
  assert.equal(isReportFinal('nutrition_report', { id: 1 }), true);
  assert.equal(isReportFinal('psychology_report', { id: 1, is_final: false }), false);
  assert.equal(isReportFinal('psychology_report', {}), false);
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

test('Specialist session action windows show only Cancel at start and Extend in last 15 min with reason', () => {
  const physioSess = makeSession({
    id: 201,
    registration_id: 11,
    staff_id: 2,
    department_name: 'Physiotherapy', // 30-min default
    scheduled_date: '2026-12-22',
    scheduled_time: '10:30:00'
  });

  // Before session starts (10:25): neither Cancel nor Extend shown
  const beforeStart = getSessionActionWindow(physioSess, [], [physioSess], new Date('2026-12-22T10:25:00'));
  assert.equal(beforeStart.showCancel, false);
  assert.equal(beforeStart.showExtend, false);

  // When session starts (first 15m -> 10:35): ONLY Cancel shown
  const first15 = getSessionActionWindow(physioSess, [], [physioSess], new Date('2026-12-22T10:35:00'));
  assert.equal(first15.showCancel, true);
  assert.equal(first15.showExtend, false);

  // Last 15 minutes (10:45:51): Cancel hidden, ONLY Extend shown
  const last15 = getSessionActionWindow(physioSess, [], [physioSess], new Date('2026-12-22T10:45:51'));
  assert.equal(last15.showCancel, false);
  assert.equal(last15.showExtend, true);

  // 60-min S&C session: middle window (10:20) hides both Cancel and Extend
  const sncSess = makeSession({
    id: 202,
    registration_id: 12,
    staff_id: 2,
    department_name: 'Strength & Conditioning', // 60-min default
    scheduled_date: '2026-12-22',
    scheduled_time: '10:00:00'
  });
  const sncMid = getSessionActionWindow(sncSess, [], [sncSess], new Date('2026-12-22T10:25:00'));
  assert.equal(sncMid.showCancel, false);
  assert.equal(sncMid.showExtend, false);
  const sncLast15 = getSessionActionWindow(sncSess, [], [sncSess], new Date('2026-12-22T10:50:00'));
  assert.equal(sncLast15.showCancel, false);
  assert.equal(sncLast15.showExtend, true);

  // Rejects durations > 30 mins and enforces one-time extension policy
  const overMax = buildSessionExtension(
    physioSess,
    35,
    [],
    [physioSess],
    new Date('2026-12-22T10:46:00'),
    'Too long',
    { singleExtensionOnly: true, maxMinutes: 30 }
  );
  assert.ok('reason' in overMax);

  // Extending with customizable 20 mins stores extension_reason and allows modifying (no 2nd extension)
  const extBuilt = buildSessionExtension(
    physioSess,
    20,
    [],
    [physioSess],
    new Date('2026-12-22T10:46:00'),
    'Completing manual therapy & dry needling',
    { singleExtensionOnly: true, maxMinutes: 30 }
  );
  assert.ok('record' in extBuilt);
  assert.equal(extBuilt.record.extension_reason, 'Completing manual therapy & dry needling');
  assert.equal(extBuilt.record.extended_end, '2026-12-22T11:20:00');

  // Trying to extend a second time is rejected when singleExtensionOnly is enabled
  const secondBlocked = buildSessionExtension(
    physioSess,
    10,
    [extBuilt.record],
    [physioSess],
    new Date('2026-12-22T11:10:00'),
    'Second attempt',
    { singleExtensionOnly: true, maxMinutes: 30 }
  );
  assert.ok('reason' in secondBlocked);

  const afterExt = getSessionActionWindow(
    physioSess,
    [extBuilt.record],
    [physioSess],
    new Date('2026-12-22T10:56:00')
  );
  assert.equal(afterExt.hasActiveExtension, true);
  assert.equal(afterExt.showExtend, false);
  assert.equal(afterExt.canModifyExtension, true);
  assert.equal(afterExt.extensionCount, 1);
  assert.equal(afterExt.totalExtendedMinutes, 20);
  assert.equal(afterExt.effectiveEndTimeLabel, '11:20');
  assert.ok(afterExt.effectiveRemainingMins > 20);
  assert.equal(afterExt.activeExtension?.extension_reason, 'Completing manual therapy & dry needling');

  // Modifying existing extension within 1..30 mins works & validates overlap
  const modified = modifySessionExtension(
    physioSess,
    extBuilt.record,
    30,
    [physioSess],
    'Updated to 30 mins for additional mobilization'
  );
  assert.ok('record' in modified);
  assert.equal(modified.record.extended_end, '2026-12-22T11:30:00');
  assert.equal(modified.record.extension_reason, 'Updated to 30 mins for additional mobilization');

  const modOverMax = modifySessionExtension(physioSess, extBuilt.record, 35, [physioSess], 'Invalid');
  assert.ok('reason' in modOverMax);

  // Modifying fails if new duration overlaps the next booked slot
  const nextConflict = makeSession({
    id: 203,
    registration_id: 13,
    staff_id: 2,
    department_name: 'Physiotherapy',
    scheduled_date: '2026-12-22',
    scheduled_time: '11:25:00'
  });
  const modOverlap = modifySessionExtension(
    physioSess,
    extBuilt.record,
    30,
    [physioSess, nextConflict],
    'Would overlap 11:25 booking'
  );
  assert.ok('reason' in modOverlap);
});

test('Extend button follows the real room before the next appointment and explains when there is none', () => {
  const at = (id: number, dept: string, time: string, status?: string) =>
    makeSession({ id, registration_id: id, staff_id: 2, department_name: dept, scheduled_date: '2026-12-22', scheduled_time: time, ...(status ? { status: status as any } : {}) });
  const look = (cur: any, others: any[], clock: string) =>
    getSessionActionWindow(cur, [], [cur, ...others], new Date(`2026-12-22T${clock}:00`));
  const snc = at(301, 'Strength & Conditioning', '10:00:00');
  const nut = at(302, 'Sports Nutrition', '10:00:00');

  // 30 minutes fit before 11:45: the button used to be hidden here
  const free = look(snc, [at(303, 'Physiotherapy', '11:45:00')], '10:50');
  assert.equal(free.showExtend, true);
  assert.equal(free.maxExtensionMinutes, 30);
  assert.equal(free.extendBlockedReason, undefined);

  // The advertised maximum is accepted, one minute more is not
  const next = at(304, 'Physiotherapy', '11:30:00');
  const partial = look(snc, [next], '10:50');
  assert.equal(partial.maxExtensionMinutes, 20);
  assert.ok('record' in buildSessionExtension(snc, 20, [], [snc, next]));
  assert.ok('reason' in buildSessionExtension(snc, 21, [], [snc, next]));

  // Back to back: no button, a reason instead, and only in the last 15 minutes
  const blocked = look(nut, [at(305, 'Sports Nutrition', '10:55:00')], '10:35');
  assert.equal(blocked.showExtend, false);
  assert.match(blocked.extendBlockedReason || '', /next patient at 10:55 AM/);
  assert.equal(look(nut, [at(305, 'Sports Nutrition', '10:55:00')], '10:20').extendBlockedReason, undefined);

  // A cancelled next appointment does not count
  assert.equal(look(nut, [at(306, 'Sports Nutrition', '10:55:00', 'cancelled')], '10:35').maxExtensionMinutes, 30);
});

test('IT Tickets queue is visible globally only to IT Support; other dashboards see only their own raised tickets', () => {
  const tickets = [
    { id: 1, submitted_by: 'Test_Admin', requester_email: 'admin@sixs.local' },
    { id: 2, submitted_by: 'Dr. Kavita Iyer', requester_email: 'kavita@sixs.local' },
    { id: 3, requester_name: 'Chanthani N R', requester_email: 'chanthani@sixs.local' },
  ];

  assert.equal(isItSupportRole('IT Support'), true);
  assert.equal(isItSupportRole('Admin'), false);
  assert.equal(isItSupportRole('Super Admin'), false);

  // IT Support sees every ticket raised by anyone across dashboards
  const itView = filterTicketsForViewer(tickets, {
    role: 'IT Support',
    userName: 'Chanthani N R',
    userEmail: 'chanthani@sixs.local',
  });
  assert.equal(itView.length, 3);

  // Specialist sees only tickets they personally raised
  const specView = filterTicketsForViewer(tickets, {
    role: 'Specialist',
    userName: 'Dr. Kavita Iyer',
    userEmail: 'kavita@sixs.local',
  });
  assert.deepEqual(specView.map((t) => t.id), [2]);

  // Admin / Super Admin sees only tickets they personally raised, not specialist tickets
  const adminView = filterTicketsForViewer(tickets, {
    role: 'Admin',
    userName: 'Test_Admin',
    userEmail: 'admin@sixs.local',
  });
  assert.deepEqual(adminView.map((t) => t.id), [1]);

  const superAdminView = filterTicketsForViewer(tickets, {
    role: 'Super Admin',
    userName: 'Super_User',
    userEmail: 'super@sixs.local',
  });
  assert.equal(superAdminView.length, 0);
});

test('In-Person vs Online detection never treats In-Person sessions as video host calls', () => {
  assert.equal(normalizeAppointmentType('In-Person', null), 'In-Person');
  assert.equal(normalizeAppointmentType('regular', ''), 'In-Person');
  assert.equal(normalizeAppointmentType(undefined, undefined), 'In-Person');
  assert.equal(isOnlineSession({ appointment_type: 'In-Person', meeting_link: '' }), false);
  assert.equal(resolveMeetingHostUrl({ appointment_type: 'In-Person', meeting_link: '' }), null);

  // Explicit In-Person remains In-Person even if legacy row contains whitespace link
  assert.equal(isOnlineSession({ appointment_type: 'In-Person', meeting_link: '   ' }), false);

  // Online / legacy video_call / meeting_link sessions resolve to host launch URLs
  assert.equal(normalizeAppointmentType('Online', null), 'Online');
  assert.equal(normalizeAppointmentType('video_call', null), 'Online');
  assert.equal(normalizeAppointmentType(undefined, 'meet.google.com/abc-defg-hij'), 'Online');
  assert.equal(
    isOnlineSession({ appointment_type: 'video_call', meeting_link: 'https://meet.google.com/xyz-123' }),
    true
  );
  assert.equal(
    resolveMeetingHostUrl({ appointment_type: 'Online', meeting_link: 'https://meet.google.com/xyz-123' }),
    'https://meet.google.com/xyz-123'
  );
  assert.equal(
    resolveMeetingHostUrl({ appointment_type: 'Online', meeting_link: 'meet.google.com/xyz-123' }),
    'https://meet.google.com/xyz-123'
  );
  assert.equal(
    resolveMeetingHostUrl({ appointment_type: 'Online', meeting_platform: 'Zoom', meeting_link: '' }),
    'https://zoom.us/start'
  );
  assert.equal(
    resolveMeetingHostUrl({ appointment_type: 'Online', meeting_platform: 'Microsoft Teams', meeting_link: '' }),
    'https://teams.microsoft.com'
  );
  assert.equal(
    resolveMeetingHostUrl({ appointment_type: 'Online', meeting_platform: 'Google Meet', meeting_link: '' }),
    'https://meet.google.com/sixs-telehealth'
  );
});

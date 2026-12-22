import assert from 'node:assert/strict';
import test from 'node:test';
import {
  categorizeOnboardRows,
  mapPatientPackages,
  onboardTypeForTab,
  resolveOnboardStatus,
} from '../src/lib/onboardingService';
import { buildRegistrationFieldOverrides, LEVEL_OF_PLAY_OPTIONS } from '../src/lib/registrationFieldConfig';

const regs = [
  { id: 1, category: 'athlete', email: 'a@x.com', reg_date: '2026-01-01' },
  { id: 2, category: 'Special Athlete', email: 'b@x.com', reg_date: '2026-01-03' },
  { id: 3, category: 'visitor', email: 'v@x.com' },
  { id: 4, category: 'athlete', college: 'Hosmat College', coach_email: 'hc@x.com', coach_access_active: true, coach_onboarded: true },
  { id: 5, category: 'athlete', college: 'hosmat college', coach_email: 'hc@x.com', coach_access_active: false, coach_onboarded: false },
  { id: 6, category: 'company', college: 'Acme Sports', coach_name: 'Acme Sports', coach_email: 'ACME@x.com' },
  { id: 7, category: 'athlete', coach_name: 'Ravi', coach_email: 'ravi@x.com' },
  { id: 8, category: 'athlete', coach_email: 'ravi@x.com', coach_access_active: true },
  { id: 9, category: 'athlete', coach_email: 'no-at-sign' },
  { id: 10, category: 'athlete', email: 'p@x.com', project_id: 12 },
];

test('onboarding tabs follow legacy it_athlete_visitors.php grouping', () => {
  const tabs = categorizeOnboardRows(regs);
  assert.deepEqual(tabs.athlete.map((r) => r.id).sort((a, b) => a - b), [1, 2, 4, 5, 7, 8, 9]);
  assert.deepEqual(tabs.visitor.map((r) => r.id), [3]);
  // college grouped case-insensitively; MAX(id), MIN(access), MAX(onboarded)
  const colleges = tabs.college.filter((r) => /hosmat/i.test(r.college));
  assert.equal(colleges.length, 1);
  assert.equal(colleges[0].id, 5);
  assert.equal(colleges[0].coach_access_active, false);
  assert.equal(colleges[0].coach_onboarded, true);
  // "Hosmat College" is an institution -> not a company; Acme is
  assert.deepEqual(tabs.company.map((r) => r.id), [6]);
  // coach: valid email, no college, grouped by email
  assert.equal(tabs.coach.length, 1);
  assert.equal(tabs.coach[0].id, 8);
  assert.equal(tabs.coach[0].coach_name, 'Ravi');
  assert.equal(tabs.coach[0].coach_access_active, false, 'MIN over the group');
});

test('onboard type per tab', () => {
  assert.equal(onboardTypeForTab('athlete'), 'identity');
  assert.equal(onboardTypeForTab('visitor'), 'identity');
  for (const t of ['college', 'company', 'coach'] as const) assert.equal(onboardTypeForTab(t), 'coach');
});

test('status is derived from real logins, preferring the registration link', () => {
  const accounts = [
    { email: 'other@x.com', role: 'Athlete', registration_id: 1, is_active: true, password: 'p1' },
    { email: 'a@x.com', role: 'Specialist', is_active: true },
  ];
  const s1 = resolveOnboardStatus('athlete', regs[0], accounts);
  assert.equal(s1.onboarded, true);
  assert.equal(s1.username, 'other@x.com');
  assert.equal(s1.password_display, 'p1');
  const s2 = resolveOnboardStatus('athlete', regs[1], accounts);
  assert.equal(s2.onboarded, false, 'a staff login with the same email is not a portal login');
  const coachRow = { id: 4, coach_email: 'hc@x.com', coach_onboarded: true, coach_access_active: true };
  const s3 = resolveOnboardStatus('college', coachRow, [{ email: 'HC@x.com', role: 'Coach', is_active: false }]);
  assert.equal(s3.onboarded, true);
  assert.equal(s3.is_active, false, 'inactive Coach login means access is not active');
});

test('patient packages: latest active row per registration with remaining sessions', () => {
  const map = mapPatientPackages([
    { id: 1, registration_id: 9, total_sessions: 10, sessions_completed: 2, status: 'active', package_name: 'Old' },
    { id: 3, registration_id: 9, total_sessions: 12, sessions_completed: 15, status: 'active', package_name: 'New' },
    { id: 4, registration_id: 8, total_sessions: 5, sessions_completed: 0, status: 'completed' },
  ]);
  assert.equal(map['9'].package_name, 'New');
  assert.equal(map['9'].db_id, 3);
  assert.equal(map['9'].completed_sessions, 12, 'completed is capped at total');
  assert.equal(map['9'].remaining_sessions, 0);
  assert.equal(map['8'], undefined);
});

test('registration field overrides mirror api_get_registration_config.php', () => {
  const o = buildRegistrationFieldOverrides([
    { field_key: 'gender', field_label: 'Sex', field_type: 'select', field_options: ['M', 'F', ' '] },
    { field_key: 'level', field_label: 'Tier', field_options: ['A'] },
    { field_key: '', field_label: 'ignored' },
  ]);
  assert.deepEqual(o.gender, { label: 'Sex', options: ['M', 'F'] });
  assert.deepEqual(o.level, { label: 'Level of Play', options: LEVEL_OF_PLAY_OPTIONS });
  assert.equal(Object.keys(o).length, 2);
  assert.deepEqual(buildRegistrationFieldOverrides(null), {});
});

import assert from 'node:assert/strict';
import test from 'node:test';
import {
  buildCoachDirectory,
  buildCollegeDirectory,
  buildCompanyDirectory,
  internsForCoordinator,
  internsOfOrganization,
  parseAmountPaid,
  squadForCoach,
} from '../src/lib/organizationDirectory';
// @ts-ignore - plain JS server module
import { normalizeCoachRegistration } from '../server/coachApi.js';

const regs = [
  { id: 1, category: 'athlete', coach_email: 'C@x.com', amount_paid: '1,000' },
  { id: 2, category: 'special_athlete', coach_email: 'c@x.com', amount_paid: 'N/A' },
  { id: 3, category: 'coach', coach_email: 'c@x.com', amount_paid: '' },
  { id: 4, category: 'intern', college: 'Hosmat College', coord_email: 'co@x.com', coord_name: 'Annie', amount_paid: '500', reg_date: '2026-01-02' },
  { id: 5, category: 'intern', college: ' hosmat college ', coord_email: 'co@x.com', amount_paid: '250.5', reg_date: '2026-03-01' },
  { id: 6, category: 'athlete', college: 'Hosmat College' },
];

test('amount parsing matches legacy CAST(NULLIF(..., "N/A"))', () => {
  assert.equal(parseAmountPaid('1,000'), 1000);
  assert.equal(parseAmountPaid('N/A'), 0);
  assert.equal(parseAmountPaid(''), 0);
  assert.equal(parseAmountPaid(null), 0);
});

test('coach directory stats per coach email', () => {
  const [row] = buildCoachDirectory([{ id: 9, first_name: 'Ravi', last_name: 'K', email: 'c@x.com', institution_name: 'ROOTS Academy' }], regs);
  assert.equal(row.coach_name, 'Ravi K');
  assert.equal(row.people_count, 3);
  assert.equal(row.athlete_count, 2);
  assert.equal(row.total_collection, 1000);
});

test('college directory groups interns case-insensitively; companies by exact name', () => {
  const colleges = buildCollegeDirectory(regs);
  assert.equal(colleges.length, 1);
  assert.equal(colleges[0].intern_count, 2);
  assert.equal(colleges[0].coordinator_name, 'Annie');
  assert.equal(colleges[0].total_collection, 750.5);
  const companies = buildCompanyDirectory(regs);
  assert.deepEqual(companies.map((c) => c.college_name).sort(), ['Hosmat College', 'hosmat college']);
  assert.equal(internsOfOrganization(regs, 'HOSMAT COLLEGE').length, 2);
});

test('coach dashboard lists', () => {
  assert.deepEqual(squadForCoach(regs, 'c@X.com').map((r) => r.id).sort(), [1, 2]);
  assert.deepEqual(internsForCoordinator(regs, 'CO@x.com').map((r) => r.id).sort(), [4, 5]);
  assert.deepEqual(squadForCoach(regs, ''), []);
});

test('coach registration validation and "Other" handling (api_submit_coach_registration.php)', () => {
  const base = {
    firstName: 'A', lastName: 'B', email: 'A@X.COM', dob: '1990-01-01', gender: 'Male', nationality: 'Indian', language: 'Hindi',
    phone: '1', addressLine1: 'x', pin: '560001', city: 'c', state: 's', sport: 'Hockey', experience: '0', role: 'Head Coach',
    level: 'State', club: 'ROOTS Academy', instType: 'DYES', consent: true,
  };
  const ok = normalizeCoachRegistration(base);
  assert.equal(ok.error, undefined);
  assert.equal(ok.email, 'a@x.com');
  assert.equal(ok.row.institution_name, 'ROOTS Academy');
  assert.equal(ok.row.years_experience, 0);
  assert.equal(normalizeCoachRegistration({ ...base, consent: false }).error, 'Required fields are missing or invalid.');
  assert.equal(normalizeCoachRegistration({ ...base, experience: '-1' }).error, 'Required fields are missing or invalid.');
  assert.equal(normalizeCoachRegistration({ ...base, email: 'bad' }).error, 'Required fields are missing or invalid.');
  const other = normalizeCoachRegistration({ ...base, club: 'Other', otherClubText: 'City FC', role: 'Other', otherRoleText: '' });
  assert.equal(other.row.institution_name, 'City FC');
  assert.equal(other.row.coaching_role, 'Other', 'empty "other" text keeps the literal value, as legacy');
});

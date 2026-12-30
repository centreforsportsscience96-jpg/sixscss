import { test } from 'node:test';
import assert from 'node:assert/strict';
import { findOwnStaff, hodDepartmentIds, ownReportKinds, ownSessions, visibleSessions } from '../src/lib/specialistScope';

const SNC_COACH = 7;
const PHYSIO = 8;
const PHYSIO_DEPT = 'Physiotherapy & Rehabilitation';
const SNC_DEPT = 'Strength & Conditioning';
const session = (id: number, registration_id: number, staff_id: number | null, department_id: number | null, department_name: string, status = 'scheduled') =>
  ({ id, registration_id, staff_id, department_id, department_name, status });

const sessions = [
  session(1, 50, PHYSIO, 1, PHYSIO_DEPT),
  session(2, 51, PHYSIO, 1, PHYSIO_DEPT),
  session(3, 50, SNC_COACH, 3, SNC_DEPT),
  session(4, 52, SNC_COACH, 3, SNC_DEPT, 'cancelled'),
  session(5, 53, null, 3, SNC_DEPT),
];

test('an S&C specialist does not see physio patients booked with someone else', () => {
  assert.deepEqual(ownSessions(sessions, SNC_COACH).map((s) => s.id), [3, 4]);
  assert.deepEqual(ownSessions(sessions, PHYSIO).map((s) => s.id), [1, 2]);
});

test('a login without a staff record sees nobody, including unassigned appointments', () => {
  assert.deepEqual(ownSessions(sessions, 0), []);
  assert.deepEqual(ownSessions(sessions, NaN), []);
  assert.deepEqual(hodDepartmentIds([], 0), []);
});

test('the appointment decides which department\'s reports open for a shared patient', () => {
  assert.deepEqual(ownReportKinds(sessions, SNC_COACH, 50), ['snc']);
  assert.deepEqual(ownReportKinds(sessions, PHYSIO, 50), ['physio']);
  assert.deepEqual(ownReportKinds(sessions, SNC_COACH, 51), []);
});

test('a specialist booked with one patient in two departments gets both', () => {
  const dual = [...sessions, session(6, 50, SNC_COACH, 1, PHYSIO_DEPT)];
  assert.deepEqual(ownReportKinds(dual, SNC_COACH, 50).sort(), ['physio', 'snc']);
});

test('cancelled appointments and ones without a department open no reports', () => {
  assert.deepEqual(ownReportKinds(sessions, SNC_COACH, 52), []);
  assert.deepEqual(ownReportKinds([session(9, 60, SNC_COACH, null, PHYSIO_DEPT)], SNC_COACH, 60), []);
});

test('only an active HOD mark opens the department queue, for that department alone', () => {
  const map = (department_id: number, is_department_hod: boolean, is_active = true, staff_id = SNC_COACH): any =>
    ({ staff_id, department_id, is_department_hod, is_active });
  const mappings = [map(3, true), map(1, false), map(2, true, false), map(1, true, true, PHYSIO)];
  assert.deepEqual(hodDepartmentIds(mappings, SNC_COACH), [3]);
});

test('a HOD\'s calendar adds their own department only', () => {
  assert.deepEqual(visibleSessions(sessions, SNC_COACH, [3]).map((s) => s.id), [3, 4, 5]);
  assert.deepEqual(visibleSessions(sessions, SNC_COACH, []).map((s) => s.id), [3, 4]);
  assert.deepEqual(visibleSessions(sessions, 0, [1, 3]), []);
});

test('the signed-in specialist is matched by login first, and never to a placeholder', () => {
  const list = [
    { id: 1, email: 'a@x.com', account_id: 'u-1' },
    { id: 2, email: 'b@x.com', account_id: 'u-2' },
    { id: 3, email: 'c@x.com', account_id: 'u-3', has_staff_record: false },
  ];
  assert.equal(findOwnStaff(list, { id: 'u-2', email: 'a@x.com' })?.id, 2);
  assert.equal(findOwnStaff(list, { id: 'zz', email: 'A@x.com' })?.id, 1);
  assert.equal(findOwnStaff(list, { id: 'u-3', email: 'c@x.com' }), undefined);
  assert.equal(findOwnStaff(list, null), undefined);
});

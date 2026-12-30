import { test } from 'node:test';
import assert from 'node:assert/strict';

const storage = new Map<string, string>();
(globalThis as any).localStorage = {
  getItem: (k: string) => storage.get(k) ?? null,
  setItem: (k: string, v: string) => storage.set(k, String(v)),
  removeItem: (k: string) => storage.delete(k),
};

import { resolveStaffDepartments, roleRequiresDepartment, staffWorksInDepartment } from '../src/lib/staffDepartments';
import { filterStaffByExistingUsers } from '../src/lib/supabase';
import {
  assignSpecialistToDepartment,
  deactivateDepartmentMapping,
  loadSpecialistDepartmentMappings,
  saveSpecialistDepartments,
} from '../src/lib/departmentManagement';
import { validateSlotBooking } from '../src/lib/schedulingRules';
// @ts-ignore plain JS server module
import { createStaffWithDepartments } from '../server/userApi.js';

const PHYSIO = 1;
const NUTRITION = 2;
const SNC = 3;
const row = (department_id: number, is_primary = false, is_active = true, staff_id = 7) => ({
  staff_id,
  department_id,
  is_primary,
  is_active,
});

test('a specialist is listed under every department they work in, and no other', () => {
  const depts = resolveStaffDepartments({ id: 7, primary_department_id: PHYSIO }, [row(PHYSIO), row(SNC, true), row(NUTRITION, true, true, 8)]);
  assert.deepEqual(depts, { primaryId: SNC, ids: [PHYSIO, SNC] });
  const staff = { primary_department_id: depts.primaryId, mapped_department_ids: depts.ids };
  assert.equal(staffWorksInDepartment(staff, PHYSIO), true);
  assert.equal(staffWorksInDepartment(staff, String(SNC)), true);
  assert.equal(staffWorksInDepartment(staff, NUTRITION), false);
  assert.equal(staffWorksInDepartment(staff, ''), false);
});

test('the staff record is used only until departments are assigned; removed ones stay removed', () => {
  assert.deepEqual(resolveStaffDepartments({ id: 7, primary_department_id: PHYSIO }, []), { primaryId: PHYSIO, ids: [PHYSIO] });
  assert.deepEqual(resolveStaffDepartments({ id: 7, primary_department_id: PHYSIO }, [row(PHYSIO, true, false)]), { primaryId: 0, ids: [] });
  assert.deepEqual(resolveStaffDepartments({ id: 7, primary_department_id: null }, []), { primaryId: 0, ids: [] });
});

test('two primaries in old data resolve to the one on the staff record', () => {
  assert.equal(resolveStaffDepartments({ id: 7, primary_department_id: SNC }, [row(PHYSIO, true), row(SNC, true)]).primaryId, SNC);
});

test('a login without a staff record is never placed in Physio by default', () => {
  const user: any = { id: 'a1b2c3d4-0000-4000-8000-000000000000', username: 'new', email: 'new@x.in', full_name: 'New Person', role: 'Specialist', is_active: true };
  const [staff] = filterStaffByExistingUsers([], [user]);
  assert.equal(staff.has_staff_record, false);
  assert.equal(staff.account_id, user.id);
  assert.equal(staffWorksInDepartment(staff, PHYSIO), false);
});

test('there is always exactly one primary while departments are added, switched and removed', async () => {
  storage.clear();
  const own = () => loadSpecialistDepartmentMappings(70, true);
  const primaries = async () => (await own()).filter((m) => m.is_primary).map((m) => m.department_id);

  await assignSpecialistToDepartment({ staff_id: 70, department_id: PHYSIO, department_name: 'Physiotherapy' });
  assert.deepEqual(await primaries(), [PHYSIO], 'first department becomes primary');
  await assignSpecialistToDepartment({ staff_id: 70, department_id: SNC, department_name: 'Strength & Conditioning', is_primary: true });
  assert.deepEqual(await primaries(), [SNC]);
  await assignSpecialistToDepartment({ staff_id: 70, department_id: PHYSIO, is_primary: true });
  assert.deepEqual(await primaries(), [PHYSIO], 'an existing department can be made primary');

  const physio = (await own()).find((m) => m.department_id === PHYSIO)!;
  await deactivateDepartmentMapping({ mapping_id: physio.id, staff_id: 70, department_id: PHYSIO, allSessions: [], actor_name: 'IT', actor_role: 'IT Support' });
  assert.deepEqual(await primaries(), [SNC], 'removing the primary promotes the other department');
  await assignSpecialistToDepartment({ staff_id: 70, department_id: PHYSIO });
  assert.deepEqual(await primaries(), [SNC], 'reactivating does not take primary back');
});

test('a booking in one department blocks the same specialist in another', () => {
  const session: any = {
    id: 1, staff_id: 7, department_id: SNC, department_name: 'Strength & Conditioning', athlete_name: 'A',
    scheduled_date: '2027-02-03', scheduled_time: '10:00', status: 'scheduled',
  };
  const ctx: any = {
    dateStr: '2027-02-03', staffId: 7, departmentName: 'Physiotherapy & Rehabilitation',
    sessions: [session], holidays: [], leaves: [], attendance: [], now: new Date(2027, 1, 1, 9, 0),
  };
  assert.equal(validateSlotBooking(ctx, '10:45').ok, false);
  assert.equal(validateSlotBooking({ ...ctx, staffId: 8 }, '10:45').ok, true);
});

/** Records inserts the way the Supabase client would receive them. */
function fakeDb(fail: Record<string, string> = {}) {
  const inserts: Record<string, any[]> = {};
  return {
    inserts,
    from: (table: string) => ({
      insert: (rows: any[]) => {
        inserts[table] = rows;
        const error = fail[table] ? { message: fail[table] } : null;
        const result = { data: error ? null : { id: 42 }, error };
        return { select: () => ({ single: async () => result }), then: (ok: any) => Promise.resolve(result).then(ok) };
      },
    }),
  };
}
const account = { userId: 'u', fullName: 'N', email: 'n@x.in', designation: 'Specialist' };

test('creating a specialist saves every chosen department with one primary', async () => {
  const db = fakeDb();
  const err = await createStaffWithDepartments(db, { ...account, departmentIds: [PHYSIO, SNC, SNC], primaryDepartmentId: SNC });
  assert.equal(err, null);
  assert.equal(db.inserts.staff[0].primary_department_id, SNC);
  assert.deepEqual(db.inserts.specialist_departments, [
    { staff_id: 42, department_id: PHYSIO, is_primary: false, is_active: true },
    { staff_id: 42, department_id: SNC, is_primary: true, is_active: true },
  ]);
});

test('creating one without departments guesses nothing, and failures are reported', async () => {
  const db = fakeDb();
  assert.equal(await createStaffWithDepartments(db, { ...account, departmentIds: [] }), null);
  assert.equal(db.inserts.staff[0].primary_department_id, null);
  assert.equal(db.inserts.specialist_departments, undefined);
  assert.equal(await createStaffWithDepartments(fakeDb({ staff: 'no' }), { ...account, departmentIds: [1] }), 'no');
  assert.equal(await createStaffWithDepartments(fakeDb({ specialist_departments: 'bad' }), { ...account, departmentIds: [1] }), 'bad');
});

test('only patient-facing roles must have a department', () => {
  for (const r of ['Specialist', 'Department Head', 'Physio Specialist']) assert.equal(roleRequiresDepartment(r), true, r);
  for (const r of ['Coach', 'Centre Head', 'Admin', 'Accountant']) assert.equal(roleRequiresDepartment(r), false, r);
});

test('saving departments from the user list adds, removes and sets the primary in one go', async () => {
  storage.clear();
  const staff: any = { id: 71, primary_department_id: 0, mapped_department_ids: [] };
  const names = [{ id: PHYSIO, name: 'Physiotherapy' }, { id: NUTRITION, name: 'Nutrition' }, { id: SNC, name: 'Strength & Conditioning' }];
  const save = (ids: number[], primary: number, allSessions: any[] = []) =>
    saveSpecialistDepartments({ staff, department_ids: ids, primary_department_id: primary, departments: names, allSessions, actor_name: 'IT', actor_role: 'IT Support' });
  const now = async () => resolveStaffDepartments(staff, await loadSpecialistDepartmentMappings());

  await save([PHYSIO, SNC], SNC);
  assert.deepEqual(await now(), { primaryId: SNC, ids: [SNC, PHYSIO] });

  const upcoming = { id: 5, staff_id: 71, department_id: SNC, scheduled_date: '2999-01-01', status: 'scheduled' };
  const res = await save([PHYSIO, NUTRITION], NUTRITION, [upcoming, { ...upcoming, id: 6, staff_id: 99 }]);
  assert.equal(res.affectedUpcomingCount, 1);
  const after = await now();
  assert.equal(after.primaryId, NUTRITION);
  assert.deepEqual([...after.ids].sort(), [PHYSIO, NUTRITION]);

  await save([], 0);
  assert.deepEqual(await now(), { primaryId: 0, ids: [] });
});

test('IT can mark and unmark a HOD, and other saves leave the setting alone', async () => {
  storage.clear();
  const staff: any = { id: 72, primary_department_id: 0, mapped_department_ids: [] };
  const save = (ids: number[], hod_department_ids?: number[]) =>
    saveSpecialistDepartments({ staff, department_ids: ids, primary_department_id: PHYSIO, hod_department_ids, departments: [], allSessions: [], actor_name: 'IT', actor_role: 'IT Support' });
  const hods = async () =>
    (await loadSpecialistDepartmentMappings(72, true)).filter((m) => m.is_department_hod).map((m) => m.department_id);

  await save([PHYSIO, SNC], [SNC]);
  assert.deepEqual(await hods(), [SNC]);
  await save([PHYSIO, SNC]);
  assert.deepEqual(await hods(), [SNC]);
  await save([PHYSIO, SNC], [PHYSIO]);
  assert.deepEqual(await hods(), [PHYSIO]);
  await save([PHYSIO, SNC], []);
  assert.deepEqual(await hods(), []);

  await save([PHYSIO, SNC], [SNC]);
  await save([PHYSIO], []);
  await save([PHYSIO, SNC], []);
  assert.deepEqual(await hods(), [], 'a department added back does not bring the old HOD access with it');
});

import { SpecialistDepartmentMapping, SpecialistStaff, UserAccount } from '../types';
import { filterStaffByExistingUsers, isSupabaseConfigured, usersToStaffList } from './supabase';

type MappingLike = Pick<SpecialistDepartmentMapping, 'staff_id' | 'department_id' | 'is_primary' | 'is_active'>;

/**
 * The departments a specialist works in. `specialist_departments` decides as soon as it holds any row for
 * them (deactivated rows included, so a removed department stays removed); before that, the single
 * department on their staff record is used.
 */
export function resolveStaffDepartments(
  staff: { id: number | string; primary_department_id?: number | null },
  mappings: MappingLike[]
): { primaryId: number; ids: number[] } {
  const recordPrimary = Number(staff.primary_department_id) || 0;
  const rows = (mappings || []).filter((m) => Number(m.staff_id) === Number(staff.id));
  if (rows.length === 0) {
    return { primaryId: recordPrimary, ids: recordPrimary > 0 ? [recordPrimary] : [] };
  }
  const active = rows.filter((m) => m.is_active);
  const ids = [...new Set(active.map((m) => Number(m.department_id)))];
  const flagged = active.filter((m) => m.is_primary).map((m) => Number(m.department_id));
  // Older data can hold two primaries: the one matching the staff record wins.
  const primaryId = flagged.includes(recordPrimary)
    ? recordPrimary
    : flagged[0] ?? (ids.includes(recordPrimary) ? recordPrimary : ids[0] ?? 0);
  return { primaryId, ids };
}

/** Bookable specialists, each with their real departments. */
export function buildSpecialistList(
  staffRows: any[],
  usersList: UserAccount[],
  mappings: MappingLike[]
): SpecialistStaff[] {
  if (!isSupabaseConfigured) return usersToStaffList(usersList);
  const withDepartments = (staffRows || []).map((row) => {
    const { primaryId, ids } = resolveStaffDepartments(row, mappings);
    return { ...row, primary_department_id: primaryId, mapped_department_ids: ids };
  });
  return filterStaffByExistingUsers(withDepartments, usersList);
}

export function staffWorksInDepartment(
  staff: Pick<SpecialistStaff, 'primary_department_id' | 'mapped_department_ids'>,
  departmentId: number | string
): boolean {
  const id = Number(departmentId);
  if (!(id > 0)) return false;
  return (
    Number(staff.primary_department_id) === id || (staff.mapped_department_ids || []).some((d) => Number(d) === id)
  );
}

/** Clinicians who treat patients need a department; for coaches and centre heads it is optional. */
export function roleRequiresDepartment(role?: string | null): boolean {
  return /specialist|physio|doctor|department head|nutrition|psycholog|biomechan|counsellor/i.test(role || '');
}

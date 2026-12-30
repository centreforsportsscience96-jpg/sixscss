import { SpecialistStaff, UserAccount } from '../types';
import { getActiveStaffUsers } from './supabase';

type Person = Pick<UserAccount, 'id' | 'role'>;

/** People without a department share work inside these teams. */
function team(role?: string | null): string {
  const r = String(role || '').trim().toLowerCase();
  if (['centre head', 'director', 'super admin'].includes(r)) return 'management';
  if (['admin', 'admin/frontdesk', 'frontdesk', 'front desk'].includes(r)) return 'admin';
  return r;
}

export function departmentIdsOf(userId: string, staffList: SpecialistStaff[]): number[] {
  const row = staffList.find((s) => s.account_id === String(userId));
  return [...new Set([Number(row?.primary_department_id), ...(row?.mapped_department_ids || []).map(Number)])].filter((id) => id > 0);
}

/**
 * Who may take over someone's work during leave: colleagues of the same department, or of the same team for
 * IT Support, front desk and management. When there is nobody, the people who approve leave are offered.
 */
export function handoverChoices(
  me: Person,
  users: UserAccount[],
  staffList: SpecialistStaff[]
): { people: UserAccount[]; fallback: boolean } {
  const others = getActiveStaffUsers(users).filter((u) => String(u.id) !== String(me.id));
  const managers = others.filter((u) => team(u.role) === 'management');
  const myTeam = team(me.role);
  const isClinical = !['management', 'admin', 'it support'].includes(myTeam) && staffList.some((s) => s.account_id === String(me.id));
  const mine = departmentIdsOf(me.id, staffList);
  const people = isClinical
    ? others.filter((u) => departmentIdsOf(u.id, staffList).some((id) => mine.includes(id)))
    : others.filter((u) => team(u.role) === myTeam);
  return people.length > 0 ? { people, fallback: false } : { people: managers, fallback: true };
}

import type { DepartmentKind, SpecialistDepartmentMapping, SpecialistStaff } from '../types';
import { resolveDepartmentKindFromName } from './departmentHelpers';

/**
 * Which patients and sessions belong to a specialist's own screens. The appointment decides: never the patient's
 * registration department, and never the specialist's department alone.
 */
interface SessionLike {
  registration_id: number;
  staff_id?: number | null;
  department_id?: number | null;
  department_name?: string;
  status?: string | null;
}

export function ownSessions<T extends SessionLike>(sessions: T[], staffId: number): T[] {
  if (!(Number(staffId) > 0)) return [];
  return sessions.filter((s) => Number(s.staff_id) === Number(staffId));
}

/** The signed-in user's own staff record; never someone else's, and never a placeholder for a login without one. */
export function findOwnStaff<T extends Pick<SpecialistStaff, 'account_id' | 'email' | 'has_staff_record'>>(
  staffList: T[],
  user?: { id?: string | number; email?: string } | null
): T | undefined {
  const email = (user?.email || '').toLowerCase();
  const recorded = staffList.filter((s) => s.has_staff_record !== false);
  return (
    recorded.find((s) => Boolean(user?.id) && s.account_id === String(user?.id)) ||
    recorded.find((s) => Boolean(email) && s.email?.toLowerCase() === email)
  );
}

/** Sessions on a specialist's calendar: their own, plus every session of a department they head. */
export function visibleSessions<T extends SessionLike>(sessions: T[], staffId: number, headedIds: number[]): T[] {
  if (!(Number(staffId) > 0)) return [];
  return sessions.filter(
    (s) => Number(s.staff_id) === Number(staffId) || headedIds.includes(Number(s.department_id))
  );
}

/** Departments whose reports this specialist may open for this patient, from their own appointments. */
export function ownReportKinds(sessions: SessionLike[], staffId: number, registrationId: number): DepartmentKind[] {
  const kinds = ownSessions(sessions, staffId)
    // Without a department on the appointment, the shown name is only a guess: it opens no department's reports
    .filter(
      (s) =>
        Number(s.registration_id) === Number(registrationId) && s.status !== 'cancelled' && Number(s.department_id) > 0
    )
    .map((s) => resolveDepartmentKindFromName(s.department_name || ''))
    .filter((k) => k !== 'other') as DepartmentKind[];
  return [...new Set(kinds)];
}

/** Departments this specialist heads. */
export function hodDepartmentIds(mappings: SpecialistDepartmentMapping[], staffId: number): number[] {
  if (!(Number(staffId) > 0)) return [];
  return mappings
    .filter((m) => Number(m.staff_id) === Number(staffId) && m.is_active && m.is_department_hod)
    .map((m) => Number(m.department_id));
}

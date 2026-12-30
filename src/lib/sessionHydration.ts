import type { Department, SessionAllocation } from '../types';
import { normalizeAppointmentType } from './schedulingRules';

/**
 * public.session_allocations stores only ids (registration_id, staff_id, department_id). Every screen that shows
 * sessions, or applies department rules to them (duration, buffer, clinical workspace), must resolve the names
 * through this module so all dashboards agree.
 */
export const UNKNOWN_DEPARTMENT_NAME = 'General Department';
export const UNKNOWN_SPECIALIST_NAME = 'Assigned Specialist';

export interface SessionLookups {
  registrations?: any[];
  /** Raw staff rows (including inactive staff, so past sessions keep their specialist's name). */
  staff?: any[];
  departments?: Array<Pick<Department, 'id' | 'name'>>;
}

function indexById(rows: any[] | undefined): Map<number, any> {
  const map = new Map<number, any>();
  for (const row of rows || []) {
    const id = Number(row?.id);
    if (id > 0 && !map.has(id)) map.set(id, row);
  }
  return map;
}

const text = (value: unknown): string => String(value ?? '').trim();
const known = (value: unknown, placeholder: string): string => {
  const v = text(value);
  return v === placeholder ? '' : v;
};

/**
 * Fill athlete / specialist / department names on session rows. The session's own ids always win; names already on
 * the row are only used when an id cannot be resolved. Safe to run repeatedly on the same rows.
 */
export function hydrateSessionAllocations<T extends Record<string, any>>(
  rows: T[],
  lookups: SessionLookups
): Array<T & SessionAllocation> {
  const regs = indexById(lookups.registrations);
  const staff = indexById(lookups.staff);
  const depts = indexById(lookups.departments);
  const deptName = (id: unknown): string => text(depts.get(Number(id))?.name);

  return (rows || []).map((row) => {
    const reg = regs.get(Number(row.registration_id));
    const specialist = staff.get(Number(row.staff_id));
    const appointmentType = normalizeAppointmentType(row.appointment_type, row.meeting_link);
    const online = appointmentType === 'Online';
    const athletePlaceholder = `Athlete #${row.registration_id || row.id}`;

    return {
      ...row,
      athlete_name: text(reg?.full_name) || text(row.athlete_name) || athletePlaceholder,
      athlete_uid: text(reg?.athlete_uid) || text(row.athlete_uid),
      sport_type: text(reg?.sport_type) || text(row.sport_type) || 'General',
      specialist_name:
        text(specialist?.full_name) ||
        known(row.specialist_name, UNKNOWN_SPECIALIST_NAME) ||
        UNKNOWN_SPECIALIST_NAME,
      // Counselling sessions have no department_id: use the specialist's department before the patient's.
      department_name:
        deptName(row.department_id) ||
        known(row.department_name, UNKNOWN_DEPARTMENT_NAME) ||
        deptName(specialist?.primary_department_id) ||
        deptName(reg?.allotted_department_id) ||
        text(reg?.referred_to_department) ||
        UNKNOWN_DEPARTMENT_NAME,
      scheduled_date: text(row.scheduled_date).slice(0, 10),
      scheduled_time: text(row.scheduled_time) || '09:00 AM',
      session_type: text(row.session_type) || 'Consultation',
      appointment_type: appointmentType,
      meeting_platform: online ? row.meeting_platform || 'Google Meet' : undefined,
      meeting_link: online ? row.meeting_link || undefined : undefined,
      status: row.status || 'scheduled',
    } as unknown as T & SessionAllocation;
  });
}

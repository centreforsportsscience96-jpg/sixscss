import { callDatabase } from './appointmentChanges';
import { isSupabaseConfigured } from './supabase';

/**
 * Group sessions. The database saves the group and every patient's appointment together, or nothing at all
 * (supabase/migrations/20261226000400_booking_rules.sql).
 */
export const DEFAULT_GROUP_CAPACITY = 15;
/** Screens that list appointments reload when they hear this. */
export const APPOINTMENTS_UPDATED = 'sixs-appointments-updated';

const MIGRATION = '20261226000400_booking_rules.sql';

export interface GroupBooking {
  title?: string;
  departmentId: number;
  staffId: number;
  /** YYYY-MM-DD */
  date: string;
  /** HH:MM, 24 hours */
  time: string;
  patientIds: Array<number | string>;
  capacity: number;
  location?: string;
  /** IT Support only: why a specialist who is not In Office today is booked anyway */
  overrideReason?: string;
}

/** What is still missing, or null when the booking can be sent. */
export function groupBookingProblem(b: GroupBooking): string | null {
  if (!(b.departmentId > 0)) return 'Choose a department.';
  if (!(b.staffId > 0)) return 'Choose a specialist.';
  if (!b.date || !b.time) return 'Choose a date and a time.';
  if (b.patientIds.length === 0) return 'Add at least one patient.';
  if (b.patientIds.some((id) => !(Number(id) > 0))) return 'One of the patients is not saved yet. Refresh the page and choose them again.';
  if (!Number.isInteger(b.capacity) || b.capacity < 1 || b.capacity > 200) return 'The maximum number of patients must be between 1 and 200.';
  if (b.patientIds.length > b.capacity) return `You chose ${b.patientIds.length} patients, but the maximum for this group is ${b.capacity}.`;
  return null;
}

/** Returns the new group's id, or why nothing was saved. */
export async function bookGroupSession(b: GroupBooking): Promise<{ id: number | null; error: string | null }> {
  const problem = groupBookingProblem(b);
  if (problem) return { id: null, error: problem };
  if (!isSupabaseConfigured) return { id: Date.now(), error: null };
  const { data, error } = await callDatabase<number>(
    'app_book_group_session',
    {
      p_title: b.title?.trim() || null,
      p_department_id: b.departmentId,
      p_staff_id: b.staffId,
      p_date: b.date,
      p_time: b.time,
      p_patient_ids: b.patientIds.map(Number),
      p_capacity: b.capacity,
      p_location: b.location?.trim() || null,
      p_override_reason: b.overrideReason?.trim() || null,
    },
    MIGRATION
  );
  if (!error) window.dispatchEvent(new Event(APPOINTMENTS_UPDATED));
  return { id: data, error };
}

export async function cancelGroupSession(groupId: number, reason: string): Promise<string | null> {
  const { error } = await callDatabase('app_cancel_group_session', { p_group_id: groupId, p_reason: reason }, MIGRATION);
  if (!error) window.dispatchEvent(new Event(APPOINTMENTS_UPDATED));
  return error;
}

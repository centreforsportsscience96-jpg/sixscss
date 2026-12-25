import type { SessionAllocation } from '../types';

type SaveResult = { success: boolean; message?: string };

const STALE_MESSAGE =
  'This appointment has changed since you opened it (already reassigned, completed or cancelled). Refresh and try again.';

const staffIdOrNull = (id: unknown): number | null => (Number(id) > 0 ? Number(id) : null);

/** Update an open appointment only while it still belongs to the specialist shown on screen. */
async function updateOpenAppointment(
  client: any,
  appointment: SessionAllocation,
  changes: Record<string, unknown>
): Promise<SaveResult> {
  const currentStaffId = staffIdOrNull(appointment.staff_id);
  const base = client
    .from('session_allocations')
    .update({ ...changes, updated_at: new Date().toISOString() })
    .eq('id', appointment.id)
    .not('status', 'in', '(completed,cancelled)');
  const { data, error } = await (
    currentStaffId ? base.eq('staff_id', currentStaffId) : base.is('staff_id', null)
  ).select('id');
  if (error) return { success: false, message: `The appointment could not be saved: ${error.message}` };
  if (!data?.length) return { success: false, message: STALE_MESSAGE };
  return { success: true };
}

/** Move the appointment to its new specialist in the database. */
export async function persistReassignment(
  client: any,
  appointment: SessionAllocation,
  replacement: { id: number; full_name: string },
  reason: string
): Promise<SaveResult> {
  const previousStaffId = staffIdOrNull(appointment.staff_id);
  const saved = await updateOpenAppointment(client, appointment, {
    staff_id: replacement.id,
    status: 'scheduled',
    reassigned_from_staff_id: previousStaffId,
    reassignment_reason: reason,
  });
  if (!saved.success || !previousStaffId) return saved;

  // The patient's own page and its cancel button read the current slot from the registration.
  const { error } = await client
    .from('registrations')
    .update({ allotted_staff_id: replacement.id, specialist_name: replacement.full_name })
    .eq('id', appointment.registration_id)
    .eq('allotted_staff_id', previousStaffId)
    .eq('appointment_date', appointment.scheduled_date)
    .eq('appointment_time', appointment.scheduled_time);
  if (error) console.warn('Registration slot could not follow the reassignment:', error.message);
  return saved;
}

export function persistWaitlist(client: any, appointment: SessionAllocation, reason: string): Promise<SaveResult> {
  return updateOpenAppointment(client, appointment, {
    status: 'reassignment_required',
    reassignment_reason: `Waitlisted: ${reason}`,
  });
}

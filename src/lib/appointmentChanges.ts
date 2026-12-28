import { supabase } from './supabase';

/**
 * Changing the specialist of an appointment, or cancelling it. The database decides
 * (supabase/migrations/20261226000200_appointment_override.sql); the check here only hides the buttons.
 */
export const canChangeAppointments = (role: string): boolean => role === 'IT Support';

export interface SpecialistChoice {
  staff_id: number;
  full_name: string;
  designation: string | null;
  /** Why this person cannot be chosen by anyone */
  blocked: string | null;
  /** What needs a ticked override */
  warning: string | null;
}

export interface AppointmentRef {
  id: number;
  patient: string;
  date: string;
  time: string;
  staffId: number | null;
  specialist: string;
  departmentId: number | null;
  department: string;
}

/** Calls a database function; `migration` is named when that file has not been run yet. */
export async function callDatabase<T>(
  name: string,
  args: Record<string, unknown>,
  migration = '20261226000200_appointment_override.sql'
): Promise<{ data: T | null; error: string | null }> {
  const { data, error } = await supabase.rpc(name, args);
  if (!error) return { data: data as T, error: null };
  return {
    data: null,
    error:
      error.code === 'PGRST202'
        ? `The database is not updated yet. Run ${migration} first.`
        : error.message,
  };
}

export const loadSpecialistChoices = (appointmentId: number, departmentId: number | null) =>
  callDatabase<SpecialistChoice[]>('app_appointment_specialists', { p_appointment_id: appointmentId, p_department_id: departmentId });

/** Returns the new specialist's name. */
export const changeSpecialist = (
  appointment: AppointmentRef,
  choice: { staffId: number; departmentId: number | null; reason: string; override: boolean }
) =>
  callDatabase<string>('app_change_appointment_specialist', {
    p_appointment_id: appointment.id,
    p_staff_id: choice.staffId,
    p_reason: choice.reason,
    p_expected_staff_id: appointment.staffId,
    p_department_id: choice.departmentId,
    p_override: choice.override,
  });

export const cancelAppointment = (appointmentId: number, reason: string) =>
  callDatabase<null>('app_cancel_appointment', { p_appointment_id: appointmentId, p_reason: reason });

/** For older bookings that exist only on the patient's record. */
export const clearPatientBooking = (registrationId: number, date: string, reason: string) =>
  callDatabase<null>('app_clear_patient_booking', { p_registration_id: registrationId, p_date: date, p_reason: reason });

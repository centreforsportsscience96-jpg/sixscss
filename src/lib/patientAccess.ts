import { authFetch } from './db';
import { isSupabaseConfigured } from './supabase';

/**
 * Ask the server before opening a patient's clinical file. The database checks the signed-in user's own
 * appointments and writes the visit (or the refusal) to the audit log.
 * If the server cannot answer, the page opens but shows only what row security lets this user read.
 */
export async function openPatientRecord(
  registrationId: number,
  kind: string
): Promise<{ allowed: boolean; message: string }> {
  if (!isSupabaseConfigured) return { allowed: true, message: '' };
  try {
    const res = await authFetch('/api/clinical/open', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ registration_id: registrationId, kind }),
    });
    if (res.status === 403) {
      return { allowed: false, message: 'You do not have access to this patient: no appointment is booked with you.' };
    }
  } catch {
    // Offline: nothing to log
  }
  return { allowed: true, message: '' };
}

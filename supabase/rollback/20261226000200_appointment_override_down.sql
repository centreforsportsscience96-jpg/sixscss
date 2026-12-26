-- Undo 20261226000200_appointment_override.sql. Appointments, reasons and the change history are kept.
BEGIN;
DROP TRIGGER IF EXISTS trg_guard_appointment_change ON public.session_allocations;
DROP FUNCTION IF EXISTS public.app_guard_appointment_change();
DROP FUNCTION IF EXISTS public.app_change_appointment_specialist(INT, INT, TEXT, INT, INT, BOOLEAN);
DROP FUNCTION IF EXISTS public.app_cancel_appointment(INT, TEXT);
DROP FUNCTION IF EXISTS public.app_clear_patient_booking(INT, DATE, TEXT);
DROP FUNCTION IF EXISTS public.app_appointment_specialists(INT, INT);
DROP FUNCTION IF EXISTS public.app_appointment_specialists_internal(INT, INT);
DROP FUNCTION IF EXISTS public.app_free_patient_slot(INT, DATE, TIME);
DROP FUNCTION IF EXISTS public.app_require_open_appointment(INT, TEXT, TEXT);
DROP FUNCTION IF EXISTS public.app_note_appointment_change(TEXT, TEXT, INT, JSONB, JSONB, TEXT);
DROP FUNCTION IF EXISTS public.app_tell_specialist(INT, TEXT, TEXT, TEXT, INT);
DROP FUNCTION IF EXISTS public.app_can_change_appointments();
DROP FUNCTION IF EXISTS public.app_session_minutes(TEXT);
NOTIFY pgrst, 'reload schema';
COMMIT;

-- Undo 20261226000400_booking_rules.sql. Bookings, groups and their links stay; only the rules go.
-- Afterwards run 20261226000200_appointment_override.sql again (and 20261226000300 after it), so the
-- "Change specialist" list works on its own.
BEGIN;
DROP TRIGGER IF EXISTS trg_booking_rules ON public.session_allocations;
DROP TRIGGER IF EXISTS trg_group_members ON public.session_allocations;
DROP TRIGGER IF EXISTS trg_booking_rules ON public.group_sessions;
DROP FUNCTION IF EXISTS public.app_guard_booking(), public.app_guard_group_session(), public.app_refresh_group_session(),
    public.app_book_group_session(TEXT, INT, INT, DATE, TIME, INT[], INT, TEXT, TEXT),
    public.app_cancel_group_session(INT, TEXT),
    public.app_check_specialist_booking(INT, INT, TEXT, DATE, TIME, TIME, TEXT, INT),
    public.app_appointment_specialists_internal(INT, INT),
    public.app_specialist_busy(INT, DATE, INT, INT), public.app_works_in_department(INT, INT),
    public.app_on_approved_leave(INT, DATE), public.app_in_office_for(INT, DATE), public.app_group_start(TEXT);
NOTIFY pgrst, 'reload schema';
COMMIT;

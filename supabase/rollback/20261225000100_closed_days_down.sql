-- Undo 20261225000100_closed_days.sql. The booking_open_days table is kept, because it is the record of who opened a day.
BEGIN;
DROP TRIGGER IF EXISTS trg_closed_day ON public.session_allocations;
DROP TRIGGER IF EXISTS trg_closed_day ON public.group_sessions;
DROP TRIGGER IF EXISTS trg_closed_day ON public.registrations;
DROP POLICY IF EXISTS holiday_declare ON public.staff_holidays;
DROP POLICY IF EXISTS holiday_change ON public.staff_holidays;
DROP POLICY IF EXISTS holiday_remove ON public.staff_holidays;
DROP FUNCTION IF EXISTS public.app_guard_closed_day_booking();
DROP FUNCTION IF EXISTS public.app_guard_closed_day_slot();
DROP FUNCTION IF EXISTS public.app_open_booking_day(DATE, TEXT);
DROP FUNCTION IF EXISTS public.app_close_booking_day(DATE);
DROP FUNCTION IF EXISTS public.app_refuse_closed_day(DATE);
DROP FUNCTION IF EXISTS public.app_closed_day_reason(DATE);
NOTIFY pgrst, 'reload schema';
COMMIT;

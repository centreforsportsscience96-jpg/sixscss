-- Closed days: no appointment can be booked on a Sunday or a holiday, unless IT Support opens that date.
-- Safe to run more than once, and before or after 20261224000100_specialist_access_control.sql.
-- Nothing is deleted: appointments that already exist on a closed day stay as they are.
BEGIN;

-- 1. Dates IT Support has opened. A row is never removed: closing the day again fills closed_*, so the
--    table is also the record of who opened which date, when and why.
CREATE TABLE IF NOT EXISTS public.booking_open_days (
    id SERIAL PRIMARY KEY,
    open_date DATE NOT NULL,
    reason TEXT NOT NULL,
    opened_by UUID,
    opened_by_name TEXT,
    opened_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    closed_by UUID,
    closed_by_name TEXT,
    closed_at TIMESTAMPTZ
);
CREATE UNIQUE INDEX IF NOT EXISTS booking_open_days_one_open ON public.booking_open_days(open_date) WHERE closed_at IS NULL;

ALTER TABLE public.booking_open_days ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.booking_open_days FROM anon, authenticated;
GRANT SELECT ON public.booking_open_days TO authenticated;
GRANT ALL ON public.booking_open_days TO service_role;
DROP POLICY IF EXISTS staff_read ON public.booking_open_days;
CREATE POLICY staff_read ON public.booking_open_days FOR SELECT TO authenticated
    USING (public.app_is_staff() OR public.app_has_role('Coach'));

-- 2. The rule. Returns why a date is closed ('Sunday' or the holiday's name), or NULL when it can be booked.
--    The same rule is in src/lib/closedDays.ts for the screens.
CREATE OR REPLACE FUNCTION public.app_closed_day_reason(p_date DATE)
RETURNS TEXT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT CASE
        WHEN p_date IS NULL THEN NULL
        WHEN EXISTS (SELECT 1 FROM public.booking_open_days o WHERE o.open_date = p_date AND o.closed_at IS NULL) THEN NULL
        ELSE COALESCE(
            (SELECT COALESCE(NULLIF(TRIM(h.holiday_name), ''), 'Holiday') FROM public.staff_holidays h
              WHERE h.holiday_date = p_date LIMIT 1),
            CASE to_char(p_date, 'MM-DD')
                WHEN '01-26' THEN 'Republic Day'
                WHEN '08-15' THEN 'Independence Day'
                WHEN '10-02' THEN 'Gandhi Jayanti'
                WHEN '12-25' THEN 'Christmas'
            END,
            CASE WHEN EXTRACT(DOW FROM p_date) = 0 THEN 'Sunday' END)
    END
$$;

CREATE OR REPLACE FUNCTION public.app_refuse_closed_day(p_date DATE)
RETURNS VOID LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
DECLARE why TEXT := public.app_closed_day_reason(p_date);
BEGIN
    IF why IS NOT NULL THEN
        RAISE EXCEPTION 'The centre is closed on % (%). IT Support can open this day for bookings.',
            to_char(p_date, 'DD Mon YYYY'), why;
    END IF;
END $$;

-- 3. Appointments and group sessions: refuse a new booking, a move, or a cancelled booking coming back.
--    Changing the specialist or the time of an appointment already on that day is still allowed.
CREATE OR REPLACE FUNCTION public.app_guard_closed_day_booking()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE finished TEXT[] := ARRAY['cancelled', 'canceled', 'completed'];
BEGIN
    IF LOWER(COALESCE(NEW.status, '')) = ANY(finished) THEN RETURN NEW; END IF;
    IF TG_OP = 'INSERT' THEN
        PERFORM public.app_refuse_closed_day(NEW.scheduled_date);
    ELSIF NEW.scheduled_date IS DISTINCT FROM OLD.scheduled_date OR LOWER(COALESCE(OLD.status, '')) = ANY(finished) THEN
        PERFORM public.app_refuse_closed_day(NEW.scheduled_date);
    END IF;
    RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_closed_day ON public.session_allocations;
CREATE TRIGGER trg_closed_day BEFORE INSERT OR UPDATE ON public.session_allocations
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_closed_day_booking();
DROP TRIGGER IF EXISTS trg_closed_day ON public.group_sessions;
CREATE TRIGGER trg_closed_day BEFORE INSERT OR UPDATE ON public.group_sessions
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_closed_day_booking();

-- The patient's row also holds a slot. It may only point at a closed day when that appointment already exists
-- (for example after another one is cancelled and this becomes the patient's next appointment).
CREATE OR REPLACE FUNCTION public.app_guard_closed_day_slot()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE d DATE;
BEGIN
    FOREACH d IN ARRAY ARRAY[
        CASE WHEN TG_OP = 'INSERT' OR NEW.appointment_date IS DISTINCT FROM OLD.appointment_date
             THEN NEW.appointment_date END,
        CASE WHEN TG_OP = 'INSERT' OR NEW.counselling_scheduled_date IS DISTINCT FROM OLD.counselling_scheduled_date
             THEN NEW.counselling_scheduled_date END] LOOP
        CONTINUE WHEN d IS NULL OR EXISTS (
            SELECT 1 FROM public.session_allocations s
            WHERE s.registration_id = NEW.id AND s.scheduled_date = d
              AND LOWER(COALESCE(s.status, '')) NOT IN ('cancelled', 'canceled'));
        PERFORM public.app_refuse_closed_day(d);
    END LOOP;
    RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS trg_closed_day ON public.registrations;
CREATE TRIGGER trg_closed_day BEFORE INSERT OR UPDATE ON public.registrations
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_closed_day_slot();

-- 4. Opening and closing a date: IT Support only.
CREATE OR REPLACE FUNCTION public.app_open_booking_day(p_date DATE, p_reason TEXT)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF NOT public.app_has_role('IT Support') THEN
        RAISE EXCEPTION 'Only IT Support can open a closed day.' USING ERRCODE = '42501';
    END IF;
    IF p_date IS NULL OR p_date < (NOW() AT TIME ZONE 'Asia/Kolkata')::date THEN
        RAISE EXCEPTION 'Choose today or a future date.';
    END IF;
    IF LENGTH(TRIM(COALESCE(p_reason, ''))) < 3 THEN
        RAISE EXCEPTION 'Write a reason for opening this day.';
    END IF;
    IF public.app_closed_day_reason(p_date) IS NULL THEN
        RAISE EXCEPTION 'This day is already open for bookings.';
    END IF;
    INSERT INTO public.booking_open_days (open_date, reason, opened_by, opened_by_name)
    VALUES (p_date, TRIM(p_reason), auth.uid(), (SELECT full_name FROM public.profiles WHERE id = auth.uid()));
END $$;

CREATE OR REPLACE FUNCTION public.app_close_booking_day(p_date DATE)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF NOT public.app_has_role('IT Support') THEN
        RAISE EXCEPTION 'Only IT Support can close an opened day.' USING ERRCODE = '42501';
    END IF;
    UPDATE public.booking_open_days
       SET closed_at = NOW(), closed_by = auth.uid(),
           closed_by_name = (SELECT full_name FROM public.profiles WHERE id = auth.uid())
     WHERE open_date = p_date AND closed_at IS NULL;
    IF NOT FOUND THEN RAISE EXCEPTION 'This day is not open.'; END IF;
END $$;

-- 5. Holidays: Admin and IT declare them; only IT changes or removes one, otherwise removing a holiday
--    would be a way around rule 4. These narrow the existing managers_write policy.
DROP POLICY IF EXISTS holiday_declare ON public.staff_holidays;
CREATE POLICY holiday_declare ON public.staff_holidays AS RESTRICTIVE FOR INSERT TO authenticated
    WITH CHECK (public.app_has_role('IT Support', 'Admin', 'Super Admin'));
DROP POLICY IF EXISTS holiday_change ON public.staff_holidays;
CREATE POLICY holiday_change ON public.staff_holidays AS RESTRICTIVE FOR UPDATE TO authenticated
    USING (public.app_has_role('IT Support')) WITH CHECK (public.app_has_role('IT Support'));
DROP POLICY IF EXISTS holiday_remove ON public.staff_holidays;
CREATE POLICY holiday_remove ON public.staff_holidays AS RESTRICTIVE FOR DELETE TO authenticated
    USING (public.app_has_role('IT Support'));

-- 6. Who may call what
REVOKE ALL ON FUNCTION public.app_closed_day_reason(DATE), public.app_open_booking_day(DATE, TEXT),
    public.app_close_booking_day(DATE), public.app_refuse_closed_day(DATE),
    public.app_guard_closed_day_booking(), public.app_guard_closed_day_slot() FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.app_closed_day_reason(DATE) TO authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.app_open_booking_day(DATE, TEXT), public.app_close_booking_day(DATE) TO authenticated;

NOTIFY pgrst, 'reload schema';
COMMIT;

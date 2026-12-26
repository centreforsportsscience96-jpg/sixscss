-- Leave requests: who may do what. Safe to run more than once. Changes no existing request.
--   * You apply only for yourself, and a new request always starts as pending.
--   * Your own request can only be withdrawn: while it is pending, until 9:30 AM (India) on its first day.
--   * Super Admin, Director and Centre Head approve or reject, never their own request, also after its date.
--   * Nobody deletes a request or changes its dates after it was sent.
-- The same withdraw rule for the screens: canWithdrawLeave in src/lib/leaveAccrual.ts
-- To undo: DROP TRIGGER trg_leave_rules ON public.leave_requests; DROP FUNCTION public.app_guard_leave();
BEGIN;

-- An earlier draft of this file
DROP TRIGGER IF EXISTS trg_leave_withdraw ON public.leave_requests;
DROP FUNCTION IF EXISTS public.app_guard_leave_withdraw();

CREATE OR REPLACE FUNCTION public.app_guard_leave()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    me TEXT := auth.uid()::text;
    was TEXT;
    wanted TEXT;
    now_in TIMESTAMP := NOW() AT TIME ZONE 'Asia/Kolkata';
    decision_fields TEXT[] := ARRAY['status', 'updated_at', 'reviewed_by', 'reviewed_by_name'];
BEGIN
    -- The server and the SQL editor have no signed-in person
    IF me IS NULL THEN RETURN COALESCE(NEW, OLD); END IF;

    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Leave requests cannot be deleted. Withdraw a pending request instead.' USING ERRCODE = '42501';
    END IF;
    wanted := LOWER(TRIM(COALESCE(NEW.status, 'pending')));

    IF TG_OP = 'INSERT' THEN
        IF NEW.user_id IS DISTINCT FROM me THEN
            RAISE EXCEPTION 'You can apply for leave only for yourself.' USING ERRCODE = '42501';
        END IF;
        IF NEW.end_date < NEW.start_date THEN
            RAISE EXCEPTION 'The end date is before the start date.';
        END IF;
        NEW.status := 'pending';
        NEW.reviewed_by := NULL;
        NEW.reviewed_by_name := NULL;
        -- The staff number decides whose bookings are blocked, so it is never taken from the screen
        NEW.staff_id := COALESCE(
            (SELECT MIN(s.id) FROM public.staff s WHERE s.user_id = auth.uid()),
            (SELECT MIN(s.id) FROM public.staff s JOIN public.profiles p ON p.id = auth.uid()
              WHERE s.user_id IS NULL AND NULLIF(TRIM(s.email), '') IS NOT NULL AND LOWER(TRIM(s.email)) = LOWER(TRIM(p.email))));
        RETURN NEW;
    END IF;

    was := LOWER(TRIM(COALESCE(OLD.status, 'pending')));
    IF (to_jsonb(NEW) - decision_fields) IS DISTINCT FROM (to_jsonb(OLD) - decision_fields) THEN
        RAISE EXCEPTION 'A leave request cannot be changed after it was sent.' USING ERRCODE = '42501';
    END IF;
    IF was <> 'pending' THEN
        RAISE EXCEPTION 'This request is already %.', was;
    END IF;

    IF wanted = 'withdrawn' THEN
        IF OLD.user_id IS DISTINCT FROM me THEN
            RAISE EXCEPTION 'You can withdraw only your own leave request.' USING ERRCODE = '42501';
        END IF;
        IF now_in >= OLD.start_date + TIME '09:30' THEN
            RAISE EXCEPTION 'A request can be withdrawn only until 9:30 AM on its first leave day.';
        END IF;
        NEW.reviewed_by := OLD.reviewed_by;
        NEW.reviewed_by_name := OLD.reviewed_by_name;
    ELSIF wanted IN ('approved', 'rejected') THEN
        IF OLD.user_id IS NOT DISTINCT FROM me THEN
            RAISE EXCEPTION 'You cannot approve or reject your own leave request.' USING ERRCODE = '42501';
        END IF;
        IF NOT public.app_has_role('Super Admin', 'Director', 'Centre Head') THEN
            RAISE EXCEPTION 'Only the Centre Head, Director or Super Admin can approve or reject leave.' USING ERRCODE = '42501';
        END IF;
        NEW.reviewed_by := NULL; -- a number column; people are identified by their login
        NEW.reviewed_by_name := (SELECT LEFT(COALESCE(full_name, email), 150) FROM public.profiles WHERE id = auth.uid());
    ELSE
        RAISE EXCEPTION 'Unknown leave status.';
    END IF;
    NEW.status := INITCAP(wanted);
    NEW.updated_at := NOW();
    RETURN NEW;
END $$;
REVOKE ALL ON FUNCTION public.app_guard_leave() FROM PUBLIC, anon, authenticated;

DROP TRIGGER IF EXISTS trg_leave_rules ON public.leave_requests;
CREATE TRIGGER trg_leave_rules BEFORE INSERT OR UPDATE OR DELETE ON public.leave_requests
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_leave();

COMMIT;

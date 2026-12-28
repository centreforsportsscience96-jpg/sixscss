-- Only IT Support withdraws a leave request, for other people, with a reason. Safe to run more than once.
-- Changes no existing request. Needs 20261226000200 (change history). Replaces the withdraw rule of 20261226000100.
--   * Pending: at any time. Approved: until 9:30 AM (India) on its first day, so past attendance stays as it was.
--   * Never your own request; another IT Support person does it.
--   * The request is kept as Withdrawn with who and why, and the person is told.
-- The same rule for the screens: canWithdrawLeave in src/lib/leaveAccrual.ts
-- To undo: DROP FUNCTION public.app_withdraw_leave(INT, TEXT); then run 20261226000100_leave_rules.sql again.
BEGIN;

ALTER TABLE public.leave_requests
    ADD COLUMN IF NOT EXISTS withdrawn_by_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS withdrawal_reason TEXT;

CREATE OR REPLACE FUNCTION public.app_guard_leave()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    me TEXT := auth.uid()::text;
    was TEXT;
    wanted TEXT;
    decision_fields TEXT[] := ARRAY['status', 'updated_at', 'reviewed_by', 'reviewed_by_name'];
BEGIN
    -- The server and the SQL editor have no signed-in person
    IF me IS NULL THEN RETURN COALESCE(NEW, OLD); END IF;

    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Leave requests cannot be deleted. IT Support can withdraw them.' USING ERRCODE = '42501';
    END IF;
    -- app_withdraw_leave checks for itself
    IF TG_OP = 'UPDATE' AND COALESCE(current_setting('app.leave_withdraw', TRUE), '') = 'on' THEN RETURN NEW; END IF;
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
        NEW.withdrawn_by_name := NULL;
        NEW.withdrawal_reason := NULL;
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
    IF wanted = 'withdrawn' THEN
        RAISE EXCEPTION 'Only IT Support can withdraw a leave request, on the Leave Requests page.' USING ERRCODE = '42501';
    END IF;
    IF was <> 'pending' THEN
        RAISE EXCEPTION 'This request is already %.', was;
    END IF;

    IF wanted IN ('approved', 'rejected') THEN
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

CREATE OR REPLACE FUNCTION public.app_withdraw_leave(p_leave_id INT, p_reason TEXT)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    l public.leave_requests%ROWTYPE;
    why TEXT := TRIM(COALESCE(p_reason, ''));
    was TEXT;
    dates TEXT;
BEGIN
    IF NOT public.app_has_role('IT Support') THEN
        RAISE EXCEPTION 'Only IT Support can withdraw a leave request.' USING ERRCODE = '42501';
    END IF;
    IF LENGTH(why) < 3 THEN RAISE EXCEPTION 'Write a reason for the withdrawal.'; END IF;
    SELECT * INTO l FROM public.leave_requests WHERE id = p_leave_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'This leave request was not found.'; END IF;
    IF l.user_id = auth.uid()::text THEN
        RAISE EXCEPTION 'You cannot withdraw your own request. Ask another IT Support person.' USING ERRCODE = '42501';
    END IF;
    was := LOWER(TRIM(COALESCE(l.status, 'pending')));
    IF was NOT IN ('pending', 'approved') THEN RAISE EXCEPTION 'This request is already %.', was; END IF;
    IF was = 'approved' AND NOW() AT TIME ZONE 'Asia/Kolkata' >= l.start_date + TIME '09:30' THEN
        RAISE EXCEPTION 'Approved leave can be withdrawn only until 9:30 AM on its first day.';
    END IF;

    PERFORM set_config('app.leave_withdraw', 'on', TRUE);
    UPDATE public.leave_requests
       SET status = 'Withdrawn', withdrawal_reason = why, updated_at = NOW(),
           withdrawn_by_name = (SELECT LEFT(COALESCE(full_name, email), 150) FROM public.profiles WHERE id = auth.uid())
     WHERE id = l.id;
    PERFORM set_config('app.leave_withdraw', '', TRUE);

    dates := TO_CHAR(l.start_date, 'DD Mon YYYY') || CASE WHEN l.end_date > l.start_date THEN ' to ' || TO_CHAR(l.end_date, 'DD Mon YYYY') ELSE '' END;
    PERFORM public.app_note_appointment_change('leave_withdrawn', 'leave_requests', l.id,
        jsonb_build_object('status', l.status, 'person', l.staff_name, 'from', l.start_date, 'to', l.end_date),
        jsonb_build_object('status', 'Withdrawn'), why);
    INSERT INTO public.system_notifications (recipient_user_id, title, message, notification_type, metadata)
    SELECT p.id, 'Leave withdrawn', 'Your leave on ' || dates || ' was withdrawn by IT Support. Reason: ' || why, 'leave_withdrawn',
           jsonb_build_object('leave_request_id', l.id)
      FROM public.profiles p WHERE p.id::text = l.user_id;
END $$;
REVOKE ALL ON FUNCTION public.app_withdraw_leave(INT, TEXT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.app_withdraw_leave(INT, TEXT) TO authenticated;

NOTIFY pgrst, 'reload schema';
COMMIT;

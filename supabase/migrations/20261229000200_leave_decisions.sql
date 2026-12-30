-- Leave decisions: rejecting needs a reason, and the person is told when leave is approved or rejected.
-- Safe to run more than once. Changes no existing request. Needs 20261228000100_leave_withdraw_by_it.sql.
-- To undo: DROP TRIGGER trg_leave_decided ON public.leave_requests; DROP FUNCTION public.app_leave_decided();
--          then run 20261228000100_leave_withdraw_by_it.sql again.
BEGIN;

ALTER TABLE public.leave_requests ADD COLUMN IF NOT EXISTS rejection_reason TEXT;

-- The rule of 20261228000100, with the rejection reason added
CREATE OR REPLACE FUNCTION public.app_guard_leave()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    me TEXT := auth.uid()::text;
    was TEXT;
    wanted TEXT;
    decision_fields TEXT[] := ARRAY['status', 'updated_at', 'reviewed_by', 'reviewed_by_name', 'rejection_reason'];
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
        NEW.rejection_reason := NULL;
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
        NEW.rejection_reason := CASE WHEN wanted = 'rejected' THEN NULLIF(TRIM(COALESCE(NEW.rejection_reason, '')), '') END;
        IF wanted = 'rejected' AND LENGTH(COALESCE(NEW.rejection_reason, '')) < 3 THEN
            RAISE EXCEPTION 'Write why the leave is rejected.';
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

CREATE OR REPLACE FUNCTION public.app_leave_decided()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    decision TEXT := LOWER(NEW.status);
    dates TEXT := TO_CHAR(NEW.start_date, 'DD Mon YYYY') || CASE WHEN NEW.end_date > NEW.start_date THEN ' to ' || TO_CHAR(NEW.end_date, 'DD Mon YYYY') ELSE '' END;
BEGIN
    PERFORM public.app_note_appointment_change('leave_' || decision, 'leave_requests', NEW.id,
        jsonb_build_object('status', OLD.status, 'person', NEW.staff_name, 'from', NEW.start_date, 'to', NEW.end_date),
        jsonb_build_object('status', NEW.status), NEW.rejection_reason);
    INSERT INTO public.system_notifications (recipient_user_id, title, message, notification_type, metadata)
    SELECT p.id, 'Leave ' || decision, 'Your leave on ' || dates || ' was ' || decision || COALESCE(' by ' || NEW.reviewed_by_name, '') || '.'
               || COALESCE(' Reason: ' || NEW.rejection_reason, ''), 'leave_' || decision, jsonb_build_object('leave_request_id', NEW.id)
      FROM public.profiles p WHERE p.id::text = NEW.user_id;
    RETURN NULL;
END $$;
REVOKE ALL ON FUNCTION public.app_leave_decided() FROM PUBLIC, anon, authenticated;

DROP TRIGGER IF EXISTS trg_leave_decided ON public.leave_requests;
CREATE TRIGGER trg_leave_decided AFTER UPDATE ON public.leave_requests FOR EACH ROW
    WHEN (LOWER(NEW.status) IN ('approved', 'rejected') AND LOWER(COALESCE(OLD.status, 'pending')) = 'pending')
    EXECUTE FUNCTION public.app_leave_decided();

NOTIFY pgrst, 'reload schema';
COMMIT;

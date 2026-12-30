-- Change the specialist of an appointment, or cancel it, with a reason. Safe to run more than once.
-- Changes no existing appointment. Needs 20261219000100 (roles); works before or after the specialist lock.
--   IT Support only. They may choose a specialist who is not In Office today (recorded as an override),
--   and correct the department. Specialists keep their own rules (the specialist lock); patients keep the portal's.
--   Never: double booking, approved leave, a department the specialist does not work in,
--   a completed or cancelled appointment, or one with a report.
-- To undo: supabase/rollback/20261226000200_appointment_override_down.sql
BEGIN;

ALTER TABLE public.session_allocations ADD COLUMN IF NOT EXISTS cancellation_reason TEXT;

-- Same lengths and gaps as deptSessionDefaultDurationMinutes() and getBookingBufferMinutesForDepartment()
CREATE OR REPLACE FUNCTION public.app_session_minutes(p_department TEXT, OUT length INT, OUT gap INT)
LANGUAGE sql IMMUTABLE SET search_path = public AS $$
    SELECT CASE WHEN (n LIKE '%strength%' AND n LIKE '%conditioning%') OR n LIKE '%s&c%' OR n LIKE '%s & c%'
                     OR n LIKE '%snc%' OR n = 's and c' OR n LIKE '%biomech%' THEN 60
                WHEN n LIKE '%psych%' OR n LIKE '%nutri%' THEN 45 ELSE 30 END,
           CASE WHEN n LIKE '%physio%' THEN 5 ELSE 10 END
    FROM (SELECT LOWER(TRIM(COALESCE(p_department, ''))) AS n) d
$$;

-- Every specialist of the department, with what stops them (blocked) or needs an override (warning).
CREATE OR REPLACE FUNCTION public.app_appointment_specialists_internal(p_appointment_id INT, p_department_id INT)
RETURNS TABLE (staff_id INT, full_name TEXT, designation TEXT, blocked TEXT, warning TEXT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    WITH appt AS (
        SELECT sa.id, sa.staff_id, sa.department_id, sa.scheduled_date AS d, m.gap,
               EXTRACT(EPOCH FROM sa.scheduled_time)::INT / 60 AS from_min,
               EXTRACT(EPOCH FROM sa.scheduled_time)::INT / 60 + m.length AS to_min
        FROM public.session_allocations sa
        CROSS JOIN LATERAL (SELECT name FROM public.departments WHERE id = p_department_id) dep
        CROSS JOIN LATERAL public.app_session_minutes(dep.name) m
        WHERE sa.id = p_appointment_id
    ), team AS (
        SELECT s.* FROM public.staff s
        WHERE COALESCE(s.is_active, TRUE)
          AND (EXISTS (SELECT 1 FROM public.specialist_departments sd
                       WHERE sd.staff_id = s.id AND sd.department_id = p_department_id AND COALESCE(sd.is_active, TRUE))
               OR (s.primary_department_id = p_department_id
                   AND NOT EXISTS (SELECT 1 FROM public.specialist_departments sd WHERE sd.staff_id = s.id)))
    ), busy AS (
        SELECT o.staff_id, o.scheduled_date AS d, o.scheduled_time AS t, od.name AS department, m.gap,
               EXTRACT(EPOCH FROM o.scheduled_time)::INT / 60 AS from_min,
               GREATEST(EXTRACT(EPOCH FROM o.scheduled_time)::INT / 60 + m.length,
                        COALESCE(EXTRACT(EPOCH FROM o.end_time)::INT / 60, 0)) AS to_min
        FROM public.session_allocations o
        JOIN appt ON o.scheduled_date = appt.d AND o.id <> appt.id
        LEFT JOIN public.departments od ON od.id = o.department_id
        CROSS JOIN LATERAL public.app_session_minutes(od.name) m
        WHERE LOWER(COALESCE(o.status, '')) NOT IN ('cancelled', 'canceled')
        UNION ALL
        SELECT g.lead_staff_id, g.scheduled_date, g.t, 'a group session', m.gap,
               EXTRACT(EPOCH FROM g.t)::INT / 60, EXTRACT(EPOCH FROM g.t)::INT / 60 + m.length
        FROM (SELECT x.lead_staff_id, x.scheduled_date, x.status, x.department_name,
                     CASE WHEN x.scheduled_time ~* '^\s*(0?\d|1\d|2[0-3]):[0-5]\d\s*($|:|-)' THEN SUBSTRING(x.scheduled_time FROM '\d{1,2}:\d{2}')::TIME
                          WHEN x.scheduled_time ~* '^\s*(0?[1-9]|1[0-2]):[0-5]\d\s*[AP]M'
                          THEN SUBSTRING(UPPER(x.scheduled_time) FROM '\d{1,2}:\d{2}\s*[AP]M')::TIME END AS t
              FROM public.group_sessions x) g
        JOIN appt ON g.scheduled_date = appt.d
        CROSS JOIN LATERAL public.app_session_minutes(g.department_name) m
        WHERE g.t IS NOT NULL AND LOWER(COALESCE(g.status, '')) NOT IN ('cancelled', 'canceled')
    )
    SELECT s.id, s.full_name::TEXT, s.designation::TEXT,
        CASE
            WHEN s.id = appt.staff_id AND p_department_id = appt.department_id THEN 'Already has this appointment'
            WHEN EXISTS (SELECT 1 FROM public.leave_requests l
                         WHERE LOWER(TRIM(COALESCE(l.status, ''))) = 'approved' AND appt.d BETWEEN l.start_date AND l.end_date
                           AND (l.user_id = s.user_id::TEXT OR (l.user_id IS NULL AND l.staff_id = s.id)))
                THEN 'On approved leave'
            ELSE (SELECT 'Busy at ' || TO_CHAR(b.t, 'HH12:MI AM') || COALESCE(' (' || b.department || ')', '') FROM busy b
                  WHERE b.staff_id = s.id AND appt.from_min < b.to_min + b.gap AND appt.to_min + appt.gap > b.from_min
                  ORDER BY b.t LIMIT 1)
        END,
        CASE WHEN appt.d = (NOW() AT TIME ZONE 'Asia/Kolkata')::DATE
              AND NOT EXISTS (SELECT 1 FROM public.staff_attendance a
                              WHERE a.date = appt.d AND a.clock_in IS NOT NULL AND a.clock_out IS NULL
                                AND LOWER(COALESCE(NULLIF(a.start_type, ''), a.status, '')) NOT LIKE '%out%'
                                AND (a.user_id = s.user_id::TEXT OR (a.user_id IS NULL AND a.staff_id = s.id)))
             THEN 'Not In Office now' END
    FROM team s CROSS JOIN appt
    ORDER BY s.full_name
$$;

CREATE OR REPLACE FUNCTION public.app_can_change_appointments()
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT public.app_has_role('IT Support')
$$;

-- For the popup
CREATE OR REPLACE FUNCTION public.app_appointment_specialists(p_appointment_id INT, p_department_id INT DEFAULT NULL)
RETURNS TABLE (staff_id INT, full_name TEXT, designation TEXT, blocked TEXT, warning TEXT)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF NOT public.app_can_change_appointments() THEN
        RAISE EXCEPTION 'Only IT Support can change the specialist of an appointment.' USING ERRCODE = '42501';
    END IF;
    RETURN QUERY SELECT * FROM public.app_appointment_specialists_internal(p_appointment_id,
        COALESCE(p_department_id, (SELECT sa.department_id FROM public.session_allocations sa WHERE sa.id = p_appointment_id)));
END $$;

-- Refuses finished appointments and those that already have a report
CREATE OR REPLACE FUNCTION public.app_require_open_appointment(p_id INT, p_status TEXT, p_word TEXT)
RETURNS VOID LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
DECLARE t RECORD; found_it BOOLEAN;
BEGIN
    IF LOWER(COALESCE(p_status, '')) IN ('cancelled', 'canceled', 'completed') THEN
        RAISE EXCEPTION 'This appointment is already %, so it cannot be %.', LOWER(p_status), p_word;
    END IF;
    FOR t IN SELECT c.table_name, c.column_name FROM information_schema.columns c
             WHERE c.table_schema = 'public' AND c.column_name IN ('appointment_id', 'session_allocation_id')
               AND c.table_name IN ('physio_session_reports', 'snc_session_reports', 'biomech_cases',
                   'psychology_session_reports', 'nutrition_session_reports', 'assessment_reports') LOOP
        EXECUTE format('SELECT EXISTS (SELECT 1 FROM public.%I WHERE %I = $1)', t.table_name, t.column_name) INTO found_it USING p_id;
        IF found_it THEN
            RAISE EXCEPTION 'A report is already written for this appointment, so it cannot be %.', p_word;
        END IF;
    END LOOP;
END $$;

CREATE OR REPLACE FUNCTION public.app_note_appointment_change(
    p_action TEXT, p_type TEXT, p_id INT, p_old JSONB, p_new JSONB, p_reason TEXT)
RETURNS VOID LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
    INSERT INTO public.audit_logs (actor_id, actor_name, actor_role, action_type, affected_record_type,
                                   affected_record_id, previous_value, new_value, reason)
    SELECT p.id, LEFT(COALESCE(p.full_name, p.email, 'System'), 150), LEFT(COALESCE(p.role::TEXT, 'System'), 60),
           p_action, p_type, p_id::TEXT, p_old, p_new, p_reason
    FROM (SELECT 1) one LEFT JOIN public.profiles p ON p.id = auth.uid()
$$;

CREATE OR REPLACE FUNCTION public.app_tell_specialist(p_staff_id INT, p_title TEXT, p_message TEXT, p_type TEXT, p_appointment_id INT)
RETURNS VOID LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
    INSERT INTO public.system_notifications (recipient_user_id, recipient_staff_id, title, message, notification_type, metadata)
    SELECT s.user_id, s.id, p_title, p_message, p_type, jsonb_build_object('appointment_id', p_appointment_id)
    FROM public.staff s WHERE s.id = p_staff_id
$$;

-- p_expected_staff_id: the specialist shown on screen, so a change made meanwhile is not overwritten
CREATE OR REPLACE FUNCTION public.app_change_appointment_specialist(
    p_appointment_id INT, p_staff_id INT, p_reason TEXT, p_expected_staff_id INT DEFAULT NULL,
    p_department_id INT DEFAULT NULL, p_override BOOLEAN DEFAULT FALSE)
RETURNS TEXT LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    a public.session_allocations%ROWTYPE;
    pick RECORD;
    dept INT;
    old_name TEXT;
    patient TEXT;
    slot TEXT;
    why TEXT := TRIM(COALESCE(p_reason, ''));
    overridden BOOLEAN;
BEGIN
    IF NOT public.app_can_change_appointments() THEN
        RAISE EXCEPTION 'Only IT Support can change the specialist of an appointment.' USING ERRCODE = '42501';
    END IF;
    IF LENGTH(why) < 3 THEN RAISE EXCEPTION 'Write a reason for the change.'; END IF;

    SELECT * INTO a FROM public.session_allocations WHERE id = p_appointment_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'This appointment was not found.'; END IF;
    IF a.staff_id IS DISTINCT FROM p_expected_staff_id THEN
        RAISE EXCEPTION 'This appointment was changed by someone else. Refresh and try again.';
    END IF;
    PERFORM public.app_require_open_appointment(a.id, a.status, 'changed');
    IF LOWER(COALESCE(a.status, '')) = 'in_progress' THEN
        RAISE EXCEPTION 'This session has already started, so its specialist cannot be changed.';
    END IF;
    IF a.scheduled_date < (NOW() AT TIME ZONE 'Asia/Kolkata')::DATE THEN
        RAISE EXCEPTION 'The date of this appointment has passed, so its specialist cannot be changed.';
    END IF;
    dept := COALESCE(p_department_id, a.department_id);
    IF dept IS NULL THEN RAISE EXCEPTION 'Choose the department of this appointment.'; END IF;

    -- Two people choosing the same specialist at the same moment: the second waits and then sees the clash
    PERFORM pg_advisory_xact_lock(p_staff_id, a.scheduled_date - DATE '2000-01-01');
    SELECT * INTO pick FROM public.app_appointment_specialists_internal(a.id, dept) c WHERE c.staff_id = p_staff_id;
    IF NOT FOUND THEN RAISE EXCEPTION 'This specialist does not work in that department.'; END IF;
    IF pick.blocked IS NOT NULL THEN RAISE EXCEPTION '% cannot be chosen: %.', pick.full_name, pick.blocked; END IF;
    overridden := pick.warning IS NOT NULL;
    IF overridden AND NOT COALESCE(p_override, FALSE) THEN
        RAISE EXCEPTION '% is not In Office now. Confirm the override to continue.', pick.full_name;
    END IF;

    SELECT full_name INTO old_name FROM public.staff WHERE id = a.staff_id;
    SELECT full_name INTO patient FROM public.registrations WHERE id = a.registration_id;
    slot := TO_CHAR(a.scheduled_date, 'DD Mon YYYY') || ' at ' || TO_CHAR(a.scheduled_time, 'HH12:MI AM');

    PERFORM set_config('app.appointment_change', 'on', TRUE);
    UPDATE public.session_allocations
       SET staff_id = p_staff_id, department_id = dept, status = 'scheduled',
           reassigned_from_staff_id = CASE WHEN a.staff_id IS DISTINCT FROM p_staff_id THEN a.staff_id ELSE reassigned_from_staff_id END,
           reassignment_reason = why, updated_at = NOW()
     WHERE id = a.id;
    PERFORM set_config('app.appointment_change', '', TRUE);

    -- The patient's own page reads the current slot from the registration and from the request
    UPDATE public.registrations
       SET allotted_staff_id = p_staff_id, specialist_name = pick.full_name, allotted_department_id = dept
     WHERE id = a.registration_id AND appointment_date = a.scheduled_date AND appointment_time = a.scheduled_time;
    UPDATE public.appointment_requests
       SET assigned_staff_id = p_staff_id, department_id = dept, updated_at = NOW(),
           record_payload = CASE WHEN jsonb_typeof(record_payload) = 'object' THEN record_payload
               || jsonb_build_object('assigned_staff_id', p_staff_id, 'department_id', dept, 'specialist_name', pick.full_name) ELSE record_payload END
     WHERE registration_id = a.registration_id AND requested_date = a.scheduled_date AND slot_start_time = a.scheduled_time
       AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected');

    IF a.staff_id IS NOT NULL AND a.staff_id <> p_staff_id AND a.registration_id IS NOT NULL THEN
        INSERT INTO public.appointment_reassignments (appointment_id, programme_id, athlete_id, department_id,
            previous_specialist_id, replacement_specialist_id, reason, reassigned_by_user_id, reassigned_by_name)
        VALUES (a.id, a.programme_id, a.registration_id, dept, a.staff_id, p_staff_id, why, auth.uid(),
            (SELECT LEFT(COALESCE(full_name, email), 150) FROM public.profiles WHERE id = auth.uid()));
        -- The previous specialist keeps read access only while they still have an appointment with this patient
        UPDATE public.report_access_grants g SET is_active = FALSE
         WHERE g.granted_to_specialist_id = a.staff_id AND g.athlete_id = a.registration_id AND g.department_id = a.department_id
           AND NOT EXISTS (SELECT 1 FROM public.session_allocations o
                           WHERE o.staff_id = a.staff_id AND o.registration_id = a.registration_id AND o.department_id = a.department_id
                             AND LOWER(COALESCE(o.status, '')) NOT IN ('cancelled', 'canceled'));
    END IF;
    -- The new specialist reads the earlier reports of this department, read-only
    IF a.registration_id IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM public.report_access_grants g WHERE g.granted_to_specialist_id = p_staff_id
           AND g.athlete_id = a.registration_id AND g.department_id = dept AND COALESCE(g.is_active, TRUE)) THEN
        INSERT INTO public.report_access_grants (athlete_id, programme_id, department_id, granted_to_specialist_id, granted_by_user_id, reason)
        VALUES (a.registration_id, a.programme_id, dept, p_staff_id, auth.uid(), 'replacement_specialist');
    END IF;

    PERFORM public.app_note_appointment_change(
        CASE WHEN overridden THEN 'appointment_specialist_override' ELSE 'appointment_specialist_changed' END, 'session_allocations', a.id,
        jsonb_build_object('specialist_id', a.staff_id, 'specialist', old_name, 'department_id', a.department_id),
        jsonb_build_object('specialist_id', p_staff_id, 'specialist', pick.full_name, 'department_id', dept, 'override', pick.warning), why);
    PERFORM public.app_tell_specialist(p_staff_id, 'New appointment assigned',
        COALESCE(patient, 'A patient') || ' on ' || slot || ' is now with you.', 'appointment_reassigned', a.id);
    IF a.staff_id IS DISTINCT FROM p_staff_id THEN
        PERFORM public.app_tell_specialist(a.staff_id, 'Appointment moved',
            COALESCE(patient, 'A patient') || ' on ' || slot || ' was moved to another specialist.', 'appointment_reassigned', a.id);
    END IF;
    RETURN pick.full_name;
END $$;

-- Point the patient's record to the next appointment, or empty it
CREATE OR REPLACE FUNCTION public.app_free_patient_slot(p_registration_id INT, p_date DATE, p_time TIME)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE nxt RECORD;
BEGIN
    SELECT sa.staff_id, s.full_name, sa.department_id, sa.scheduled_date, sa.scheduled_time INTO nxt
      FROM public.session_allocations sa LEFT JOIN public.staff s ON s.id = sa.staff_id
     WHERE sa.registration_id = p_registration_id AND sa.scheduled_date >= (NOW() AT TIME ZONE 'Asia/Kolkata')::DATE
       AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled', 'completed')
     ORDER BY sa.scheduled_date, sa.scheduled_time LIMIT 1;
    UPDATE public.registrations
       SET allotted_staff_id = nxt.staff_id, specialist_name = nxt.full_name,
           allotted_department_id = COALESCE(nxt.department_id, allotted_department_id),
           appointment_date = nxt.scheduled_date, appointment_time = nxt.scheduled_time,
           appointment_status = CASE WHEN nxt.scheduled_date IS NULL THEN 'Cancelled' ELSE 'Allotted' END
     WHERE id = p_registration_id AND appointment_date = p_date AND appointment_time IS NOT DISTINCT FROM p_time;
END $$;

CREATE OR REPLACE FUNCTION public.app_cancel_appointment(p_appointment_id INT, p_reason TEXT)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    a public.session_allocations%ROWTYPE;
    why TEXT := TRIM(COALESCE(p_reason, ''));
    patient TEXT;
BEGIN
    IF NOT public.app_can_change_appointments() THEN
        RAISE EXCEPTION 'Only IT Support can cancel an appointment.' USING ERRCODE = '42501';
    END IF;
    SELECT * INTO a FROM public.session_allocations WHERE id = p_appointment_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'This appointment was not found.'; END IF;
    IF LENGTH(why) < 3 THEN RAISE EXCEPTION 'Write a reason for the cancellation.'; END IF;
    PERFORM public.app_require_open_appointment(a.id, a.status, 'cancelled');

    PERFORM set_config('app.appointment_change', 'on', TRUE);
    UPDATE public.session_allocations SET status = 'cancelled', cancellation_reason = why, updated_at = NOW() WHERE id = a.id;
    PERFORM set_config('app.appointment_change', '', TRUE);
    UPDATE public.appointment_requests
       SET status = 'cancelled', updated_at = NOW(),
           record_payload = CASE WHEN jsonb_typeof(record_payload) = 'object' THEN record_payload || '{"status":"cancelled"}' ELSE record_payload END
     WHERE registration_id = a.registration_id AND requested_date = a.scheduled_date AND slot_start_time = a.scheduled_time
       AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected');
    PERFORM public.app_free_patient_slot(a.registration_id, a.scheduled_date, a.scheduled_time);

    SELECT full_name INTO patient FROM public.registrations WHERE id = a.registration_id;
    PERFORM public.app_note_appointment_change('appointment_cancelled', 'session_allocations', a.id,
        jsonb_build_object('status', a.status, 'specialist_id', a.staff_id, 'date', a.scheduled_date, 'time', a.scheduled_time),
        jsonb_build_object('status', 'cancelled'), why);
    PERFORM public.app_tell_specialist(a.staff_id, 'Appointment cancelled',
        COALESCE(patient, 'A patient') || ' on ' || TO_CHAR(a.scheduled_date, 'DD Mon YYYY') || ' at '
            || TO_CHAR(a.scheduled_time, 'HH12:MI AM') || ' was cancelled.', 'appointment_cancelled', a.id);
END $$;

-- Older bookings exist only on the patient's record, without an appointment. This empties that slot.
CREATE OR REPLACE FUNCTION public.app_clear_patient_booking(p_registration_id INT, p_date DATE, p_reason TEXT)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE r RECORD;
BEGIN
    IF NOT public.app_can_change_appointments() THEN
        RAISE EXCEPTION 'Only IT Support can cancel an appointment.' USING ERRCODE = '42501';
    END IF;
    IF LENGTH(TRIM(COALESCE(p_reason, ''))) < 3 THEN RAISE EXCEPTION 'Write a reason for the cancellation.'; END IF;
    SELECT id, appointment_date, appointment_time, allotted_staff_id INTO r FROM public.registrations
     WHERE id = p_registration_id AND appointment_date = p_date FOR UPDATE;
    IF NOT FOUND THEN RETURN; END IF; -- already empty in the database
    IF EXISTS (SELECT 1 FROM public.session_allocations sa WHERE sa.registration_id = r.id AND sa.scheduled_date = p_date
                 AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')) THEN
        RAISE EXCEPTION 'This patient has an appointment on that day. Refresh and cancel the appointment itself.';
    END IF;
    PERFORM public.app_free_patient_slot(r.id, r.appointment_date, r.appointment_time);
    PERFORM public.app_note_appointment_change('appointment_cancelled', 'registrations', r.id,
        jsonb_build_object('specialist_id', r.allotted_staff_id, 'date', r.appointment_date, 'time', r.appointment_time),
        jsonb_build_object('status', 'cancelled'), TRIM(p_reason));
END $$;

-- The same changes cannot be made around these functions. Specialists have their own rules (the specialist lock).
CREATE OR REPLACE FUNCTION public.app_guard_appointment_change()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    gone TEXT[] := ARRAY['cancelled', 'canceled'];
    was BOOLEAN := LOWER(COALESCE(OLD.status, '')) = ANY(gone);
    is_now BOOLEAN := LOWER(COALESCE(NEW.status, '')) = ANY(gone);
BEGIN
    IF auth.uid() IS NULL OR COALESCE(current_setting('app.appointment_change', TRUE), '') = 'on'
       OR COALESCE(public.app_current_role() ~* 'specialist|physio|doctor|nutrition|psycholog|biomechan|counsellor|department head', FALSE) THEN
        RETURN NEW;
    END IF;
    IF was AND NOT is_now THEN
        RAISE EXCEPTION 'A cancelled appointment cannot be reopened. Please book a new one.' USING ERRCODE = '42501';
    ELSIF is_now AND NOT was THEN
        RAISE EXCEPTION 'Only IT Support can cancel an appointment, with the Cancel button.' USING ERRCODE = '42501';
    ELSIF OLD.staff_id IS NOT NULL
          AND (NEW.staff_id IS DISTINCT FROM OLD.staff_id OR NEW.department_id IS DISTINCT FROM OLD.department_id)
          AND NEW.staff_id IS NOT NULL THEN
        RAISE EXCEPTION 'Only IT Support can change the specialist, with the Change specialist button.' USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS trg_guard_appointment_change ON public.session_allocations;
CREATE TRIGGER trg_guard_appointment_change BEFORE UPDATE ON public.session_allocations
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_appointment_change();

DO $$
DECLARE f TEXT;
BEGIN
    FOREACH f IN ARRAY ARRAY['app_session_minutes(text)', 'app_appointment_specialists_internal(int,int)', 'app_can_change_appointments()',
        'app_require_open_appointment(int,text,text)', 'app_note_appointment_change(text,text,int,jsonb,jsonb,text)',
        'app_tell_specialist(int,text,text,text,int)', 'app_free_patient_slot(int,date,time)', 'app_guard_appointment_change()',
        'app_appointment_specialists(int,int)', 'app_change_appointment_specialist(int,int,text,int,int,boolean)',
        'app_cancel_appointment(int,text)', 'app_clear_patient_booking(int,date,text)'] LOOP
        EXECUTE format('REVOKE ALL ON FUNCTION public.%s FROM PUBLIC, anon, authenticated', f);
    END LOOP;
    FOREACH f IN ARRAY ARRAY['app_appointment_specialists(int,int)', 'app_change_appointment_specialist(int,int,text,int,int,boolean)',
        'app_cancel_appointment(int,text)', 'app_clear_patient_booking(int,date,text)'] LOOP
        EXECUTE format('GRANT EXECUTE ON FUNCTION public.%s TO authenticated', f);
    END LOOP;
END $$;

NOTIFY pgrst, 'reload schema';
COMMIT;

-- One booking rule for every screen, and group sessions saved in one step. Safe to run more than once.
-- Needs 20261226000200 (session lengths, cancel). Existing appointments are not changed or cancelled.
--   1. A specialist cannot have two bookings at the same time (with the gap of the department), and a patient cannot
--      either. Many patients in the same group session are one booking of the specialist.
--   2. No booking on approved leave, or in a department the specialist does not work in.
--   3. For today the specialist must be In Office. Only IT Support may book anyway, with a reason.
--   4. A group session and the appointments of all its patients are saved together, or not at all.
--   5. Only IT Support can cancel a group session.
-- To undo: supabase/rollback/20261226000400_booking_rules_down.sql
BEGIN;

ALTER TABLE public.group_sessions
    ADD COLUMN IF NOT EXISTS cancellation_reason TEXT,
    ADD COLUMN IF NOT EXISTS attendance_override_reason TEXT;
ALTER TABLE public.session_allocations
    ADD COLUMN IF NOT EXISTS group_session_id INT REFERENCES public.group_sessions(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS attendance_override_reason TEXT;
CREATE INDEX IF NOT EXISTS idx_sa_group_session ON public.session_allocations(group_session_id);
CREATE INDEX IF NOT EXISTS idx_sa_staff_date ON public.session_allocations(staff_id, scheduled_date);

-- -----------------------------------------------------------------------------
-- 1. The checks
-- -----------------------------------------------------------------------------
-- Older rows hold '16:00', '04:00 PM - 05:30 PM' or '2026-12-26 16:00'
CREATE OR REPLACE FUNCTION public.app_group_start(p_time TEXT)
RETURNS TIME LANGUAGE sql IMMUTABLE SET search_path = public AS $$
    SELECT CASE WHEN t ~* '^(0?[1-9]|1[0-2]):[0-5]\d\s*[AP]M' THEN SUBSTRING(UPPER(t) FROM '^\d{1,2}:\d{2}\s*[AP]M')::TIME
                WHEN t ~ '^(0?\d|1\d|2[0-3]):[0-5]\d' THEN SUBSTRING(t FROM '^\d{1,2}:\d{2}')::TIME END
    FROM (SELECT REGEXP_REPLACE(TRIM(COALESCE(p_time, '')), '^\d{4}-\d{2}-\d{2}[ T]+', '') AS t) x
$$;

-- What the specialist already has on that day, in minutes after midnight
CREATE OR REPLACE FUNCTION public.app_specialist_busy(p_staff_id INT, p_date DATE, p_not_id INT DEFAULT NULL, p_not_group INT DEFAULT NULL)
RETURNS TABLE (from_min INT, to_min INT, gap INT, label TEXT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT EXTRACT(EPOCH FROM o.scheduled_time)::INT / 60,
           GREATEST(EXTRACT(EPOCH FROM o.scheduled_time)::INT / 60 + m.length, COALESCE(EXTRACT(EPOCH FROM o.end_time)::INT / 60, 0)),
           m.gap, 'Busy at ' || TO_CHAR(o.scheduled_time, 'HH12:MI AM') || COALESCE(' (' || d.name || ')', '')
      FROM public.session_allocations o
      LEFT JOIN public.departments d ON d.id = o.department_id
      CROSS JOIN LATERAL public.app_session_minutes(d.name) m
     WHERE o.staff_id = p_staff_id AND o.scheduled_date = p_date AND o.id IS DISTINCT FROM p_not_id
       AND (p_not_group IS NULL OR o.group_session_id IS DISTINCT FROM p_not_group)
       AND LOWER(COALESCE(o.status, '')) NOT IN ('cancelled', 'canceled')
    UNION ALL
    SELECT EXTRACT(EPOCH FROM t)::INT / 60, EXTRACT(EPOCH FROM t)::INT / 60 + m.length,
           m.gap, 'Busy at ' || TO_CHAR(t, 'HH12:MI AM') || ' (a group session)'
      FROM public.group_sessions g
      LEFT JOIN public.departments d ON d.id = g.department_id
      CROSS JOIN LATERAL public.app_group_start(g.scheduled_time) t
      CROSS JOIN LATERAL public.app_session_minutes(COALESCE(d.name, g.department_name)) m
     WHERE g.lead_staff_id = p_staff_id AND g.scheduled_date = p_date AND g.id IS DISTINCT FROM p_not_group AND t IS NOT NULL
       AND LOWER(COALESCE(g.status, '')) NOT IN ('cancelled', 'canceled')
$$;

CREATE OR REPLACE FUNCTION public.app_works_in_department(p_staff_id INT, p_department_id INT)
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT EXISTS (SELECT 1 FROM public.specialist_departments sd
                   WHERE sd.staff_id = p_staff_id AND sd.department_id = p_department_id AND COALESCE(sd.is_active, TRUE))
        OR EXISTS (SELECT 1 FROM public.staff s
                   WHERE s.id = p_staff_id AND s.primary_department_id = p_department_id
                     AND NOT EXISTS (SELECT 1 FROM public.specialist_departments sd WHERE sd.staff_id = s.id))
$$;

CREATE OR REPLACE FUNCTION public.app_on_approved_leave(p_staff_id INT, p_date DATE)
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT EXISTS (SELECT 1 FROM public.staff s JOIN public.leave_requests l
                   ON l.user_id = s.user_id::TEXT OR (l.user_id IS NULL AND l.staff_id = s.id)
                   WHERE s.id = p_staff_id AND LOWER(TRIM(COALESCE(l.status, ''))) = 'approved'
                     AND p_date BETWEEN l.start_date AND l.end_date)
$$;

-- Today only: every other date counts as in office
CREATE OR REPLACE FUNCTION public.app_in_office_for(p_staff_id INT, p_date DATE)
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT p_date IS DISTINCT FROM (NOW() AT TIME ZONE 'Asia/Kolkata')::DATE
        OR EXISTS (SELECT 1 FROM public.staff s JOIN public.staff_attendance a
                   ON a.user_id = s.user_id::TEXT OR (a.user_id IS NULL AND a.staff_id = s.id)
                   WHERE s.id = p_staff_id AND a.date = p_date AND a.clock_in IS NOT NULL AND a.clock_out IS NULL
                     AND LOWER(COALESCE(NULLIF(a.start_type, ''), a.status, '')) NOT LIKE '%out%')
$$;

-- Stops the booking with a message people can act on
CREATE OR REPLACE FUNCTION public.app_check_specialist_booking(
    p_staff_id INT, p_department_id INT, p_department TEXT, p_date DATE, p_time TIME, p_end TIME,
    p_override_reason TEXT, p_not_id INT DEFAULT NULL)
RETURNS VOID LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
DECLARE
    who TEXT;
    working BOOLEAN;
    dep TEXT := COALESCE((SELECT name FROM public.departments WHERE id = p_department_id), p_department);
    m RECORD;
    hit RECORD;
    first_hit TEXT;
    len INT;
    at_min INT := EXTRACT(EPOCH FROM p_time)::INT / 60;
BEGIN
    SELECT full_name, COALESCE(is_active, TRUE) INTO who, working FROM public.staff WHERE id = p_staff_id;
    IF NOT FOUND THEN RAISE EXCEPTION 'This specialist was not found.'; END IF;
    IF NOT working THEN RAISE EXCEPTION '% is no longer active, so nobody can be booked with them.', who; END IF;
    IF p_department_id IS NOT NULL AND NOT public.app_works_in_department(p_staff_id, p_department_id) THEN
        RAISE EXCEPTION '% does not work in %. Choose another specialist.', who, COALESCE(dep, 'that department');
    END IF;
    IF public.app_on_approved_leave(p_staff_id, p_date) THEN
        RAISE EXCEPTION '% is on approved leave on %. Choose another date or specialist.', who, TO_CHAR(p_date, 'DD Mon YYYY');
    END IF;

    SELECT * INTO m FROM public.app_session_minutes(dep);
    len := GREATEST(m.length, COALESCE(EXTRACT(EPOCH FROM p_end)::INT / 60 - at_min, 0));
    LOOP
        SELECT * INTO hit FROM public.app_specialist_busy(p_staff_id, p_date, p_not_id) b
         WHERE at_min < b.to_min + b.gap AND at_min + len + m.gap > b.from_min
         ORDER BY b.to_min + b.gap DESC LIMIT 1;
        EXIT WHEN NOT FOUND;
        first_hit := COALESCE(first_hit, hit.label);
        at_min := hit.to_min + hit.gap;
    END LOOP;
    IF first_hit IS NOT NULL THEN
        RAISE EXCEPTION '% cannot be booked at %: %. %', who, TO_CHAR(p_time, 'HH12:MI AM'), first_hit,
            CASE WHEN at_min + len <= 21 * 60 THEN 'Next free time: ' || TO_CHAR(TIME '00:00' + at_min * INTERVAL '1 minute', 'HH12:MI AM') || '.'
                 ELSE 'No later time is free that day.' END;
    END IF;

    IF NOT public.app_in_office_for(p_staff_id, p_date)
       AND NOT (LENGTH(TRIM(COALESCE(p_override_reason, ''))) >= 3 AND public.app_can_change_appointments()) THEN
        RAISE EXCEPTION '% is not In Office now, so they cannot be booked for today. Choose another specialist, or ask IT Support.', who;
    END IF;
END $$;

-- -----------------------------------------------------------------------------
-- 2. Every appointment and group session goes through them, whichever screen or script saves it
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_guard_booking()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    gone TEXT[] := ARRAY['cancelled', 'canceled'];
    moved BOOLEAN := TRUE;   -- the date or time is new
    staffed BOOLEAN := TRUE; -- the specialist or department is new
    joining BOOLEAN := NEW.group_session_id IS NOT NULL;
    g public.group_sessions%ROWTYPE;
    n INT;
    len INT;
    at_min INT := EXTRACT(EPOCH FROM NEW.scheduled_time)::INT / 60;
    clash TIME;
BEGIN
    IF TG_OP = 'UPDATE' THEN
        moved := ROW(NEW.scheduled_date, NEW.scheduled_time) IS DISTINCT FROM ROW(OLD.scheduled_date, OLD.scheduled_time)
                 OR NEW.registration_id IS DISTINCT FROM OLD.registration_id
                 OR (LOWER(COALESCE(OLD.status, '')) = ANY(gone) AND NOT LOWER(COALESCE(NEW.status, '')) = ANY(gone));
        staffed := ROW(NEW.staff_id, NEW.department_id) IS DISTINCT FROM ROW(OLD.staff_id, OLD.department_id);
        joining := joining AND NEW.group_session_id IS DISTINCT FROM OLD.group_session_id;
        -- A patient moved to another specialist or time is no longer in the group
        IF NEW.group_session_id IS NOT NULL AND NOT joining AND NOT LOWER(COALESCE(NEW.status, '')) = ANY(gone)
           AND (staffed OR ROW(NEW.scheduled_date, NEW.scheduled_time) IS DISTINCT FROM ROW(OLD.scheduled_date, OLD.scheduled_time)) THEN
            NEW.group_session_id := NULL;
        END IF;
        -- IT Support's own functions check for themselves
        IF COALESCE(current_setting('app.appointment_change', TRUE), '') = 'on' THEN RETURN NEW; END IF;
        joining := joining OR (NEW.group_session_id IS NOT NULL AND moved);
        IF NOT (moved OR staffed OR joining OR NEW.end_time IS DISTINCT FROM OLD.end_time) THEN RETURN NEW; END IF;
    END IF;
    IF LOWER(COALESCE(NEW.status, '')) = ANY(gone || 'completed'::TEXT) THEN RETURN NEW; END IF;

    -- Two people booking the same specialist at the same moment: the second waits and then sees the clash
    IF NEW.staff_id IS NOT NULL THEN
        PERFORM pg_advisory_xact_lock(NEW.staff_id, NEW.scheduled_date - DATE '2000-01-01');
    END IF;
    IF joining THEN
        SELECT * INTO g FROM public.group_sessions WHERE id = NEW.group_session_id FOR UPDATE;
        IF NOT FOUND OR LOWER(COALESCE(g.status, '')) = ANY(gone || 'completed'::TEXT) THEN
            RAISE EXCEPTION 'This group session is no longer open.';
        END IF;
        IF ROW(g.lead_staff_id, g.scheduled_date, public.app_group_start(g.scheduled_time), g.department_id)
           IS DISTINCT FROM ROW(NEW.staff_id, NEW.scheduled_date, NEW.scheduled_time, NEW.department_id) OR NEW.staff_id IS NULL THEN
            RAISE EXCEPTION 'The appointment does not match its group session.';
        END IF;
        SELECT COUNT(*) INTO n FROM public.session_allocations o
         WHERE o.group_session_id = g.id AND o.id <> NEW.id AND NOT LOWER(COALESCE(o.status, '')) = ANY(gone);
        IF n >= g.capacity THEN RAISE EXCEPTION 'This group session is full (% patients).', g.capacity; END IF;
    ELSIF NEW.staff_id IS NOT NULL AND NEW.group_session_id IS NULL THEN
        PERFORM public.app_check_specialist_booking(NEW.staff_id, NEW.department_id, NULL, NEW.scheduled_date, NEW.scheduled_time,
            NEW.end_time, NEW.attendance_override_reason, NEW.id);
    END IF;

    -- A patient cannot be in two places
    IF moved AND NEW.registration_id IS NOT NULL THEN
        PERFORM pg_advisory_xact_lock(-NEW.registration_id, NEW.scheduled_date - DATE '2000-01-01');
        len := (public.app_session_minutes((SELECT name FROM public.departments WHERE id = NEW.department_id))).length;
        SELECT o.scheduled_time INTO clash FROM public.session_allocations o
          LEFT JOIN public.departments d ON d.id = o.department_id
          CROSS JOIN LATERAL public.app_session_minutes(d.name) m
         WHERE o.registration_id = NEW.registration_id AND o.scheduled_date = NEW.scheduled_date AND o.id <> NEW.id
           AND NOT LOWER(COALESCE(o.status, '')) = ANY(gone)
           AND at_min < EXTRACT(EPOCH FROM o.scheduled_time)::INT / 60 + m.length
           AND at_min + len > EXTRACT(EPOCH FROM o.scheduled_time)::INT / 60
         ORDER BY o.scheduled_time LIMIT 1;
        IF FOUND THEN
            RAISE EXCEPTION 'This patient already has an appointment at % on that day.', TO_CHAR(clash, 'HH12:MI AM');
        END IF;
    END IF;
    RETURN NEW;
END $$;

CREATE OR REPLACE FUNCTION public.app_guard_group_session()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE t TIME := public.app_group_start(NEW.scheduled_time);
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF auth.uid() IS NOT NULL AND COALESCE(current_setting('app.appointment_change', TRUE), '') <> 'on'
           AND ROW(NEW.status, NEW.lead_staff_id, NEW.department_id, NEW.scheduled_date, NEW.scheduled_time, NEW.capacity)
               IS DISTINCT FROM ROW(OLD.status, OLD.lead_staff_id, OLD.department_id, OLD.scheduled_date, OLD.scheduled_time, OLD.capacity) THEN
            RAISE EXCEPTION 'A group session cannot be changed. IT Support can cancel it, and it can then be booked again.' USING ERRCODE = '42501';
        END IF;
        RETURN NEW;
    END IF;
    IF LOWER(COALESCE(NEW.status, '')) IN ('cancelled', 'canceled', 'completed') THEN RETURN NEW; END IF;
    IF NEW.lead_staff_id IS NULL OR NEW.scheduled_date IS NULL OR t IS NULL THEN
        RAISE EXCEPTION 'Choose a specialist, a date and a time. If you do not see these boxes, refresh the page.';
    END IF;
    PERFORM pg_advisory_xact_lock(NEW.lead_staff_id, NEW.scheduled_date - DATE '2000-01-01');
    PERFORM public.app_check_specialist_booking(NEW.lead_staff_id, NEW.department_id, NEW.department_name, NEW.scheduled_date, t, NULL,
        NEW.attendance_override_reason);
    RETURN NEW;
END $$;

-- The group's own list of patients and its status follow the appointments
CREATE OR REPLACE FUNCTION public.app_refresh_group_session()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    gid INT;
    was TEXT := COALESCE(current_setting('app.appointment_change', TRUE), '');
BEGIN
    IF TG_OP = 'UPDATE' AND NEW.group_session_id IS NOT DISTINCT FROM OLD.group_session_id AND NEW.status IS NOT DISTINCT FROM OLD.status THEN
        RETURN NULL;
    END IF;
    PERFORM set_config('app.appointment_change', 'on', TRUE);
    FOR gid IN SELECT DISTINCT x FROM unnest(ARRAY[NEW.group_session_id, CASE WHEN TG_OP = 'UPDATE' THEN OLD.group_session_id END]) x WHERE x IS NOT NULL LOOP
        UPDATE public.group_sessions g
           SET member_ids = m.ids, athlete_count = m.n, athlete_names = m.names,
               status = CASE WHEN m.n = 0 THEN 'cancelled' WHEN m.done = m.n THEN 'completed'
                             WHEN LOWER(g.status) = 'completed' THEN 'scheduled' ELSE g.status END
          FROM (SELECT COUNT(*)::INT AS n, COUNT(*) FILTER (WHERE LOWER(sa.status) = 'completed')::INT AS done,
                       COALESCE(jsonb_agg(sa.registration_id ORDER BY sa.id), '[]') AS ids, STRING_AGG(r.full_name, ', ' ORDER BY sa.id) AS names
                  FROM public.session_allocations sa LEFT JOIN public.registrations r ON r.id = sa.registration_id
                 WHERE sa.group_session_id = gid AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')) m
         WHERE g.id = gid;
    END LOOP;
    PERFORM set_config('app.appointment_change', was, TRUE);
    RETURN NULL;
END $$;

-- -----------------------------------------------------------------------------
-- 3. Groups booked before today's change: link the patients' appointments to their group
-- -----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_booking_rules ON public.session_allocations;
DROP TRIGGER IF EXISTS trg_group_members ON public.session_allocations;
DROP TRIGGER IF EXISTS trg_booking_rules ON public.group_sessions;
ALTER TABLE public.group_sessions DISABLE TRIGGER USER;

UPDATE public.group_sessions SET scheduled_time = TO_CHAR(public.app_group_start(scheduled_time), 'HH24:MI')
 WHERE scheduled_time ~ '^\s*\d{4}-\d{2}-\d{2}[ T]+\d';

-- Booked from the Patients page: the patients were saved, the group was not
INSERT INTO public.group_sessions (title, sport_type, department_id, department_name, lead_staff_id, lead_staff_name,
                                   scheduled_date, scheduled_time, capacity, status, created_at)
SELECT sa.session_type, MAX(d.name), sa.department_id, MAX(d.name), sa.staff_id, MAX(s.full_name),
       sa.scheduled_date, TO_CHAR(sa.scheduled_time, 'HH24:MI'), GREATEST(COUNT(*), 15), 'scheduled', MIN(sa.created_at)
  FROM public.session_allocations sa
  JOIN public.staff s ON s.id = sa.staff_id
  LEFT JOIN public.departments d ON d.id = sa.department_id
 WHERE sa.group_session_id IS NULL AND sa.session_type LIKE 'Group Session - %' AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')
   AND NOT EXISTS (SELECT 1 FROM public.group_sessions g
                   WHERE g.lead_staff_id = sa.staff_id AND g.scheduled_date = sa.scheduled_date
                     AND public.app_group_start(g.scheduled_time) = sa.scheduled_time)
 GROUP BY sa.session_type, sa.department_id, sa.staff_id, sa.scheduled_date, sa.scheduled_time;

UPDATE public.session_allocations sa SET group_session_id = g.id
  FROM public.group_sessions g
 WHERE sa.group_session_id IS NULL AND sa.session_type LIKE 'Group Session - %'
   AND g.lead_staff_id = sa.staff_id AND g.scheduled_date = sa.scheduled_date
   AND g.department_id IS NOT DISTINCT FROM sa.department_id AND public.app_group_start(g.scheduled_time) = sa.scheduled_time
   AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled') AND LOWER(COALESCE(g.status, '')) NOT IN ('cancelled', 'canceled');

UPDATE public.group_sessions g
   SET member_ids = m.ids, athlete_count = m.n, athlete_names = m.names, status = CASE WHEN m.done = m.n THEN 'completed' ELSE g.status END
  FROM (SELECT sa.group_session_id, COUNT(*)::INT AS n, COUNT(*) FILTER (WHERE LOWER(sa.status) = 'completed')::INT AS done,
               jsonb_agg(sa.registration_id ORDER BY sa.id) AS ids, STRING_AGG(r.full_name, ', ' ORDER BY sa.id) AS names
          FROM public.session_allocations sa LEFT JOIN public.registrations r ON r.id = sa.registration_id
         WHERE sa.group_session_id IS NOT NULL AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')
         GROUP BY sa.group_session_id) m
 WHERE m.group_session_id = g.id;

ALTER TABLE public.group_sessions ENABLE TRIGGER USER;
CREATE TRIGGER trg_booking_rules BEFORE INSERT OR UPDATE ON public.session_allocations
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_booking();
CREATE TRIGGER trg_group_members AFTER INSERT OR UPDATE ON public.session_allocations
    FOR EACH ROW EXECUTE FUNCTION public.app_refresh_group_session();
CREATE TRIGGER trg_booking_rules BEFORE INSERT OR UPDATE ON public.group_sessions
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_group_session();

-- -----------------------------------------------------------------------------
-- 4. Book a group session. Runs with the caller's own permissions, so a specialist can still only book
--    for themselves and only patients they may open.
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_book_group_session(
    p_title TEXT, p_department_id INT, p_staff_id INT, p_date DATE, p_time TIME, p_patient_ids INT[], p_capacity INT,
    p_location TEXT DEFAULT NULL, p_override_reason TEXT DEFAULT NULL)
RETURNS INT LANGUAGE plpgsql SECURITY INVOKER SET search_path = public AS $$
DECLARE
    ids INT[] := ARRAY(SELECT DISTINCT x FROM unnest(p_patient_ids) x WHERE x IS NOT NULL ORDER BY x);
    title TEXT := COALESCE(NULLIF(TRIM(p_title), ''), 'Group Session - ' || p_date || ' ' || TO_CHAR(p_time, 'HH24:MI'));
    why TEXT := NULLIF(TRIM(p_override_reason), '');
    dep TEXT;
    lead TEXT;
    gid INT;
    pid INT;
    problems TEXT[] := '{}';
BEGIN
    IF p_department_id IS NULL OR p_staff_id IS NULL OR p_date IS NULL OR p_time IS NULL THEN
        RAISE EXCEPTION 'Choose a department, a specialist, a date and a time.';
    END IF;
    IF p_date < (NOW() AT TIME ZONE 'Asia/Kolkata')::DATE THEN RAISE EXCEPTION 'Choose today or a future date.'; END IF;
    IF CARDINALITY(ids) = 0 THEN RAISE EXCEPTION 'Add at least one patient.'; END IF;
    IF COALESCE(p_capacity, 0) NOT BETWEEN 1 AND 200 THEN RAISE EXCEPTION 'The maximum number of patients must be between 1 and 200.'; END IF;
    IF CARDINALITY(ids) > p_capacity THEN
        RAISE EXCEPTION 'You chose % patients, but the maximum for this group is %.', CARDINALITY(ids), p_capacity;
    END IF;
    SELECT name INTO dep FROM public.departments WHERE id = p_department_id;
    SELECT full_name INTO lead FROM public.staff WHERE id = p_staff_id;

    BEGIN
        INSERT INTO public.group_sessions (title, sport_type, department_id, department_name, lead_staff_id, lead_staff_name,
            scheduled_date, scheduled_time, location, capacity, status, attendance_override_reason)
        VALUES (LEFT(title, 255), dep, p_department_id, dep, p_staff_id, lead, p_date, TO_CHAR(p_time, 'HH24:MI'),
            COALESCE(NULLIF(TRIM(p_location), ''), 'High Performance Centre'), p_capacity, 'scheduled', why)
        RETURNING id INTO gid;
    EXCEPTION WHEN insufficient_privilege THEN
        RAISE EXCEPTION 'You cannot book a group session for this specialist.' USING ERRCODE = '42501';
    END;

    FOREACH pid IN ARRAY ids LOOP
        BEGIN
            INSERT INTO public.session_allocations (registration_id, staff_id, department_id, scheduled_date, scheduled_time,
                session_type, appointment_type, status, group_session_id)
            VALUES (pid, p_staff_id, p_department_id, p_date, p_time, LEFT(title, 100), 'In-Person', 'scheduled', gid);
            UPDATE public.registrations
               SET allotted_department_id = p_department_id, allotted_staff_id = p_staff_id, specialist_name = lead,
                   appointment_date = p_date, appointment_time = p_time, appointment_status = 'Allotted'
             WHERE id = pid;
        EXCEPTION
            WHEN raise_exception THEN
                problems := problems || (COALESCE((SELECT full_name FROM public.registrations WHERE id = pid), 'Patient ' || pid) || ': ' || SQLERRM);
            WHEN insufficient_privilege THEN
                problems := problems || (COALESCE((SELECT full_name FROM public.registrations WHERE id = pid), 'Patient ' || pid) || ': you cannot book this patient.');
            WHEN foreign_key_violation THEN
                problems := problems || ('Patient ' || pid || ': not found.');
        END;
    END LOOP;
    IF CARDINALITY(problems) > 0 THEN
        RAISE EXCEPTION 'Nothing was booked. %', ARRAY_TO_STRING(problems, ' ');
    END IF;
    RETURN gid;
END $$;

-- -----------------------------------------------------------------------------
-- 5. Cancel the whole group: IT Support, with a reason
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_cancel_group_session(p_group_id INT, p_reason TEXT)
RETURNS INT LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    g public.group_sessions%ROWTYPE;
    why TEXT := TRIM(COALESCE(p_reason, ''));
    a RECORD;
    n INT := 0;
BEGIN
    IF NOT public.app_can_change_appointments() THEN
        RAISE EXCEPTION 'Only IT Support can cancel a group session.' USING ERRCODE = '42501';
    END IF;
    IF LENGTH(why) < 3 THEN RAISE EXCEPTION 'Write a reason for the cancellation.'; END IF;
    SELECT * INTO g FROM public.group_sessions WHERE id = p_group_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'This group session was not found.'; END IF;
    IF LOWER(COALESCE(g.status, '')) IN ('cancelled', 'canceled', 'completed') THEN
        RAISE EXCEPTION 'This group session is already %.', LOWER(g.status);
    END IF;
    FOR a IN SELECT sa.id, r.full_name FROM public.session_allocations sa LEFT JOIN public.registrations r ON r.id = sa.registration_id
              WHERE sa.group_session_id = g.id AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled') ORDER BY sa.id LOOP
        BEGIN
            PERFORM public.app_cancel_appointment(a.id, why);
        EXCEPTION WHEN raise_exception THEN
            RAISE EXCEPTION 'Nothing was cancelled. %: % Cancel the other patients one by one instead.', COALESCE(a.full_name, 'A patient'), SQLERRM;
        END;
        n := n + 1;
    END LOOP;
    PERFORM set_config('app.appointment_change', 'on', TRUE);
    UPDATE public.group_sessions SET status = 'cancelled', cancellation_reason = why WHERE id = g.id;
    PERFORM set_config('app.appointment_change', '', TRUE);
    PERFORM public.app_note_appointment_change('group_session_cancelled', 'group_sessions', g.id,
        jsonb_build_object('status', g.status, 'specialist_id', g.lead_staff_id, 'date', g.scheduled_date, 'time', g.scheduled_time,
                           'patients', g.member_ids), jsonb_build_object('status', 'cancelled'), why);
    RETURN n;
END $$;

-- -----------------------------------------------------------------------------
-- 6. The "Change specialist" list uses the same checks
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_appointment_specialists_internal(p_appointment_id INT, p_department_id INT)
RETURNS TABLE (staff_id INT, full_name TEXT, designation TEXT, blocked TEXT, warning TEXT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT s.id, s.full_name::TEXT, s.designation::TEXT,
        CASE WHEN s.id = a.staff_id AND p_department_id = a.department_id THEN 'Already has this appointment'
             WHEN public.app_on_approved_leave(s.id, a.scheduled_date) THEN 'On approved leave'
             ELSE (SELECT b.label FROM public.app_specialist_busy(s.id, a.scheduled_date, a.id) b
                    WHERE a.at_min < b.to_min + b.gap AND a.at_min + m.length + m.gap > b.from_min
                      ORDER BY b.from_min LIMIT 1) END,
        CASE WHEN NOT public.app_in_office_for(s.id, a.scheduled_date) THEN 'Not In Office now' END
      FROM (SELECT sa.*, EXTRACT(EPOCH FROM sa.scheduled_time)::INT / 60 AS at_min
              FROM public.session_allocations sa WHERE sa.id = p_appointment_id) a
      JOIN public.departments d ON d.id = p_department_id
      CROSS JOIN LATERAL public.app_session_minutes(d.name) m
      JOIN public.staff s ON COALESCE(s.is_active, TRUE) AND public.app_works_in_department(s.id, d.id)
     ORDER BY s.full_name
$$;

-- -----------------------------------------------------------------------------
-- 7. Who may call what
-- -----------------------------------------------------------------------------
DO $$
DECLARE f TEXT;
BEGIN
    FOREACH f IN ARRAY ARRAY['app_group_start(text)', 'app_specialist_busy(int,date,int,int)', 'app_works_in_department(int,int)',
        'app_on_approved_leave(int,date)', 'app_in_office_for(int,date)',
        'app_check_specialist_booking(int,int,text,date,time,time,text,int)', 'app_guard_booking()', 'app_guard_group_session()',
        'app_refresh_group_session()', 'app_appointment_specialists_internal(int,int)',
        'app_book_group_session(text,int,int,date,time,int[],int,text,text)', 'app_cancel_group_session(int,text)'] LOOP
        EXECUTE format('REVOKE ALL ON FUNCTION public.%s FROM PUBLIC, anon, authenticated', f);
    END LOOP;
    GRANT EXECUTE ON FUNCTION public.app_book_group_session(TEXT, INT, INT, DATE, TIME, INT[], INT, TEXT, TEXT),
        public.app_cancel_group_session(INT, TEXT) TO authenticated;
END $$;

NOTIFY pgrst, 'reload schema';
COMMIT;

-- Bookings that already clash, so IT Support can sort them out. Nothing is changed by this list.
SELECT s.full_name AS specialist, a.scheduled_date AS date, a.scheduled_time AS first_time, ra.full_name AS first_patient,
       b.scheduled_time AS second_time, rb.full_name AS second_patient
  FROM public.session_allocations a
  JOIN public.session_allocations b ON b.staff_id = a.staff_id AND b.scheduled_date = a.scheduled_date AND b.id <> a.id
       AND (a.scheduled_time, a.id) < (b.scheduled_time, b.id)
       AND (a.group_session_id IS NULL OR a.group_session_id IS DISTINCT FROM b.group_session_id)
  LEFT JOIN public.departments d ON d.id = a.department_id
  CROSS JOIN LATERAL public.app_session_minutes(d.name) m
  JOIN public.staff s ON s.id = a.staff_id
  LEFT JOIN public.registrations ra ON ra.id = a.registration_id
  LEFT JOIN public.registrations rb ON rb.id = b.registration_id
 WHERE a.scheduled_date >= (NOW() AT TIME ZONE 'Asia/Kolkata')::DATE
   AND LOWER(COALESCE(a.status, '')) NOT IN ('cancelled', 'canceled', 'completed')
   AND LOWER(COALESCE(b.status, '')) NOT IN ('cancelled', 'canceled', 'completed')
   AND b.scheduled_time < a.scheduled_time + (m.length + m.gap) * INTERVAL '1 minute'
 ORDER BY a.scheduled_date, a.scheduled_time;

-- =============================================================================
-- Specialist access control: the APPOINTMENT decides which patients and records a
-- specialist can reach; department membership only decides where they may work.
--
--   * Applies to clinical accounts only (app_is_scoped_specialist). Every other role
--     keeps exactly the access it has today.
--   * Uses RESTRICTIVE policies next to the existing ones: they can only take access
--     away, and an old "USING (true)" script cannot reopen it for specialists.
--   * No table, report or appointment is deleted. The only data written is
--     staff.user_id, for staff whose login can be matched by a unique email.
--   * Closes a leftover rule that let anyone, even without signing in, read and change
--     session_extensions.
--   * Assignment changes are written to audit_logs by the database itself.
--
-- Undo: supabase/rollback/20261224000100_specialist_access_control_down.sql
-- Idempotent: safe to run again. Take a backup first.
-- =============================================================================

BEGIN;

-- -----------------------------------------------------------------------------
-- 1. Link staff records to their login (the policies recognise staff by user_id)
-- -----------------------------------------------------------------------------
UPDATE public.staff s
SET user_id = p.id
FROM public.profiles p
WHERE s.user_id IS NULL
  AND NULLIF(TRIM(s.email), '') IS NOT NULL
  AND LOWER(TRIM(p.email)) = LOWER(TRIM(s.email))
  AND NOT EXISTS (SELECT 1 FROM public.staff o WHERE o.user_id = p.id)
  AND (SELECT count(*) FROM public.staff o WHERE LOWER(TRIM(o.email)) = LOWER(TRIM(s.email))) = 1
  AND (SELECT count(*) FROM public.profiles o WHERE LOWER(TRIM(o.email)) = LOWER(TRIM(s.email))) = 1;

CREATE INDEX IF NOT EXISTS idx_staff_user_id ON public.staff(user_id);
CREATE INDEX IF NOT EXISTS idx_sa_staff_registration ON public.session_allocations(staff_id, registration_id);
CREATE INDEX IF NOT EXISTS idx_sa_registration ON public.session_allocations(registration_id);
CREATE INDEX IF NOT EXISTS idx_sa_department ON public.session_allocations(department_id);
CREATE INDEX IF NOT EXISTS idx_physio_reports_case ON public.physio_session_reports(case_id);
CREATE INDEX IF NOT EXISTS idx_physio_cases_athlete ON public.physio_cases(athlete_id);
CREATE INDEX IF NOT EXISTS idx_snc_reports_athlete ON public.snc_session_reports(athlete_id);
CREATE INDEX IF NOT EXISTS idx_biomech_cases_athlete ON public.biomech_cases(athlete_id);
CREATE INDEX IF NOT EXISTS idx_psych_reports_athlete ON public.psychology_session_reports(athlete_id);
CREATE INDEX IF NOT EXISTS idx_nutrition_reports_athlete ON public.nutrition_session_reports(athlete_id);

-- -----------------------------------------------------------------------------
-- 2. Helpers. SECURITY DEFINER so they can look things up under row security.
--    They must stay STABLE: a STABLE check cannot see the row being inserted, so a
--    new appointment can never authorise itself.
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_is_scoped_specialist()
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT COALESCE(public.app_current_role() ~*
        'specialist|physio|doctor|nutrition|psycholog|biomechan|counsellor|department head', FALSE)
$$;

-- Same names as deptSessionKindMatchesName() in src/lib/departmentHelpers.ts
CREATE OR REPLACE FUNCTION public.app_department_kind(p_department_id INT)
RETURNS TEXT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT CASE
        WHEN n LIKE '%physio%' THEN 'physio'
        WHEN (n LIKE '%strength%' AND n LIKE '%conditioning%')
          OR n LIKE '%s&c%' OR n LIKE '%s & c%' OR n LIKE '%snc%' OR n = 's and c' THEN 'snc'
        WHEN n LIKE '%biomech%' THEN 'biomech'
        WHEN n LIKE '%psych%' THEN 'psych'
        WHEN n LIKE '%nutri%' THEN 'nutrition'
        ELSE 'other' END
    FROM (SELECT LOWER(TRIM(name)) AS n FROM public.departments WHERE id = p_department_id) d
$$;

-- Departments I work in: specialist_departments decides as soon as it has any row for me.
CREATE OR REPLACE FUNCTION public.app_my_department_ids()
RETURNS SETOF INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT sd.department_id FROM public.specialist_departments sd
    WHERE sd.staff_id IN (SELECT public.app_my_staff_ids()) AND COALESCE(sd.is_active, TRUE)
    UNION
    SELECT s.primary_department_id FROM public.staff s
    WHERE s.user_id = auth.uid() AND s.primary_department_id IS NOT NULL
      AND NOT EXISTS (SELECT 1 FROM public.specialist_departments sd WHERE sd.staff_id = s.id)
$$;

-- Departments I head
CREATE OR REPLACE FUNCTION public.app_my_hod_department_ids()
RETURNS SETOF INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT sd.department_id FROM public.specialist_departments sd
    WHERE sd.staff_id IN (SELECT public.app_my_staff_ids())
      AND COALESCE(sd.is_active, TRUE) AND COALESCE(sd.is_department_hod, FALSE)
$$;

-- Staff working in a department I head
CREATE OR REPLACE FUNCTION public.app_my_team_staff_ids()
RETURNS SETOF INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT sd.staff_id FROM public.specialist_departments sd
    WHERE COALESCE(sd.is_active, TRUE) AND sd.department_id IN (SELECT public.app_my_hod_department_ids())
    UNION
    SELECT s.id FROM public.staff s
    WHERE s.primary_department_id IN (SELECT public.app_my_hod_department_ids())
      AND NOT EXISTS (SELECT 1 FROM public.specialist_departments sd WHERE sd.staff_id = s.id)
$$;

-- My appointments that were not cancelled: patient, department and the last date
CREATE OR REPLACE FUNCTION public.app_my_appointments()
RETURNS TABLE (registration_id INT, department_id INT, kind TEXT, last_date DATE)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT a.registration_id, a.department_id, public.app_department_kind(a.department_id), a.last_date
    FROM (SELECT sa.registration_id, sa.department_id, MAX(sa.scheduled_date) AS last_date
          FROM public.session_allocations sa
          WHERE sa.staff_id IN (SELECT public.app_my_staff_ids())
            AND sa.registration_id IS NOT NULL
            AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')
          GROUP BY sa.registration_id, sa.department_id) a
$$;

-- Physio notes hang off a treatment case, so they are resolved through it
CREATE OR REPLACE FUNCTION public.app_my_physio_cases()
RETURNS TABLE (case_id INT, last_date DATE)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT c.id, MAX(a.last_date)
    FROM public.physio_cases c
    JOIN public.app_my_appointments() a ON a.registration_id = c.athlete_id AND a.kind = 'physio'
    GROUP BY c.id
$$;

CREATE OR REPLACE FUNCTION public.app_physio_case_patient(p_case_id INT)
RETURNS INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT athlete_id FROM public.physio_cases WHERE id = p_case_id
$$;

-- Every patient I may open. Never derived from the patient's registration department alone,
-- except for the HOD's own department queue.
CREATE OR REPLACE FUNCTION public.app_visible_patient_ids()
RETURNS SETOF INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT a.registration_id FROM public.app_my_appointments() a
    UNION
    SELECT r.id FROM public.registrations r
    WHERE r.counsellor_staff_id IN (SELECT public.app_my_staff_ids())
       OR r.allotted_department_id IN (SELECT public.app_my_hod_department_ids())
       OR r.referred_to_department_id IN (SELECT public.app_my_hod_department_ids())
    UNION
    SELECT sa.registration_id FROM public.session_allocations sa
    WHERE sa.department_id IN (SELECT public.app_my_hod_department_ids())
      AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')
    UNION
    SELECT q.registration_id FROM public.appointment_requests q
    WHERE q.department_id IN (SELECT public.app_my_hod_department_ids())
    -- Patients I wrote a report for: the report stays mine after a reassignment
    UNION
    SELECT c.athlete_id FROM public.physio_session_reports p JOIN public.physio_cases c ON c.id = p.case_id
    WHERE p.specialist_id IN (SELECT public.app_my_staff_ids())
    UNION
    SELECT x.athlete_id FROM public.snc_session_reports x WHERE x.specialist_id IN (SELECT public.app_my_staff_ids())
    UNION
    SELECT x.athlete_id FROM public.biomech_cases x WHERE x.specialist_id IN (SELECT public.app_my_staff_ids())
    UNION
    SELECT x.athlete_id FROM public.psychology_session_reports x WHERE x.specialist_id IN (SELECT public.app_my_staff_ids())
    UNION
    SELECT x.athlete_id FROM public.nutrition_session_reports x WHERE x.specialist_id IN (SELECT public.app_my_staff_ids())
$$;

CREATE OR REPLACE FUNCTION public.app_can_access_patient(p_registration_id INT)
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT CASE
        WHEN NOT public.app_is_scoped_specialist() THEN public.app_is_staff()
        ELSE p_registration_id IS NOT NULL
             AND EXISTS (SELECT 1 FROM public.app_visible_patient_ids() v(id) WHERE v.id = p_registration_id)
    END
$$;

-- May I write a report of this kind for this patient? Only with my own appointment in that department.
-- Departments without their own report form (e.g. Sports Medicine) use the physio form.
CREATE OR REPLACE FUNCTION public.app_can_write_report(p_kind TEXT, p_registration_id INT)
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT EXISTS (SELECT 1 FROM public.app_my_appointments() a
                   WHERE a.registration_id = p_registration_id
                     AND (a.kind = p_kind OR (p_kind = 'physio' AND a.kind = 'other')))
$$;

-- Re-saving a record uses INSERT ... ON CONFLICT (client_key): recognise the existing record.
CREATE OR REPLACE FUNCTION public.app_is_same_record(
    p_table TEXT, p_client_key TEXT, p_athlete_id INT, p_specialist_id INT)
RETURNS BOOLEAN LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
DECLARE found_it BOOLEAN := FALSE;
BEGIN
    IF p_client_key IS NULL THEN RETURN FALSE; END IF;
    IF p_table IN ('physio_cases', 'snc_session_reports', 'biomech_cases') THEN
        EXECUTE format('SELECT EXISTS (SELECT 1 FROM public.%I WHERE client_key = $1 AND athlete_id = $2 AND specialist_id = $3)', p_table)
            INTO found_it USING p_client_key, p_athlete_id, p_specialist_id;
    ELSIF p_table = 'physio_session_reports' THEN
        SELECT EXISTS (SELECT 1 FROM public.physio_session_reports r
                       WHERE r.client_key = p_client_key AND r.specialist_id = p_specialist_id
                         AND public.app_physio_case_patient(r.case_id) = p_athlete_id) INTO found_it;
    END IF;
    RETURN found_it;
END $$;

-- -----------------------------------------------------------------------------
-- 3. Triggers: the parts a policy cannot check, because it cannot compare the old row
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_guard_session_changes()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE is_hod BOOLEAN;
BEGIN
    IF NOT public.app_is_scoped_specialist() THEN RETURN NEW; END IF;
    is_hod := OLD.department_id IS NOT NULL
              AND OLD.department_id IN (SELECT public.app_my_hod_department_ids());

    IF NEW.id IS DISTINCT FROM OLD.id
       OR NEW.registration_id IS DISTINCT FROM OLD.registration_id
       OR NEW.department_id IS DISTINCT FROM OLD.department_id THEN
        RAISE EXCEPTION 'You cannot change the patient or department of an appointment.' USING ERRCODE = '42501';
    END IF;
    IF NEW.staff_id IS DISTINCT FROM OLD.staff_id
       AND NOT (is_hod AND NEW.staff_id IN (SELECT public.app_my_team_staff_ids())) THEN
        RAISE EXCEPTION 'You cannot reassign this appointment.' USING ERRCODE = '42501';
    END IF;
    -- A cancelled appointment gives no access, so it cannot be revived by its own specialist
    IF LOWER(COALESCE(OLD.status, '')) IN ('cancelled', 'canceled')
       AND NEW.status IS DISTINCT FROM OLD.status AND NOT is_hod THEN
        RAISE EXCEPTION 'A cancelled appointment cannot be reopened. Please book a new one.' USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_zz_guard_session_changes ON public.session_allocations;
CREATE TRIGGER trg_zz_guard_session_changes BEFORE UPDATE ON public.session_allocations
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_session_changes();

CREATE OR REPLACE FUNCTION public.app_guard_registration_changes()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    -- What a specialist's screens save: the booking slot and the counselling outcome
    allowed TEXT[] := ARRAY['allotted_department_id', 'allotted_staff_id', 'specialist_name', 'referred_to_department',
        'referred_to_department_id', 'appointment_date', 'appointment_time', 'appointment_status', 'counselling_completed',
        'counselling_notes', 'counselling_notes_summary', 'counselling_notes_history', 'updated_at'];
BEGIN
    IF public.app_is_scoped_specialist() AND (to_jsonb(NEW) - allowed) IS DISTINCT FROM (to_jsonb(OLD) - allowed) THEN
        RAISE EXCEPTION 'Specialists cannot change a patient''s registration details.' USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_zz_guard_registration_changes ON public.registrations;
CREATE TRIGGER trg_zz_guard_registration_changes BEFORE UPDATE ON public.registrations
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_registration_changes();

-- Reports: author and patient never change, and the linked appointment must be the author's own for this patient.
-- Named trg_zz_* so it runs after trg_sync_record_payload has filled the columns.
CREATE OR REPLACE FUNCTION public.app_guard_report_links()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    report_kind TEXT := TG_ARGV[0];
    n JSONB := to_jsonb(NEW);
    o JSONB := CASE WHEN TG_OP = 'UPDATE' THEN to_jsonb(OLD) END;
    patient INT;
    old_patient INT;
    appointment INT := COALESCE(n ->> 'appointment_id', n ->> 'session_allocation_id')::INT;
    department INT := (n ->> 'department_id')::INT;
    shown_patient TEXT := n #>> '{record_payload,athlete_id}';
BEGIN
    IF NOT public.app_is_scoped_specialist() THEN RETURN NEW; END IF;

    IF TG_TABLE_NAME = 'physio_session_reports' THEN
        patient := public.app_physio_case_patient((n ->> 'case_id')::INT);
        old_patient := public.app_physio_case_patient((o ->> 'case_id')::INT);
    ELSE
        patient := (n ->> 'athlete_id')::INT;
        old_patient := (o ->> 'athlete_id')::INT;
    END IF;

    IF TG_OP = 'UPDATE' AND (patient IS DISTINCT FROM old_patient
                             OR (n ->> 'specialist_id') IS DISTINCT FROM (o ->> 'specialist_id')) THEN
        RAISE EXCEPTION 'The patient and author of a report cannot be changed.' USING ERRCODE = '42501';
    END IF;
    IF shown_patient IS NOT NULL AND shown_patient IS DISTINCT FROM patient::TEXT THEN
        RAISE EXCEPTION 'This report belongs to another patient.' USING ERRCODE = '42501';
    END IF;

    -- A re-save of an existing record is checked by the UPDATE that follows
    IF TG_OP = 'INSERT' AND public.app_is_same_record(TG_TABLE_NAME, n ->> 'client_key', patient, (n ->> 'specialist_id')::INT) THEN
        RETURN NEW;
    END IF;

    IF appointment IS NOT NULL
       AND (TG_OP = 'INSERT'
            OR appointment IS DISTINCT FROM COALESCE(o ->> 'appointment_id', o ->> 'session_allocation_id')::INT)
       AND NOT EXISTS (SELECT 1 FROM public.session_allocations sa
                       WHERE sa.id = appointment AND sa.registration_id = patient
                         AND sa.staff_id IN (SELECT public.app_my_staff_ids())
                         AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')) THEN
        RAISE EXCEPTION 'This appointment is not booked with you for this patient.' USING ERRCODE = '42501';
    END IF;
    IF department IS NOT NULL
       AND (TG_OP = 'INSERT' OR department IS DISTINCT FROM (o ->> 'department_id')::INT)
       AND public.app_department_kind(department) IS DISTINCT FROM report_kind
       AND NOT EXISTS (SELECT 1 FROM public.app_my_appointments() a
                       WHERE a.registration_id = patient AND a.department_id = department) THEN
        RAISE EXCEPTION 'This report belongs to another department.' USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END $$;

DO $$
DECLARE t RECORD;
BEGIN
    FOR t IN SELECT * FROM (VALUES ('physio_session_reports', 'physio'), ('snc_session_reports', 'snc'),
                                   ('biomech_cases', 'biomech'), ('psychology_session_reports', 'psych'),
                                   ('nutrition_session_reports', 'nutrition')) v(tbl, kind)
    LOOP
        EXECUTE format('DROP TRIGGER IF EXISTS trg_zz_guard_report_links ON public.%I', t.tbl);
        EXECUTE format('CREATE TRIGGER trg_zz_guard_report_links BEFORE INSERT OR UPDATE ON public.%I
                        FOR EACH ROW EXECUTE FUNCTION public.app_guard_report_links(%L)', t.tbl, t.kind);
    END LOOP;
END $$;

-- The treatment case is shared by the department, but its patient and original author stay as they were
CREATE OR REPLACE FUNCTION public.app_guard_physio_case()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF public.app_is_scoped_specialist()
       AND (NEW.athlete_id IS DISTINCT FROM OLD.athlete_id OR NEW.specialist_id IS DISTINCT FROM OLD.specialist_id
            OR NEW.client_key IS DISTINCT FROM OLD.client_key) THEN
        RAISE EXCEPTION 'The patient and author of a treatment case cannot be changed.' USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS trg_zz_guard_physio_case ON public.physio_cases;
CREATE TRIGGER trg_zz_guard_physio_case BEFORE UPDATE ON public.physio_cases
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_physio_case();

-- A request decides which patients a HOD sees, so a specialist cannot point it somewhere else
CREATE OR REPLACE FUNCTION public.app_guard_appointment_request()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF public.app_is_scoped_specialist()
       AND (NEW.registration_id IS DISTINCT FROM OLD.registration_id OR NEW.department_id IS DISTINCT FROM OLD.department_id) THEN
        RAISE EXCEPTION 'The patient and department of a request cannot be changed.' USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS trg_zz_guard_appointment_request ON public.appointment_requests;
CREATE TRIGGER trg_zz_guard_appointment_request BEFORE UPDATE ON public.appointment_requests
    FOR EACH ROW EXECUTE FUNCTION public.app_guard_appointment_request();

-- -----------------------------------------------------------------------------
-- 4. Row rules for specialists
-- -----------------------------------------------------------------------------
-- One call per table: who may read / add / change / delete. NULL = nobody among specialists.
CREATE OR REPLACE FUNCTION pg_temp.scope(tbl TEXT, sel TEXT, ins TEXT, upd TEXT, del TEXT DEFAULT NULL)
RETURNS VOID LANGUAGE plpgsql AS $$
DECLARE
    open_to TEXT := '(NOT (SELECT public.app_is_scoped_specialist())) OR (%s)';
    rule TEXT;
BEGIN
    IF to_regclass('public.' || tbl) IS NULL THEN
        RAISE NOTICE 'Table % does not exist, skipped', tbl;
        RETURN;
    END IF;
    FOREACH rule IN ARRAY ARRAY['select', 'insert', 'update', 'delete'] LOOP
        EXECUTE format('DROP POLICY IF EXISTS specialist_scope_%s ON public.%I', rule, tbl);
    END LOOP;
    EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', tbl);
    EXECUTE format('CREATE POLICY specialist_scope_select ON public.%I AS RESTRICTIVE FOR SELECT TO authenticated USING (%s)',
                   tbl, format(open_to, COALESCE(sel, 'FALSE')));
    EXECUTE format('CREATE POLICY specialist_scope_insert ON public.%I AS RESTRICTIVE FOR INSERT TO authenticated WITH CHECK (%s)',
                   tbl, format(open_to, COALESCE(ins, 'FALSE')));
    EXECUTE format('CREATE POLICY specialist_scope_update ON public.%I AS RESTRICTIVE FOR UPDATE TO authenticated USING (%s) WITH CHECK (%s)',
                   tbl, format(open_to, COALESCE(upd, 'FALSE')), format(open_to, COALESCE(upd, 'FALSE')));
    EXECUTE format('CREATE POLICY specialist_scope_delete ON public.%I AS RESTRICTIVE FOR DELETE TO authenticated USING (%s)',
                   tbl, format(open_to, COALESCE(del, 'FALSE')));
END $$;

-- Left behind by supabase/specialist_modules_migration.sql: open to people who are not signed in.
-- Staff keep access through staff_all; the athlete portal goes through the server.
DROP POLICY IF EXISTS session_extensions_public_all ON public.session_extensions;

DO $scope$
DECLARE
    mine TEXT := 'IN (SELECT public.app_my_staff_ids())';
    hod  TEXT := 'IN (SELECT public.app_my_hod_department_ids())';
    team TEXT := 'IN (SELECT public.app_my_team_staff_ids())';
    pats TEXT := 'IN (SELECT public.app_visible_patient_ids())';
    -- Mine, my department's (HOD), or an earlier one of a department where this patient is booked with me
    can_read TEXT := 'specialist_id ' || mine || '
        OR department_id ' || hod || '
        OR (department_id IS NULL AND %1$L IN (SELECT public.app_department_kind(h.id) FROM public.app_my_hod_department_ids() h(id)))
        OR EXISTS (SELECT 1 FROM public.app_my_appointments() a
                   WHERE a.registration_id = athlete_id AND a.kind = %1$L
                     AND (created_at AT TIME ZONE ''Asia/Kolkata'')::date <= a.last_date)';
    can_add  TEXT := 'specialist_id ' || mine || ' AND (public.app_can_write_report(%L, athlete_id)%s)';
    same_rec TEXT := ' OR public.app_is_same_record(%L, client_key, athlete_id, specialist_id)';
BEGIN
    -- Appointments and patients ------------------------------------------------
    PERFORM pg_temp.scope('session_allocations',
        'staff_id ' || mine || ' OR department_id ' || hod,
        'registration_id ' || pats || ' AND (
            (staff_id ' || mine || ' AND department_id IN (SELECT public.app_my_department_ids()))
            OR (department_id ' || hod || ' AND (staff_id IS NULL OR staff_id ' || team || ')))',
        'staff_id ' || mine || ' OR department_id ' || hod);
    PERFORM pg_temp.scope('registrations', 'id ' || pats, NULL, 'id ' || pats);
    PERFORM pg_temp.scope('appointment_requests',
        'assigned_staff_id ' || mine || ' OR department_id ' || hod,
        'registration_id ' || pats || ' AND (assigned_staff_id ' || mine || ' OR department_id ' || hod || ')',
        'assigned_staff_id ' || mine || ' OR department_id ' || hod);
    PERFORM pg_temp.scope('session_extensions',
        'staff_id ' || mine || ' OR department_name IN (SELECT d.name FROM public.departments d WHERE d.id ' || hod || ')',
        'staff_id ' || mine || ' AND registration_id ' || pats,
        'staff_id ' || mine);
    -- The stopped appointment is already cancelled when it is queued, so any own appointment counts here
    PERFORM pg_temp.scope('reschedule_queue',
        'flagged_by_staff_id ' || mine,
        'flagged_by_staff_id ' || mine || ' AND EXISTS (SELECT 1 FROM public.session_allocations sa
            WHERE sa.registration_id = reschedule_queue.registration_id AND sa.staff_id ' || mine || ')',
        NULL);
    PERFORM pg_temp.scope('appointment_reassignments',
        'previous_specialist_id ' || mine || ' OR replacement_specialist_id ' || mine || ' OR department_id ' || hod, NULL, NULL);
    PERFORM pg_temp.scope('group_sessions',
        'lead_staff_id ' || mine || ' OR department_id ' || hod || '
         OR department_name IN (SELECT d.name FROM public.departments d WHERE d.id ' || hod || ')',
        'lead_staff_id ' || mine, 'lead_staff_id ' || mine);
    PERFORM pg_temp.scope('scheduler_activities',
        'staff_id ' || mine || ' OR department_id ' || hod,
        'staff_id ' || mine || ' OR department_id ' || hod,
        'staff_id ' || mine || ' OR department_id ' || hod,
        'staff_id ' || mine || ' OR department_id ' || hod);
    PERFORM pg_temp.scope('programmes',
        'created_by_staff_id ' || mine || ' OR department_id ' || hod || '
         OR (athlete_id, department_id) IN (SELECT a.registration_id, a.department_id FROM public.app_my_appointments() a)',
        NULL, NULL);
    PERFORM pg_temp.scope('patient_packages', 'registration_id ' || pats || ' OR athlete_id ' || pats, NULL, NULL);
    PERFORM pg_temp.scope('transfers', 'athlete_id ' || pats, NULL, NULL);

    -- Clinical reports ---------------------------------------------------------
    PERFORM pg_temp.scope('snc_session_reports', format(can_read, 'snc'),
        format(can_add, 'snc', format(same_rec, 'snc_session_reports')), 'specialist_id ' || mine);
    PERFORM pg_temp.scope('biomech_cases', format(can_read, 'biomech'),
        format(can_add, 'biomech', format(same_rec, 'biomech_cases')), 'specialist_id ' || mine);
    PERFORM pg_temp.scope('psychology_session_reports', format(can_read, 'psych'),
        format(can_add, 'psych', ''), 'specialist_id ' || mine);
    PERFORM pg_temp.scope('nutrition_session_reports', format(can_read, 'nutrition'),
        format(can_add, 'nutrition', ''), 'specialist_id ' || mine);
    PERFORM pg_temp.scope('physio_session_reports',
        'specialist_id ' || mine || '
         OR department_id ' || hod || '
         OR (department_id IS NULL AND ''physio'' IN (SELECT public.app_department_kind(h.id) FROM public.app_my_hod_department_ids() h(id)))
         OR EXISTS (SELECT 1 FROM public.app_my_physio_cases() c WHERE c.case_id = physio_session_reports.case_id
                    AND (physio_session_reports.created_at AT TIME ZONE ''Asia/Kolkata'')::date <= c.last_date)',
        'specialist_id ' || mine || ' AND (public.app_can_write_report(''physio'', public.app_physio_case_patient(case_id))
         OR public.app_is_same_record(''physio_session_reports'', client_key, public.app_physio_case_patient(case_id), specialist_id))',
        'specialist_id ' || mine);
    -- The case (phase, discharge) is continued by whoever treats the patient now
    PERFORM pg_temp.scope('physio_cases',
        'specialist_id ' || mine || '
         OR ''physio'' IN (SELECT public.app_department_kind(h.id) FROM public.app_my_hod_department_ids() h(id))
         OR athlete_id IN (SELECT a.registration_id FROM public.app_my_appointments() a WHERE a.kind = ''physio'')',
        '(specialist_id ' || mine || ' AND public.app_can_write_report(''physio'', athlete_id))
         OR (public.app_is_same_record(''physio_cases'', client_key, athlete_id, specialist_id)
             AND (specialist_id ' || mine || ' OR public.app_can_write_report(''physio'', athlete_id)))',
        'specialist_id ' || mine || ' OR public.app_can_write_report(''physio'', athlete_id)');
    -- Biomechanics details follow their case, whose own rule is applied inside the sub-select
    PERFORM pg_temp.scope(t,
        'case_id IN (SELECT c.id FROM public.biomech_cases c)',
        'case_id IN (SELECT c.id FROM public.biomech_cases c WHERE c.specialist_id ' || mine || ')',
        'case_id IN (SELECT c.id FROM public.biomech_cases c WHERE c.specialist_id ' || mine || ')',
        'case_id IN (SELECT c.id FROM public.biomech_cases c WHERE c.specialist_id ' || mine || ')')
    FROM unnest(ARRAY['biomech_session_data', 'biomech_case_analysis', 'biomech_reports', 'biomech_followup_flags']) t;
    PERFORM pg_temp.scope('nutrition_dietary_recalls',
        'specialist_id ' || mine || '
         OR ''nutrition'' IN (SELECT public.app_department_kind(h.id) FROM public.app_my_hod_department_ids() h(id))
         OR registration_id IN (SELECT a.registration_id FROM public.app_my_appointments() a WHERE a.kind = ''nutrition'')',
        'specialist_id ' || mine || ' AND public.app_can_write_report(''nutrition'', registration_id)',
        'specialist_id ' || mine);
    PERFORM pg_temp.scope('counselling_notes',
        'counsellor_staff_id ' || mine || ' OR refer_to_department_id ' || hod,
        'counsellor_staff_id ' || mine || ' AND registration_id IN
            (SELECT r.id FROM public.registrations r WHERE r.counsellor_staff_id ' || mine || ')',
        'counsellor_staff_id ' || mine);
    PERFORM pg_temp.scope('assessment_reports',
        'specialist_id ' || mine || ' OR actual_author_id ' || mine || ' OR department_id ' || hod || '
         OR EXISTS (SELECT 1 FROM public.app_my_appointments() a
                    WHERE a.registration_id = athlete_id AND a.department_id = assessment_reports.department_id
                      AND (created_at AT TIME ZONE ''Asia/Kolkata'')::date <= a.last_date)',
        'specialist_id ' || mine || ' AND actual_author_id ' || mine || ' AND (athlete_id, department_id) IN
            (SELECT a.registration_id, a.department_id FROM public.app_my_appointments() a)',
        'specialist_id ' || mine || ' AND actual_author_id ' || mine);

    -- Permissions: a specialist can ask, never grant -----------------------------
    PERFORM pg_temp.scope('report_edit_requests', 'requester_staff_id ' || mine,
        'requester_staff_id ' || mine || ' AND status = ''Pending'' AND reviewed_by IS NULL', NULL);
    -- Older request list, used by IT and Admin only
    PERFORM pg_temp.scope('report_unlock_requests', NULL, NULL, NULL);
    PERFORM pg_temp.scope('report_access_grants', 'granted_to_specialist_id ' || mine || ' OR department_id ' || hod, NULL, NULL);
    PERFORM pg_temp.scope('specialist_departments', 'TRUE', NULL, NULL);
    PERFORM pg_temp.scope('user_department_mapping', 'TRUE', NULL, NULL);
    PERFORM pg_temp.scope('staff', 'TRUE', NULL, NULL);

    -- Attendance decides who can be booked today: only your own, a HOD can see the team's
    PERFORM pg_temp.scope(t,
        'user_id::text = auth.uid()::text OR (user_id IS NULL AND staff_id ' || mine || ') OR staff_id ' || team,
        'user_id::text = auth.uid()::text', 'user_id::text = auth.uid()::text', 'user_id::text = auth.uid()::text')
    FROM unnest(ARRAY['staff_attendance', 'leave_requests']) t;

    -- Money --------------------------------------------------------------------
    PERFORM pg_temp.scope(t, NULL, NULL, NULL)
    FROM unnest(ARRAY['invoices', 'invoice_lines', 'expenditures']) t;
END $scope$;

-- -----------------------------------------------------------------------------
-- 5. Audit trail
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_write_audit(
    p_action TEXT, p_type TEXT, p_id TEXT, p_old JSONB, p_new JSONB, p_reason TEXT DEFAULT NULL)
RETURNS VOID LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
    INSERT INTO public.audit_logs (actor_id, actor_name, actor_role, action_type, affected_record_type,
                                   affected_record_id, previous_value, new_value, reason)
    SELECT p.id, LEFT(COALESCE(p.full_name, p.email, 'System'), 150), LEFT(COALESCE(p.role::text, 'System'), 60),
           p_action, p_type, p_id, p_old, p_new, p_reason
    FROM (SELECT 1) one LEFT JOIN public.profiles p ON p.id = auth.uid()
$$;

-- Every assignment change, whichever screen, API or script made it
CREATE OR REPLACE FUNCTION public.app_audit_session_assignment()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    was JSONB;
    now_is JSONB := jsonb_build_object('patient_id', NEW.registration_id, 'specialist_id', NEW.staff_id,
        'department_id', NEW.department_id, 'date', NEW.scheduled_date, 'time', NEW.scheduled_time, 'status', NEW.status);
BEGIN
    IF TG_OP = 'INSERT' THEN
        PERFORM public.app_write_audit('appointment_assigned', 'session_allocations', NEW.id::text, NULL, now_is);
        RETURN NULL;
    END IF;
    was := jsonb_build_object('patient_id', OLD.registration_id, 'specialist_id', OLD.staff_id,
        'department_id', OLD.department_id, 'date', OLD.scheduled_date, 'time', OLD.scheduled_time, 'status', OLD.status);
    IF was IS DISTINCT FROM now_is THEN
        PERFORM public.app_write_audit(
            CASE WHEN NEW.staff_id IS DISTINCT FROM OLD.staff_id OR NEW.department_id IS DISTINCT FROM OLD.department_id
                      OR NEW.registration_id IS DISTINCT FROM OLD.registration_id
                 THEN 'appointment_assignment_changed' ELSE 'appointment_updated' END,
            'session_allocations', NEW.id::text, was, now_is, NEW.reassignment_reason);
    END IF;
    RETURN NULL;
END $$;
DROP TRIGGER IF EXISTS trg_audit_session_assignment ON public.session_allocations;
CREATE TRIGGER trg_audit_session_assignment AFTER INSERT OR UPDATE ON public.session_allocations
    FOR EACH ROW EXECUTE FUNCTION public.app_audit_session_assignment();

-- Called by the server before a patient's clinical file is opened: checks, records, answers yes or no.
CREATE OR REPLACE FUNCTION public.app_open_patient_record(p_registration_id INT, p_kind TEXT DEFAULT NULL)
RETURNS BOOLEAN LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = public AS $$
DECLARE ok BOOLEAN;
BEGIN
    IF auth.uid() IS NULL THEN RETURN FALSE; END IF;
    ok := COALESCE(public.app_can_access_patient(p_registration_id), FALSE);
    PERFORM public.app_write_audit(CASE WHEN ok THEN 'patient_record_opened' ELSE 'patient_record_denied' END,
        'registrations', COALESCE(p_registration_id::text, '-'), NULL, jsonb_build_object('department_kind', LEFT(p_kind, 40)));
    RETURN ok;
END $$;

-- -----------------------------------------------------------------------------
-- 6. Who may call the helpers. The policies and triggers need the read-only ones; nobody calls the audit writer.
-- -----------------------------------------------------------------------------
DO $$
DECLARE f TEXT;
BEGIN
    FOREACH f IN ARRAY ARRAY[
        'app_is_scoped_specialist()', 'app_department_kind(int)', 'app_my_department_ids()', 'app_my_hod_department_ids()',
        'app_my_team_staff_ids()', 'app_my_appointments()', 'app_my_physio_cases()', 'app_physio_case_patient(int)',
        'app_visible_patient_ids()', 'app_can_access_patient(int)', 'app_can_write_report(text,int)',
        'app_is_same_record(text,text,int,int)', 'app_open_patient_record(int,text)'] LOOP
        EXECUTE format('REVOKE ALL ON FUNCTION public.%s FROM PUBLIC, anon', f);
        EXECUTE format('GRANT EXECUTE ON FUNCTION public.%s TO authenticated, service_role', f);
    END LOOP;
    FOREACH f IN ARRAY ARRAY['app_write_audit(text,text,text,jsonb,jsonb,text)', 'app_guard_session_changes()',
        'app_guard_registration_changes()', 'app_guard_report_links()', 'app_guard_physio_case()',
        'app_guard_appointment_request()', 'app_audit_session_assignment()'] LOOP
        EXECUTE format('REVOKE ALL ON FUNCTION public.%s FROM PUBLIC, anon, authenticated', f);
    END LOOP;
END $$;

COMMIT;

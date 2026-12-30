-- Report versions, edit approval by IT Support, and who may read reports. Safe to run more than once.
-- Needs 20261224000100 (specialist access) and 20261226000200 (change history). Changes no report text.
--   * A draft can be changed freely by its author. The final save makes Version 1 and locks the report.
--   * To change a locked report its author asks with a reason. IT Support approves or declines.
--     An approval allows one save within 24 hours, which makes the next version. Every version is kept.
--   * Only the specialist who wrote a report can change it. IT Support cannot change or read it.
--   * Readers: specialists (their own rules of 20261224000100), Centre Head and Director. Patients keep their own.
--   * Reports finished before this file became Version 1 as they are now.
-- The same rules for the screens: src/lib/reportEditAccess.ts
-- To undo: supabase/rollback/20261229000100_report_versions_down.sql
BEGIN;

-- -----------------------------------------------------------------------------
-- 1. Columns and the versions table
-- -----------------------------------------------------------------------------
ALTER TABLE public.physio_session_reports     ADD COLUMN IF NOT EXISTS version_number INT NOT NULL DEFAULT 0;
ALTER TABLE public.snc_session_reports        ADD COLUMN IF NOT EXISTS version_number INT NOT NULL DEFAULT 0;
ALTER TABLE public.biomech_cases              ADD COLUMN IF NOT EXISTS version_number INT NOT NULL DEFAULT 0;
ALTER TABLE public.psychology_session_reports ADD COLUMN IF NOT EXISTS version_number INT NOT NULL DEFAULT 0;
ALTER TABLE public.nutrition_session_reports  ADD COLUMN IF NOT EXISTS version_number INT NOT NULL DEFAULT 0;
-- These two had no draft before, so every saved one is a finished report
ALTER TABLE public.psychology_session_reports ADD COLUMN IF NOT EXISTS is_final BOOLEAN NOT NULL DEFAULT TRUE;
ALTER TABLE public.nutrition_session_reports  ADD COLUMN IF NOT EXISTS is_final BOOLEAN NOT NULL DEFAULT TRUE;

CREATE TABLE IF NOT EXISTS public.report_versions (
    id BIGSERIAL PRIMARY KEY,
    report_table TEXT NOT NULL,
    report_id INT NOT NULL,
    report_key TEXT NOT NULL,          -- the report's id in the app
    version_number INT NOT NULL,
    content JSONB NOT NULL,            -- the whole row as it was saved
    saved_by_name VARCHAR(150),
    saved_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    reason TEXT,
    approved_by_name VARCHAR(150),
    UNIQUE (report_table, report_id, version_number)
);
CREATE INDEX IF NOT EXISTS idx_report_versions_key ON public.report_versions(report_table, report_key);

ALTER TABLE public.report_edit_requests
    ADD COLUMN IF NOT EXISTS report_key TEXT,
    ADD COLUMN IF NOT EXISTS department VARCHAR(150),
    ADD COLUMN IF NOT EXISTS athlete_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS athlete_uid VARCHAR(60),
    ADD COLUMN IF NOT EXISTS report_date DATE,
    ADD COLUMN IF NOT EXISTS decline_reason TEXT,
    ADD COLUMN IF NOT EXISTS expires_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS used_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS used_version INT;
CREATE UNIQUE INDEX IF NOT EXISTS idx_report_edit_one_pending ON public.report_edit_requests(context_type, context_id)
    WHERE status = 'Pending' AND report_key IS NOT NULL;

-- -----------------------------------------------------------------------------
-- 2. Helpers
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_report_table(p_context TEXT)
RETURNS TEXT LANGUAGE sql IMMUTABLE AS $$
    SELECT CASE p_context
        WHEN 'physio_report' THEN 'physio_session_reports' WHEN 'snc_report' THEN 'snc_session_reports'
        WHEN 'biomech_case' THEN 'biomech_cases' WHEN 'psychology_report' THEN 'psychology_session_reports'
        WHEN 'nutrition_report' THEN 'nutrition_session_reports' END
$$;

-- Same rule as isReportFinal in src/lib/reportEditAccess.ts
CREATE OR REPLACE FUNCTION public.app_report_is_final(p_table TEXT, p_row JSONB)
RETURNS BOOLEAN LANGUAGE sql IMMUTABLE AS $$
    SELECT CASE p_table
        WHEN 'physio_session_reports' THEN COALESCE(p_row #>> '{record_payload,workflow_status}', 'Finalized') <> 'Draft'
        WHEN 'snc_session_reports' THEN COALESCE(p_row #>> '{record_payload,is_completed}', p_row ->> 'is_completed', 'true') = 'true'
        WHEN 'biomech_cases' THEN COALESCE(p_row #>> '{record_payload,status}', p_row ->> 'status', '') = 'Completed'
        ELSE COALESCE((p_row ->> 'is_final')::BOOLEAN, TRUE) END
$$;

-- What counts as the report. Saving the same report again changes nothing and needs no approval.
CREATE OR REPLACE FUNCTION public.app_report_content(p_row JSONB)
RETURNS JSONB LANGUAGE sql IMMUTABLE AS $$
    SELECT CASE WHEN jsonb_typeof(p_row -> 'record_payload') = 'object'
                THEN jsonb_set(r, '{record_payload}', (p_row -> 'record_payload') - skip) ELSE r END
    FROM (SELECT p_row - s AS r, s AS skip
          FROM (SELECT ARRAY['version_number', 'created_at', 'updated_at', 'specialist_free_edit_used', 'workflow_action'] AS s) a) b
$$;

CREATE OR REPLACE FUNCTION public.app_report_patient(p_table TEXT, p_row JSONB)
RETURNS INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT CASE WHEN p_table = 'physio_session_reports' THEN public.app_physio_case_patient((p_row ->> 'case_id')::INT)
                ELSE (p_row ->> 'athlete_id')::INT END
$$;

CREATE OR REPLACE FUNCTION public.app_can_read_reports()
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT NOT public.app_is_staff()                    -- patients: their own rule
        OR public.app_is_scoped_specialist()            -- specialists: the rules of 20261224000100
        OR public.app_has_role('Centre Head', 'Director')
$$;

-- -----------------------------------------------------------------------------
-- 3. The lock
-- -----------------------------------------------------------------------------
-- Named trg_zz_report_lock so it runs after the record sync and the author/patient check.
CREATE OR REPLACE FUNCTION public.app_guard_report_lock()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    grant_id INT;
    context TEXT := TG_ARGV[0];
BEGIN
    -- The server and the SQL editor have no signed-in person; depth > 1 is a linked record being removed
    IF TG_OP = 'DELETE' THEN
        IF auth.uid() IS NULL THEN RETURN OLD; END IF;
        IF public.app_report_is_final(TG_TABLE_NAME, to_jsonb(OLD)) THEN
            RAISE EXCEPTION 'A finished report cannot be deleted.' USING ERRCODE = '42501';
        END IF;
        IF pg_trigger_depth() = 1 AND NOT COALESCE(OLD.specialist_id IN (SELECT public.app_my_staff_ids()), FALSE) THEN
            RAISE EXCEPTION 'Only the specialist who wrote this report can delete the draft.' USING ERRCODE = '42501';
        END IF;
        RETURN OLD;
    END IF;

    IF auth.uid() IS NOT NULL AND pg_trigger_depth() = 1 AND NOT (public.app_is_scoped_specialist()
            AND COALESCE((CASE WHEN TG_OP = 'INSERT' THEN NEW.specialist_id ELSE OLD.specialist_id END) IN (SELECT public.app_my_staff_ids()), FALSE)) THEN
        RAISE EXCEPTION 'Only the specialist who wrote this report can change it.' USING ERRCODE = '42501';
    END IF;

    IF TG_OP = 'INSERT' THEN
        NEW.version_number := CASE WHEN public.app_report_is_final(TG_TABLE_NAME, to_jsonb(NEW)) THEN 1 ELSE 0 END;
        RETURN NEW;
    END IF;

    NEW.version_number := OLD.version_number;
    NEW.created_at := OLD.created_at;
    IF pg_trigger_depth() > 1 OR public.app_report_content(to_jsonb(NEW)) IS NOT DISTINCT FROM public.app_report_content(to_jsonb(OLD)) THEN
        RETURN NEW;
    END IF;
    IF NOT public.app_report_is_final(TG_TABLE_NAME, to_jsonb(OLD)) THEN
        IF public.app_report_is_final(TG_TABLE_NAME, to_jsonb(NEW)) THEN NEW.version_number := 1; END IF;
        RETURN NEW;
    END IF;

    -- A finished report
    IF auth.uid() IS NOT NULL THEN
        IF NOT public.app_report_is_final(TG_TABLE_NAME, to_jsonb(NEW)) THEN
            RAISE EXCEPTION 'A finished report cannot become a draft again.' USING ERRCODE = '42501';
        END IF;
        SELECT q.id INTO grant_id FROM public.report_edit_requests q
         WHERE q.context_type = context AND q.context_id = OLD.id AND q.status = 'Granted' AND q.used_at IS NULL
           AND q.expires_at > NOW() AND q.requester_staff_id IN (SELECT public.app_my_staff_ids())
         ORDER BY q.id DESC LIMIT 1 FOR UPDATE;
        IF grant_id IS NULL THEN
            RAISE EXCEPTION 'This report is locked. Ask IT Support for edit access. An approval allows one save within 24 hours.' USING ERRCODE = '42501';
        END IF;
    END IF;
    NEW.version_number := GREATEST(OLD.version_number, 1) + 1;
    UPDATE public.report_edit_requests SET status = 'Used', used_at = NOW(), used_version = NEW.version_number WHERE id = grant_id;
    RETURN NEW;
END $$;

CREATE OR REPLACE FUNCTION public.app_keep_report_version()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    q RECORD;
    n JSONB := to_jsonb(NEW);
BEGIN
    IF NEW.version_number = 0 THEN RETURN NULL; END IF;
    IF TG_OP = 'UPDATE' AND NEW.version_number = OLD.version_number THEN RETURN NULL; END IF;
    SELECT r.description, r.reviewed_by INTO q FROM public.report_edit_requests r
     WHERE r.context_type = TG_ARGV[0] AND r.context_id = NEW.id AND r.used_version = NEW.version_number ORDER BY r.id DESC LIMIT 1;
    INSERT INTO public.report_versions (report_table, report_id, report_key, version_number, content, saved_by_name, reason, approved_by_name)
    VALUES (TG_TABLE_NAME, NEW.id, COALESCE(n ->> 'client_key', NEW.id::TEXT), NEW.version_number, n,
            COALESCE((SELECT LEFT(COALESCE(p.full_name, p.email), 150) FROM public.profiles p WHERE p.id = auth.uid()), 'System'),
            q.description, q.reviewed_by);
    PERFORM public.app_note_appointment_change('report_version_saved', TG_TABLE_NAME::TEXT, NEW.id, NULL,
        jsonb_build_object('version', NEW.version_number, 'approved_by', q.reviewed_by), q.description);
    RETURN NULL;
END $$;

DO $$
DECLARE t RECORD;
BEGIN
    FOR t IN SELECT * FROM (VALUES ('physio_session_reports', 'physio_report'), ('snc_session_reports', 'snc_report'),
        ('biomech_cases', 'biomech_case'), ('psychology_session_reports', 'psychology_report'),
        ('nutrition_session_reports', 'nutrition_report')) v(tbl, context) LOOP
        EXECUTE format('DROP TRIGGER IF EXISTS trg_zz_report_lock ON public.%I', t.tbl);
        EXECUTE format('DROP TRIGGER IF EXISTS trg_report_versions ON public.%I', t.tbl);
        -- Reports finished before today: Version 1 as they are now
        EXECUTE format('UPDATE public.%I r SET version_number = 1 WHERE version_number = 0 AND public.app_report_is_final(%L, to_jsonb(r))', t.tbl, t.tbl);
        EXECUTE format('INSERT INTO public.report_versions (report_table, report_id, report_key, version_number, content, saved_by_name, saved_at, reason)
            SELECT %L, r.id, COALESCE(to_jsonb(r) ->> ''client_key'', r.id::TEXT), 1, to_jsonb(r),
                   (SELECT LEFT(s.full_name, 150) FROM public.staff s WHERE s.id = r.specialist_id), COALESCE(r.created_at, NOW()), ''Saved before versions were kept''
            FROM public.%I r WHERE r.version_number = 1
            ON CONFLICT (report_table, report_id, version_number) DO NOTHING', t.tbl, t.tbl);
        EXECUTE format('CREATE TRIGGER trg_zz_report_lock BEFORE INSERT OR UPDATE OR DELETE ON public.%I
                        FOR EACH ROW EXECUTE FUNCTION public.app_guard_report_lock(%L)', t.tbl, t.context);
        EXECUTE format('CREATE TRIGGER trg_report_versions AFTER INSERT OR UPDATE ON public.%I
                        FOR EACH ROW EXECUTE FUNCTION public.app_keep_report_version(%L)', t.tbl, t.context);
    END LOOP;
END $$;

-- -----------------------------------------------------------------------------
-- 4. Asking and approving
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_request_report_edit(p_context TEXT, p_report_key TEXT, p_reason TEXT)
RETURNS INT LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    tbl TEXT := public.app_report_table(p_context);
    r JSONB;
    why TEXT := TRIM(COALESCE(p_reason, ''));
    patient RECORD;
    dept TEXT;
    me RECORD;
    new_id INT;
BEGIN
    IF tbl IS NULL THEN RAISE EXCEPTION 'Unknown report type.'; END IF;
    EXECUTE format('SELECT to_jsonb(x) FROM public.%I x WHERE COALESCE(to_jsonb(x) ->> ''client_key'', x.id::TEXT) = $1', tbl) INTO r USING p_report_key;
    IF r IS NULL OR NOT public.app_is_scoped_specialist()
       OR NOT COALESCE((r ->> 'specialist_id')::INT IN (SELECT public.app_my_staff_ids()), FALSE) THEN
        RAISE EXCEPTION 'You can ask to edit only a report you wrote.' USING ERRCODE = '42501';
    END IF;
    IF LENGTH(why) < 5 THEN RAISE EXCEPTION 'Write why the report must be changed.'; END IF;
    IF NOT public.app_report_is_final(tbl, r) THEN RAISE EXCEPTION 'This report is still a draft. You can change it without asking.'; END IF;
    IF EXISTS (SELECT 1 FROM public.report_edit_requests q WHERE q.context_type = p_context AND q.context_id = (r ->> 'id')::INT
               AND q.report_key IS NOT NULL AND (q.status = 'Pending' OR (q.status = 'Granted' AND q.expires_at > NOW()))) THEN
        RAISE EXCEPTION 'There is already an open request for this report.';
    END IF;

    SELECT g.full_name, g.athlete_uid INTO patient FROM public.registrations g WHERE g.id = public.app_report_patient(tbl, r);
    SELECT d.name INTO dept FROM public.departments d WHERE d.id = (r ->> 'department_id')::INT;
    SELECT s.id, s.full_name INTO me FROM public.staff s WHERE s.id = (r ->> 'specialist_id')::INT;
    INSERT INTO public.report_edit_requests (context_type, context_id, report_key, requester_staff_id, requester_name, department,
        athlete_name, athlete_uid, report_date, subject, description, status)
    VALUES (p_context, (r ->> 'id')::INT, p_report_key, me.id, LEFT(me.full_name, 150), LEFT(dept, 150), LEFT(patient.full_name, 150),
        LEFT(patient.athlete_uid, 60), LEFT(COALESCE(r ->> 'session_date', r ->> 'report_date', r ->> 'test_date', r ->> 'created_at'), 10)::DATE,
        'Report edit request', LEFT(why, 1000), 'Pending')
    RETURNING id INTO new_id;
    INSERT INTO public.system_notifications (recipient_user_id, title, message, notification_type, metadata)
    SELECT p.id, 'Report edit request', COALESCE(me.full_name, 'A specialist') || ' asks to edit a report. Open Requests to review it.',
           'report_edit_request', jsonb_build_object('request_id', new_id)
      FROM public.profiles p WHERE p.role::TEXT = 'IT Support';
    PERFORM public.app_note_appointment_change('report_edit_requested', tbl, (r ->> 'id')::INT, NULL, jsonb_build_object('request_id', new_id), why);
    RETURN new_id;
END $$;

CREATE OR REPLACE FUNCTION public.app_review_report_edit(p_request_id INT, p_approve BOOLEAN, p_note TEXT DEFAULT NULL)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    q public.report_edit_requests%ROWTYPE;
    note TEXT := NULLIF(TRIM(COALESCE(p_note, '')), '');
    yes BOOLEAN := COALESCE(p_approve, FALSE);
BEGIN
    IF NOT public.app_has_role('IT Support') THEN
        RAISE EXCEPTION 'Only IT Support can approve or decline report edits.' USING ERRCODE = '42501';
    END IF;
    SELECT * INTO q FROM public.report_edit_requests WHERE id = p_request_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'This request was not found.'; END IF;
    IF q.status <> 'Pending' THEN RAISE EXCEPTION 'This request was already answered.'; END IF;
    IF q.requester_staff_id IN (SELECT public.app_my_staff_ids()) THEN
        RAISE EXCEPTION 'You cannot answer your own request.' USING ERRCODE = '42501';
    END IF;
    IF yes AND q.report_key IS NULL THEN RAISE EXCEPTION 'This is an old request. Ask the specialist to send it again.'; END IF;
    IF NOT yes AND LENGTH(COALESCE(note, '')) < 3 THEN RAISE EXCEPTION 'Write why the request is declined.'; END IF;

    UPDATE public.report_edit_requests
       SET status = CASE WHEN yes THEN 'Granted' ELSE 'Rejected' END, reviewed_at = NOW(),
           reviewed_by = (SELECT LEFT(COALESCE(p.full_name, p.email), 150) FROM public.profiles p WHERE p.id = auth.uid()),
           expires_at = CASE WHEN yes THEN NOW() + INTERVAL '24 hours' END,
           decline_reason = CASE WHEN yes THEN NULL ELSE note END
     WHERE id = q.id;
    PERFORM public.app_tell_specialist(q.requester_staff_id, CASE WHEN yes THEN 'Report edit approved' ELSE 'Report edit declined' END,
        'Report of ' || COALESCE(q.athlete_name, 'your patient') || CASE WHEN yes
            THEN ': you can save it once, until ' || TO_CHAR((NOW() + INTERVAL '24 hours') AT TIME ZONE 'Asia/Kolkata', 'DD Mon HH12:MI AM') || '.'
            ELSE ': ' || note END, 'report_edit_reviewed', NULL);
    PERFORM public.app_note_appointment_change(CASE WHEN yes THEN 'report_edit_approved' ELSE 'report_edit_declined' END,
        COALESCE(public.app_report_table(q.context_type), 'report_edit_requests'), q.context_id, NULL, jsonb_build_object('request_id', q.id), COALESCE(note, q.description));
END $$;

-- The scheduler shows who wrote a report for an appointment, never what it says
CREATE OR REPLACE FUNCTION public.app_report_authors()
RETURNS TABLE (appointment_id INT, registration_id INT, report_date DATE, specialist_name TEXT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT x.appointment_id, x.patient, x.written, s.full_name::TEXT
    FROM (
        SELECT r.session_allocation_id AS appointment_id, c.athlete_id AS patient, (r.created_at AT TIME ZONE 'Asia/Kolkata')::DATE AS written, r.specialist_id
          FROM public.physio_session_reports r LEFT JOIN public.physio_cases c ON c.id = r.case_id
        UNION ALL SELECT r.appointment_id, r.athlete_id, (r.created_at AT TIME ZONE 'Asia/Kolkata')::DATE, r.specialist_id FROM public.snc_session_reports r
        UNION ALL SELECT r.appointment_id, r.athlete_id, (r.created_at AT TIME ZONE 'Asia/Kolkata')::DATE, r.specialist_id FROM public.psychology_session_reports r
        UNION ALL SELECT r.appointment_id, r.athlete_id, (r.created_at AT TIME ZONE 'Asia/Kolkata')::DATE, r.specialist_id FROM public.nutrition_session_reports r
        -- Opening a patient already starts a case, so only a finished one counts
        UNION ALL SELECT r.appointment_id, r.athlete_id, (r.created_at AT TIME ZONE 'Asia/Kolkata')::DATE, r.specialist_id FROM public.biomech_cases r WHERE r.version_number > 0
    ) x JOIN public.staff s ON s.id = x.specialist_id
    WHERE public.app_is_staff()
      AND (NOT public.app_is_scoped_specialist() OR x.patient IN (SELECT public.app_visible_patient_ids()))
$$;

-- -----------------------------------------------------------------------------
-- 5. Row rules
-- -----------------------------------------------------------------------------
DO $$
DECLARE
    tbl TEXT;
    act TEXT;
BEGIN
    -- Reading
    FOREACH tbl IN ARRAY ARRAY['physio_cases', 'physio_session_reports', 'snc_session_reports', 'biomech_cases', 'biomech_session_data',
        'biomech_case_analysis', 'biomech_reports', 'biomech_followup_flags', 'psychology_session_reports', 'nutrition_session_reports',
        'nutrition_dietary_recalls', 'assessment_reports'] LOOP
        CONTINUE WHEN to_regclass('public.' || tbl) IS NULL;
        EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', tbl);
        EXECUTE format('DROP POLICY IF EXISTS report_readers ON public.%I', tbl);
        -- A patient sees a finished report only, never a draft
        EXECUTE format('CREATE POLICY report_readers ON public.%I AS RESTRICTIVE FOR SELECT TO authenticated USING ((SELECT public.app_can_read_reports())%s)', tbl,
            CASE WHEN tbl IN ('physio_session_reports', 'snc_session_reports', 'biomech_cases', 'psychology_session_reports', 'nutrition_session_reports')
                 THEN ' AND (version_number > 0 OR (SELECT public.app_is_staff()))' ELSE '' END);
        -- Changing: specialists only, within their own rules
        FOREACH act IN ARRAY ARRAY['INSERT', 'UPDATE', 'DELETE'] LOOP
            EXECUTE format('DROP POLICY IF EXISTS report_writers_%s ON public.%I', LOWER(act), tbl);
            EXECUTE format('CREATE POLICY report_writers_%s ON public.%I AS RESTRICTIVE FOR %s TO authenticated %s ((SELECT public.app_is_scoped_specialist()))',
                LOWER(act), tbl, act, CASE WHEN act = 'INSERT' THEN 'WITH CHECK' ELSE 'USING' END);
        END LOOP;
    END LOOP;

    -- Requests: written only by the two functions above
    FOREACH act IN ARRAY ARRAY['INSERT', 'UPDATE', 'DELETE'] LOOP
        EXECUTE format('DROP POLICY IF EXISTS functions_only_%s ON public.report_edit_requests', LOWER(act));
        EXECUTE format('CREATE POLICY functions_only_%s ON public.report_edit_requests AS RESTRICTIVE FOR %s TO authenticated %s (FALSE)',
            LOWER(act), act, CASE WHEN act = 'INSERT' THEN 'WITH CHECK' ELSE 'USING' END);
    END LOOP;
END $$;

DROP POLICY IF EXISTS it_and_own ON public.report_edit_requests;
CREATE POLICY it_and_own ON public.report_edit_requests AS RESTRICTIVE FOR SELECT TO authenticated
    USING ((SELECT public.app_has_role('IT Support')) OR requester_staff_id IN (SELECT public.app_my_staff_ids()));

-- The author may remove an S&C draft; the lock refuses it for a finished report
DROP POLICY IF EXISTS specialist_scope_delete ON public.snc_session_reports;
CREATE POLICY specialist_scope_delete ON public.snc_session_reports AS RESTRICTIVE FOR DELETE TO authenticated
    USING ((NOT (SELECT public.app_is_scoped_specialist())) OR specialist_id IN (SELECT public.app_my_staff_ids()));

-- A version can be read by whoever can read the report now
ALTER TABLE public.report_versions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS read_with_report ON public.report_versions;
CREATE POLICY read_with_report ON public.report_versions FOR SELECT TO authenticated USING (
    (SELECT public.app_is_staff()) AND CASE report_table
        WHEN 'physio_session_reports' THEN EXISTS (SELECT 1 FROM public.physio_session_reports r WHERE r.id = report_id)
        WHEN 'snc_session_reports' THEN EXISTS (SELECT 1 FROM public.snc_session_reports r WHERE r.id = report_id)
        WHEN 'biomech_cases' THEN EXISTS (SELECT 1 FROM public.biomech_cases r WHERE r.id = report_id)
        WHEN 'psychology_session_reports' THEN EXISTS (SELECT 1 FROM public.psychology_session_reports r WHERE r.id = report_id)
        WHEN 'nutrition_session_reports' THEN EXISTS (SELECT 1 FROM public.nutrition_session_reports r WHERE r.id = report_id)
        ELSE FALSE END);
REVOKE ALL ON public.report_versions FROM anon, authenticated;
GRANT SELECT ON public.report_versions TO authenticated;

REVOKE ALL ON FUNCTION public.app_report_patient(TEXT, JSONB), public.app_can_read_reports(), public.app_guard_report_lock(),
    public.app_keep_report_version(), public.app_request_report_edit(TEXT, TEXT, TEXT), public.app_review_report_edit(INT, BOOLEAN, TEXT),
    public.app_report_authors() FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.app_can_read_reports(), public.app_request_report_edit(TEXT, TEXT, TEXT),
    public.app_review_report_edit(INT, BOOLEAN, TEXT), public.app_report_authors() TO authenticated;

NOTIFY pgrst, 'reload schema';
COMMIT;

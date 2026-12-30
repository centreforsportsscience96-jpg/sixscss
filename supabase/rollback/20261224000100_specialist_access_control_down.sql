-- Undo 20261224000100_specialist_access_control.sql: specialists go back to seeing every patient.
-- No data is removed. audit_logs entries, indexes and the staff-to-login links stay.
BEGIN;

DO $$
DECLARE p RECORD;
BEGIN
    FOR p IN SELECT tablename, policyname FROM pg_policies
             WHERE schemaname = 'public' AND policyname LIKE 'specialist\_scope\_%' LOOP
        EXECUTE format('DROP POLICY %I ON public.%I', p.policyname, p.tablename);
    END LOOP;
    FOR p IN SELECT tgrelid::regclass AS tbl, tgname FROM pg_trigger
             WHERE NOT tgisinternal AND (tgname LIKE 'trg\_zz\_guard\_%' OR tgname = 'trg_audit_session_assignment') LOOP
        EXECUTE format('DROP TRIGGER %I ON %s', p.tgname, p.tbl);
    END LOOP;
END $$;

DROP FUNCTION IF EXISTS public.app_open_patient_record(INT, TEXT);
DROP FUNCTION IF EXISTS public.app_audit_session_assignment();
DROP FUNCTION IF EXISTS public.app_write_audit(TEXT, TEXT, TEXT, JSONB, JSONB, TEXT);
DROP FUNCTION IF EXISTS public.app_guard_appointment_request();
DROP FUNCTION IF EXISTS public.app_guard_physio_case();
DROP FUNCTION IF EXISTS public.app_guard_report_links();
DROP FUNCTION IF EXISTS public.app_guard_registration_changes();
DROP FUNCTION IF EXISTS public.app_guard_session_changes();
DROP FUNCTION IF EXISTS public.app_is_same_record(TEXT, TEXT, INT, INT);
DROP FUNCTION IF EXISTS public.app_can_write_report(TEXT, INT);
DROP FUNCTION IF EXISTS public.app_can_access_patient(INT);
DROP FUNCTION IF EXISTS public.app_visible_patient_ids();
DROP FUNCTION IF EXISTS public.app_physio_case_patient(INT);
DROP FUNCTION IF EXISTS public.app_my_physio_cases();
DROP FUNCTION IF EXISTS public.app_my_appointments();
DROP FUNCTION IF EXISTS public.app_my_team_staff_ids();
DROP FUNCTION IF EXISTS public.app_my_hod_department_ids();
DROP FUNCTION IF EXISTS public.app_my_department_ids();
DROP FUNCTION IF EXISTS public.app_department_kind(INT);
DROP FUNCTION IF EXISTS public.app_is_scoped_specialist();

COMMIT;

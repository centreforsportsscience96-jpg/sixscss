-- Undo 20261229000100_report_versions.sql. Reports, saved versions and requests are kept; the lock and the reading rule go.
BEGIN;
DO $$
DECLARE tbl TEXT; act TEXT;
BEGIN
    FOREACH tbl IN ARRAY ARRAY['physio_session_reports', 'snc_session_reports', 'biomech_cases', 'psychology_session_reports', 'nutrition_session_reports'] LOOP
        EXECUTE format('DROP TRIGGER IF EXISTS trg_zz_report_lock ON public.%I', tbl);
        EXECUTE format('DROP TRIGGER IF EXISTS trg_report_versions ON public.%I', tbl);
    END LOOP;
    FOREACH tbl IN ARRAY ARRAY['physio_cases', 'physio_session_reports', 'snc_session_reports', 'biomech_cases', 'biomech_session_data',
        'biomech_case_analysis', 'biomech_reports', 'biomech_followup_flags', 'psychology_session_reports', 'nutrition_session_reports',
        'nutrition_dietary_recalls', 'assessment_reports'] LOOP
        CONTINUE WHEN to_regclass('public.' || tbl) IS NULL;
        EXECUTE format('DROP POLICY IF EXISTS report_readers ON public.%I', tbl);
        FOREACH act IN ARRAY ARRAY['insert', 'update', 'delete'] LOOP
            EXECUTE format('DROP POLICY IF EXISTS report_writers_%s ON public.%I', act, tbl);
        END LOOP;
    END LOOP;
    FOREACH act IN ARRAY ARRAY['insert', 'update', 'delete'] LOOP
        EXECUTE format('DROP POLICY IF EXISTS functions_only_%s ON public.report_edit_requests', act);
    END LOOP;
END $$;
DROP POLICY IF EXISTS it_and_own ON public.report_edit_requests;
DROP FUNCTION IF EXISTS public.app_request_report_edit(TEXT, TEXT, TEXT);
DROP FUNCTION IF EXISTS public.app_review_report_edit(INT, BOOLEAN, TEXT);
DROP FUNCTION IF EXISTS public.app_report_authors();
DROP FUNCTION IF EXISTS public.app_can_read_reports();
DROP FUNCTION IF EXISTS public.app_guard_report_lock();
DROP FUNCTION IF EXISTS public.app_keep_report_version();
DROP FUNCTION IF EXISTS public.app_report_patient(TEXT, JSONB);
DROP FUNCTION IF EXISTS public.app_report_content(JSONB);
DROP FUNCTION IF EXISTS public.app_report_is_final(TEXT, JSONB);
DROP FUNCTION IF EXISTS public.app_report_table(TEXT);
NOTIFY pgrst, 'reload schema';
COMMIT;

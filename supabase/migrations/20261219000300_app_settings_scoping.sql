-- Scope public.app_settings by key family instead of one "any staff member may do anything" policy.
--
-- Legacy rules being preserved (legacy-php):
--   * Payroll managers (it_payroll.php, it_salary_management.php, it_payslip.php, ajax_payslip_admin.php,
--     ajax_staff_bank_details.php, export_it_salary.php) are the four named payroll accounts. The rebuilt app
--     additionally lets IT Support / Super Admin edit payroll (existing behaviour in payrollService.ts), kept so
--     current users are not locked out.
--   * Payroll viewers (admin_payroll.php, it_payslip.php $isAdminViewer): Admin / Front Desk equivalents,
--     Super Admin and Director, read-only.
--   * Staff "My Profile" extras (Aadhaar, PAN, bank details) belong to the staff member; payroll managers and the
--     IT console read them to build payslips.
--   * Public registration / joining forms need the IT-calibrated form schema without signing in.
--   * Interns need the attendance calendar and rules for their own attendance screen.
--
-- No data is changed by this migration; only policies and helper functions.

BEGIN;

CREATE OR REPLACE FUNCTION public.app_is_payroll_manager()
RETURNS boolean
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = public
AS $$
  SELECT EXISTS (
    SELECT 1
    FROM public.profiles p
    WHERE p.id = auth.uid()
      AND COALESCE(p.is_active, true)
      AND NOT COALESCE(p.is_suspended, false)
      AND (
        p.role IN ('IT Support', 'Super Admin')
        OR lower(COALESCE(p.email, '')) IN ('bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com')
        OR lower(COALESCE(p.username, '')) IN ('bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com')
      )
  );
$$;

CREATE OR REPLACE FUNCTION public.app_is_payroll_viewer()
RETURNS boolean
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = public
AS $$
  SELECT public.app_is_payroll_manager()
      OR public.app_has_role('Admin', 'Front Desk', 'Frontdesk', 'Admin/Frontdesk', 'Admin / Front Desk',
                             'Super Admin', 'Director');
$$;

REVOKE ALL ON FUNCTION public.app_is_payroll_manager() FROM PUBLIC;
REVOKE ALL ON FUNCTION public.app_is_payroll_viewer() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.app_is_payroll_manager() TO authenticated;
GRANT EXECUTE ON FUNCTION public.app_is_payroll_viewer() TO authenticated;

DROP POLICY IF EXISTS staff_all ON public.app_settings;
DROP POLICY IF EXISTS public_form_config ON public.app_settings;
DROP POLICY IF EXISTS staff_general ON public.app_settings;
DROP POLICY IF EXISTS payroll_read ON public.app_settings;
DROP POLICY IF EXISTS payroll_insert ON public.app_settings;
DROP POLICY IF EXISTS payroll_update ON public.app_settings;
DROP POLICY IF EXISTS payroll_delete ON public.app_settings;
DROP POLICY IF EXISTS profile_extras_own ON public.app_settings;
DROP POLICY IF EXISTS profile_extras_privileged_read ON public.app_settings;
DROP POLICY IF EXISTS attendance_config_read ON public.app_settings;

-- General configuration: any staff member, excluding the payroll and personal-profile families.
CREATE POLICY staff_general ON public.app_settings
  FOR ALL TO authenticated
  USING (
    public.app_is_staff()
    AND setting_key NOT LIKE 'payroll\_%'
    AND setting_key NOT LIKE 'user\_profile\_%'
  )
  WITH CHECK (
    public.app_is_staff()
    AND setting_key NOT LIKE 'payroll\_%'
    AND setting_key NOT LIKE 'user\_profile\_%'
  );

-- Payroll: viewers read, managers write.
CREATE POLICY payroll_read ON public.app_settings
  FOR SELECT TO authenticated
  USING (setting_key LIKE 'payroll\_%' AND public.app_is_payroll_viewer());
CREATE POLICY payroll_insert ON public.app_settings
  FOR INSERT TO authenticated
  WITH CHECK (setting_key LIKE 'payroll\_%' AND public.app_is_payroll_manager());
CREATE POLICY payroll_update ON public.app_settings
  FOR UPDATE TO authenticated
  USING (setting_key LIKE 'payroll\_%' AND public.app_is_payroll_manager())
  WITH CHECK (setting_key LIKE 'payroll\_%' AND public.app_is_payroll_manager());
CREATE POLICY payroll_delete ON public.app_settings
  FOR DELETE TO authenticated
  USING (setting_key LIKE 'payroll\_%' AND public.app_is_payroll_manager());

-- Personal profile extras: owner manages their own key (keyed by profile id, or the older email key).
CREATE POLICY profile_extras_own ON public.app_settings
  FOR ALL TO authenticated
  USING (
    setting_key = 'user_profile_' || auth.uid()::text
    OR setting_key = 'user_profile_' || lower(COALESCE(auth.jwt() ->> 'email', '~'))
  )
  WITH CHECK (
    setting_key = 'user_profile_' || auth.uid()::text
    OR setting_key = 'user_profile_' || lower(COALESCE(auth.jwt() ->> 'email', '~'))
  );
CREATE POLICY profile_extras_privileged_read ON public.app_settings
  FOR SELECT TO authenticated
  USING (
    setting_key LIKE 'user\_profile\_%'
    AND (public.app_is_payroll_manager() OR public.app_has_role('IT Support', 'Super Admin'))
  );

-- Attendance calendar / rules: readable by every signed-in account (interns included).
CREATE POLICY attendance_config_read ON public.app_settings
  FOR SELECT TO authenticated
  USING (setting_key LIKE 'attendance\_%');

-- Public forms: the IT-calibrated schemas, readable without signing in.
CREATE POLICY public_form_config ON public.app_settings
  FOR SELECT TO anon, authenticated
  USING (setting_key IN ('it_reg_fields', 'it_joining_schema'));

COMMIT;

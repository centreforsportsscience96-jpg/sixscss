-- Data-persistence fixes found by the write-path audit (2026-12-22). Additive only: no data is changed or removed.
--
-- 1. packages: the IT Control package form saves duration_info and category (legacy packages table had both),
--    but the columns were missing, so /api/db silently dropped them on every insert/update.
-- 2. attendance_cmpl_balances: complimentary-leave allocations (legacy consultant_leave_quotas.cmpl_balance /
--    cmpl_balance_expires_at, set from it_leave_management.php by IT only). Stored as one app_settings row,
--    readable by every signed-in user through attendance_config_read (each user needs their own balance) and
--    writable only by IT Support / Super Admin, as in legacy (ajax_it_save_complimentary_leave.php).

ALTER TABLE public.packages ADD COLUMN IF NOT EXISTS duration_info VARCHAR(255);
ALTER TABLE public.packages ADD COLUMN IF NOT EXISTS category VARCHAR(100);

DROP POLICY IF EXISTS staff_general ON public.app_settings;
CREATE POLICY staff_general ON public.app_settings
  FOR ALL TO authenticated
  USING (public.app_is_staff()
         AND setting_key::text NOT LIKE 'payroll\_%'
         AND setting_key::text NOT LIKE 'user\_profile\_%'
         AND setting_key::text NOT LIKE 'internship\_%'
         AND setting_key::text NOT IN ('mentor_management_enabled', 'it_user_permissions', 'attendance_cmpl_balances'))
  WITH CHECK (public.app_is_staff()
         AND setting_key::text NOT LIKE 'payroll\_%'
         AND setting_key::text NOT LIKE 'user\_profile\_%'
         AND setting_key::text NOT LIKE 'internship\_%'
         AND setting_key::text NOT IN ('mentor_management_enabled', 'it_user_permissions', 'attendance_cmpl_balances'));

DROP POLICY IF EXISTS it_only_settings ON public.app_settings;
CREATE POLICY it_only_settings ON public.app_settings
  FOR ALL TO authenticated
  USING (setting_key::text IN ('mentor_management_enabled', 'it_user_permissions', 'attendance_cmpl_balances')
         AND public.app_has_role('IT Support', 'Super Admin'))
  WITH CHECK (setting_key::text IN ('mentor_management_enabled', 'it_user_permissions', 'attendance_cmpl_balances')
         AND public.app_has_role('IT Support', 'Super Admin'));

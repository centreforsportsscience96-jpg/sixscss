-- Earned-leave accrual (2026-12-22). Policy change only; no data is changed or removed.
--
-- attendance_el_cycles holds each user's personal EL cycle start (legacy consultant_leave_quotas.el_acc_start_override,
-- set by IT from it_leave_management.php "Probation" and it_attendance.php "Reset EL accrual"). Every signed-in user
-- reads it through attendance_config_read (their own balance depends on it); only IT Support / Super Admin may write,
-- as in legacy (rbac_require_it_console_access / ajax_it_save_probation_cycle.php).

DROP POLICY IF EXISTS staff_general ON public.app_settings;
CREATE POLICY staff_general ON public.app_settings
  FOR ALL TO authenticated
  USING (public.app_is_staff()
         AND setting_key::text NOT LIKE 'payroll\_%'
         AND setting_key::text NOT LIKE 'user\_profile\_%'
         AND setting_key::text NOT LIKE 'internship\_%'
         AND setting_key::text NOT IN ('mentor_management_enabled', 'it_user_permissions',
                                       'attendance_cmpl_balances', 'attendance_el_cycles'))
  WITH CHECK (public.app_is_staff()
         AND setting_key::text NOT LIKE 'payroll\_%'
         AND setting_key::text NOT LIKE 'user\_profile\_%'
         AND setting_key::text NOT LIKE 'internship\_%'
         AND setting_key::text NOT IN ('mentor_management_enabled', 'it_user_permissions',
                                       'attendance_cmpl_balances', 'attendance_el_cycles'));

DROP POLICY IF EXISTS it_only_settings ON public.app_settings;
CREATE POLICY it_only_settings ON public.app_settings
  FOR ALL TO authenticated
  USING (setting_key::text IN ('mentor_management_enabled', 'it_user_permissions',
                               'attendance_cmpl_balances', 'attendance_el_cycles')
         AND public.app_has_role('IT Support', 'Super Admin'))
  WITH CHECK (setting_key::text IN ('mentor_management_enabled', 'it_user_permissions',
                                    'attendance_cmpl_balances', 'attendance_el_cycles')
              AND public.app_has_role('IT Support', 'Super Admin'));

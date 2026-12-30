# Feature-Parity Audit — Legacy PHP vs. React/Supabase Rebuild

_Audit date: 2026-12-19 · Reference implementation: `legacy-php/` · Rebuild: `src/`, `server/`, `api/`, `supabase/`_

## 1. Scope and method

| Item | Legacy (reference) | Rebuild |
|---|---|---|
| Stack | PHP 8 + MySQL (mysqli), PHPMailer, server sessions, cPanel | React 18 + Vite + TypeScript, Express/Vercel functions, Supabase (Postgres + Auth) |
| Size | ~290 page/endpoint scripts + 80 includes (~10 MB) | 88 source files (~52 k lines TSX/TS) |
| Database tables | ~120 (created ad hoc with `CREATE TABLE IF NOT EXISTS`) | 55 in the live Supabase project |
| Live data | n/a (server unavailable) | 6 auth users, 2 registrations, 13 attendance rows, otherwise empty |

Method: inventory of every legacy script and include; role sidebars (`includes/*_sidebar.php`) used to map modules per role; SQL table usage extracted from all PHP; live Supabase schema introspected read-only (tables, columns, FKs, policies, functions, triggers, buckets, row counts); every rebuild view/component scanned for real database reads/writes vs. demo constants and `localStorage`; key handlers read line by line (login, password change, clinical saves, generic DB API).

Status key: **Full** = works as legacy · **Partial** = some operations/rules missing · **Missing** = not implemented · **Incorrect** = exists but behaves wrongly (incl. UI that is not connected to the backend).

## 2. Critical findings (fix before anything else)

| # | Finding | Evidence | Impact |
|---|---|---|---|
| C1 | **Unauthenticated service-role database API.** `/api/db/:table` (GET/POST/PUT/DELETE on any table) and `/api/users` (create/update/delete auth users) run with `SUPABASE_SERVICE_ROLE_KEY` and no authentication. | `server/dbApi.js`, `api/db/[...slug].js`, `api/users*.js`, `vite.config.ts`, `server.js` | Anyone on the internet can read every table (incl. plaintext passwords), create IT/Super Admin users, or delete data. |
| C2 | **RLS is effectively disabled.** All 75 policies are `FOR ALL TO public USING (true) WITH CHECK (true)`; the anon key ships in the bundle. | live `pg_policies` | Same exposure as C1 through PostgREST directly. |
| C3 | **Login is client-side only.** Password compared in the browser against `profiles.initial_password` (plaintext); the "session" is a `localStorage` JSON object; no Supabase Auth session is created. Editing `sixs_user` in localStorage grants any role. | `AuthContext.tsx` `loginWithCredentials`, `login`, restore from `sixs_user` | Total authentication bypass. |
| C4 | **Hardcoded master IT credentials compiled into the bundle** (`VITE_IT_SUPPORT_USERNAME/PASSWORD`, default `qwerty123`). Legacy explicitly removed its master-password path for this reason. | `AuthContext.tsx` L1582; legacy `admin_login.php` L179-181 | Anyone can read the password from the JS bundle and log in as IT Support. |
| C5 | **Passwordless login path.** If Supabase password check returns "unavailable" and the profile has no stored password, login succeeds with any password. | `AuthContext.tsx` L1683-1692 | Authentication bypass for accounts without `initial_password`. |
| C6 | **No brute-force lockout.** Legacy locked an identifier for 15 min after 5 failures within 15 min (`login_attempts`). | `admin_login.php` L11-125 | Regression. |
| C7 | **Clinical records never reach the database.** Physio, S&C and Biomechanics reports/cases, counselling notes, appointment requests, session extensions, reschedule queue, report-edit requests, programmes, specialist-department mappings, audit logs and notifications are written with `upsertLocalRecord` → browser `localStorage`. | `departmentHelpers.ts` `STORAGE_KEYS`; `PhysioClinicalModule.tsx` L583, `SncClinicalModule.tsx` L520 | Clinical data is lost on another device/browser and invisible to other staff. |
| C8 | **Change password does not change the password correctly.** Current password is never verified; success is shown even if the update fails. | `ProfileView.tsx` L230-251 | Regression vs `change_my_password.php` (verifies current hash). |
| C9 | **Payroll, IT permissions, form configuration and other settings exist only in localStorage** (`payrollService.ts`, `ITControlView` `sixs_it_user_permissions`, `ITFormsView` `sixs_reg_fields`/`sixs_joining_schema`, walk-in workflow, onboarding, billing settings, leave balances, profile extras). | localStorage scan | Data loss, inconsistent behaviour between users. |

## 3. Module-by-module parity matrix

### 3.1 Platform, security and administration

| Module | Legacy implementation | Rebuild | Status | Missing / defects → required change |
|---|---|---|---|---|
| Authentication | `admin_login.php`, `login.html`, `session_init.php`, `logout.php`: bcrypt `password_verify`, username + role, inactive/suspended checks, lockout, College/Company coordinator login via `coord_email` + shared password, role-based landing page | `LoginView.tsx`, `AuthContext.tsx` | **Incorrect** | C3–C6. → Real Supabase Auth session; server-side username→email resolution; lockout table; inactive/suspended/role checks; remove master creds. |
| Session management | PHP session, `is_logged_in`, `has_centre_head`, `ams_permission` | `localStorage` `sixs_user` | **Incorrect** | → Restore session from Supabase Auth + profile on load; sign-out revokes. |
| Authorization (RBAC) | `includes/rbac.php`, per-page `rbac_require_*`, `user_permissions`/`permissions` (centre_head, ams) | Sidebar filtering only; permissions in localStorage | **Incorrect** | C1, C2. → Role-aware API guard + RLS; persist permissions. |
| Change password | `change_my_password.php`, `api_change_my_password.php`, `api_athlete_change_password.php`, `it_reset_intern_password.php` | `ProfileView.tsx` | **Incorrect** | C8 → verify current password, update via Auth, report real outcome. |
| IT: users & access | `it_dashboard.php?tab=users`, `link_staff_user.php`, `ajax_toggle_super_admin_staff.php`, `api_send_staff_credentials_email.php` | `ITControlView.tsx` + `/api/users` | **Partial** | Create/update/delete works (unauthenticated — C1). Permissions local-only; credential e-mail missing. |
| IT: system logs | `it_dashboard.php?tab=logs` | `auditLogger.ts` (local + `audit_logs`) | **Partial** | Mostly local → persist. |
| Departments | `it_departments_management.php`, `it_departments_mgmt_tab.php`, `director_departments.php`, `super_admin_departments.php`, `ajax_update_user_departments.php` | `ManagementView`, `departmentManagement.ts` | **Partial** | `departments` in DB; specialist↔department mapping, HOD flags, working hours stored locally. |
| Branches | `director_branches.php`, `super_admin_branches.php` | `BranchesView.tsx` | **Full** (after C1/C2) | — |
| Roles & FAQ | `it_faq_roles.php`, `includes/floating_faq_roles.php`, `app_faq_roles` | `RolesView.tsx` (`app_roles`) | **Partial** | FAQ content not persisted (`app_faq_roles` missing). |
| Reports configuration / branding | `it_reports_configuration.php`, `includes/report_branding.php` | — | **Missing** | Report header/branding settings. |
| Mail templates & e-mail | `includes/send_ilitmysport_mail.php` (PHPMailer), `api_mail_templates.php`, `api_send_invoice_mail.php`, `api_send_joining_form_email.php`, `api_send_external_email.php`, `appointment_mail_helper.php`, certificate send | — | **Missing** | No e-mail delivery at all. Needs an SMTP/e-mail provider decision (Edge Function or server route). |
| Scheduled jobs | `cron_attendance_check.php`, `cron_attendance_notifications.php`, `biomech_followup_cron.php` | — | **Missing** | Needs `pg_cron` or scheduled function. |
| Supabase admin hub | (n/a — legacy had `dump_schema.php`, `check_db.php`) | `DatabaseView.tsx` | Rebuild-only | — |

### 3.2 Registration, onboarding and front desk

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Public registration | `register.php`, `submit_data.php`, `api_get_registration_config.php`, `public_registration_fields`, `registration_success*.php` | `PublicRegistrationFormView.tsx`, `registrationService.ts` | **Partial** | Saves to `registrations` with localStorage fallback; field configuration stored in localStorage (`sixs_reg_fields`). |
| Joining information form | `joining_information_form.php`, `submit_joining_form.php`, `joining_form_settings`, `it_joining_form.php`, `it_joining_form_view.php` | `JoiningInformationFormView.tsx`, `ITFormsView.tsx` | **Partial** | Submissions in DB; schema config local; confirmation e-mail missing; document upload not stored (no storage bucket). |
| Onboard athletes/visitors | `it_athlete_visitors.php` (credentials, packages, VIP, activation) | `AthletesView.tsx` | **Partial** | Package assignment/renewal rules partly present; credential e-mail missing. |
| Front-desk dashboard (walk-ins, groups, reschedule) | `admin_dashboard.php` (walkins/groups/reschedule tabs), `allocate_to_department.php`, `send_to_department.php`, `assign_*` | `DashboardView.tsx`, `FrontdeskWalkinsModals.tsx`, `walkinWorkflowService.ts` | **Partial** | Walk-in workflow state in localStorage; counselling allocation partly local. |
| Booked appointment requests | `frontdesk_appointment_requests.php`, `submit_appointment_request.php`, `assign_appointment_request.php`, `api_update_appointment_request_department.php` | `BookedAppointmentsView.tsx` | **Partial** | Read-only in rebuild (no writes); assignment workflow missing. |
| Coach / organisation registration | `coach_registration_form.php`, `api_submit_coach_registration.php`, `coach_registrations`, `coach_form_settings` | — | **Missing** | |

### 3.3 Scheduling

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Central scheduler / calendar | `central_scheduler.php`, `fetch_calendar_events.php`, `scheduling_buffer_rules.php`, `scheduling_calendar_availability.php` | `AppointmentsView.tsx`, `schedulingRules.ts` | **Partial** | Core booking uses `session_allocations`; buffer/HOD override rules partly ported. |
| Specialist scheduler & booking | `specialist_scheduler.php`, `specialist_book_appointment.php`, `fetch_events_specialist.php`, `get_available_slots.php`, `get_hod_assign_slots.php` | `AppointmentsView`, `SpecialistWorkspaceView` | **Partial** | Appointment requests & scheduler activities local (C7). |
| Cancel / extend / stop / reschedule | `cancel_appointment.php`, `cancel_session_allocation.php`, `extend_specialist_session.php`, `respond_session_extension.php`, `stop_specialist_session.php`, `revoke_stopped_session.php`, `flag_reschedule_request.php`, `includes/appointment_cancellation_sync.php`, `it_cancel_appointments.php`, `it_extend_session.php` | `SpecialistWorkspaceView`, `ITControlView` | **Partial** | Extensions & reschedule queue local (C7). |
| Change appointment department/specialist (IT) | `api_it_change_appointment_*.php`, `it_fix_appointment_department.php` | `AppointmentReassignmentModal.tsx` | **Partial** | Reassignments local (C7). |
| Video-call slots | `it_video_call_slots.php`, `ajax_video_call_slots.php`, `specialist_video_call_slots` | `AppointmentsView` roster "telehealth" | **Partial** | No slots table. |
| Group sessions | `create_group_session.php`, `assign_group_session.php`, `group_session_members` | `FrontdeskGroupSessionsPanel.tsx` | **Partial** | Members kept in JSON + localStorage. |

### 3.4 Clinical departments

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Specialist workspace | `specialist_dashboard.php`, `specialist_clinical_workspace.php`, `includes/department_session_helpers.php` | `SpecialistWorkspaceView.tsx`, `ClinicalWorkspaceView.tsx` | **Partial** | Appointment lists from DB; queues/extensions/counselling local. |
| Physiotherapy | `ajax_save_physio_report.php`, `ajax_set_physio_phase.php`, `physio_report_view.php`, `save_physio_report_edit.php`, `ajax_upload_physio_history_doc.php`, libraries | `PhysioClinicalModule.tsx`, `PhysioPrintView.tsx` | **Incorrect** | Reports & cases saved only to localStorage (C7). History document upload missing. |
| Strength & Conditioning | `snc_session_report.php`, `ajax_save_snc_report.php`, `save_snc_report_edit.php`, `snc_report_view.php`, `ajax_import_snc_reports.php`, `ajax_get_snc_analytics.php` | `SncClinicalModule.tsx`, `SncPrintView.tsx` | **Incorrect** | localStorage only (C7); CSV import missing. |
| Biomechanics | `biomech_testing.php`, `biomech_runner_assessment.php`, `biomech_analysis.php`, `biomech_reporting.php`, `biomech_report_view.php`, `biomech_benchmark_library.php`, `biomech_demographic_form.php`, `biomech_upload.php`, `api_biomech_extract_pdf.php`, `biomech_export_raw_data.php` | `BiomechClinicalModule.tsx` | **Incorrect** | localStorage only (C7); benchmark library admin page, PDF extraction, raw-data export missing. |
| Psychology | `psychology_session_report.php`, `save_psychology_report.php`, `psychology_report_view.php` | `PsychologyClinicalModule.tsx` | **Partial** | Writes DB and local; read path mixes both. |
| Nutrition | `nutrition_session_report.php`, `save_nutrition_report.php`, `nutrition_dietary_recall_form.php` (public token), `nutrition_dietary_recall_review.php`, `nutrition_print_preview.php` | `NutritionClinicalModule.tsx` | **Partial** | Mixed DB/local. |
| Counselling | `counselling_form*.php`, `save_counselling*.php`, `mark_counselling_complete.php`, `get_counselling_*` | `SpecialistWorkspaceView`, `DashboardView` | **Partial** | Notes local (C7). |
| Report edit access | `includes/report_edit_access.php`, `api_report_edit_request.php`, `api_it_resolve_report_edit.php` | `RequestsView.tsx`, `reportEditAccess.ts` | **Partial** | Requests local (C7). |
| Specialist reports hub | `specialist_reports.php`, `organization_athlete_reports.php` | `SpecialistReportsHubView.tsx` | **Incorrect** | Reads localStorage only. |
| HOD analytics | `hod_analytics.php`, `ajax_get_physio_analytics.php` | `HodAnalyticsView.tsx` | **Partial** | Clinical inputs are local. |
| Specialist inventory | `specialist_inventory.php` | `InventoryView.tsx` | **Partial** | |

### 3.5 Finance

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Billing & invoices | `billing.php`, `it_billing.php`, `admin_billing.php`, `api_billing_*`, `api_create_direct_bill.php`, `api_generate_completed_invoice.php`, `invoice*.php`, `process_payment.php`, `payment_history`, `billing_banks`, `billing_category_mappings`, `invoice_templates` | `BillingView.tsx`, `AdminBillingWorkspace.tsx` | **Partial** | Invoices in DB; payment history table, bank master, invoice e-mail missing. |
| Billing calculator & packages | `billing_calculator.php`, `includes/patient_package_helpers.php`, `ajax_assign_user_package.php`, `ajax_renew_package.php`, `user_packages` | `BillingView`, `DashboardView` | **Partial** | |
| Revenue | `it_revenue.php`, `ajax_it_revenue.php`, `director_revenue.php`, `super_admin_revenue.php`, `includes/revenue_*` | `AnalyticsView.tsx` | **Partial** | |
| Expenditures | `ajax_save_expenditure.php`, `export_expenditures.php`, `expenditure_items` | `BillingView` (expenses) | **Partial** | Line items stored as JSON. |
| Payroll / salary / payslip | `admin_payroll.php`, `it_payroll.php`, `it_salary_management.php`, `it_payslip.php`, `ajax_payslip_admin.php`, `includes/payroll_calc.php`, `export_it_salary.php`, `staff_salary_settings`, `staff_monthly_salary`, `staff_employee_info`, `payroll_publish_status` | `BillingView` (payroll), `payrollService.ts`, `OfficialPayslipModal.tsx` | **Incorrect** | Entirely localStorage (C9); defaults hardcoded in `ProfileView`. |
| Staff bank details | `ajax_staff_bank_details.php`, `includes/bank_details_modal.php` | `ProfileView` | **Partial** | Local only. |
| Accountant dashboard | `accountant_dashboard.php` | `DashboardView` (Accountant) | **Partial** | |

### 3.6 HR — attendance and leave

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Self attendance (geo, lunch) | `admin_attendance.php`, `it_my_attendance.php`, `specialist_attendance.php`, `save_*_attendance.php`, `includes/attendance_*_helpers.php`, `office_locations` | `MyAttendanceView.tsx`, `attendanceService.ts` | **Partial** | `staff_attendance` in DB; deadline/rule configuration partly local. |
| Attendance registries & exports | `admin_staff_attendance_hub.php`, `it_attendance.php`, `it_staff_attendance.php`, `director_/super_admin_/centre_head_staff_attendance.php`, `export_*attendance*.php`, `ajax_import_staff_attendance.php`, `api_staff_attendance_detail.php` | `AttendanceView.tsx`, `AttendanceSubViews.tsx` | **Partial** | Import missing. |
| Leave management | `save_leave_application.php`, `includes/leave_apply_ui.php`, `includes/leave_policy_settings.php`, `includes/consultant_leave_helper.php`, `*_leave_requests.php`, `it_leave_management.php`, `ajax_withdraw_leave.php`, `ajax_it_save_complimentary_leave.php`, `ajax_it_save_probation_cycle.php` | `LeaveRequestsView.tsx`, `FrontdeskLeaveRequests.tsx` | **Partial** | `leave_requests` in DB; quotas, policy, complimentary leave, probation cycle local. |
| Holidays | `manage_holidays.php`, `includes/national_holidays.php`, `includes/internship_holidays_helper.php` | `AttendanceView` (holidays) | **Partial** | Internship holidays missing. |
| Promotions / transfers / meetings | `centre_head_promotions.php`, `ajax_submit_promotion.php`, `ajax_handle_transfer.php`, `ajax_*_meeting.php` | `ManagementView.tsx` | **Partial** | |
| Centre Head dashboard | `centre_head_dashboard.php`, `centre_head_attendance.php`, `centre_head_leave_requests.php` | `ManagementView` | **Partial** | |
| Director / Super Admin consoles | `director_*.php`, `super_admin_*.php` | `AnalyticsView`, `DashboardView`, others | **Partial** | |

### 3.7 Internship programme

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Intern registry (admin/IT/director) | `interns.php`, `it_interns.php`, `director_interns.php`, `super_admin_interns.php`, `it_intern_toggle_active.php`, `set_intern_active.php`, `update_intern_record.php`, `export_interns_names.php` | `InternsView.tsx`, `AdminInternsRegistry.tsx` | **Incorrect** | `InternsView` never loads data (initialised from empty constants). |
| Internship coordinator hub | `internship_coordinator.php`, `batch_link.php`, `internship_assessments.php`, `intern_feedback_responses.php`, `manage_colleges.php`, mentor import/rotation (`ajax_import_mentor_allocation.php`, `includes/mentor_rotation_helper.php`, `admin_mentor_rotation.php`) | `InternsView` sub-tabs | **Incorrect** | UI only; nothing persisted. |
| Intern portal | `intern_dashboard.php`, `intern_attendance.php`, `intern_edit_profile.php`, `intern_upload_documents.php`, `intern_faq.php`, `intern_rules.php` | `InternsView`, `MyAttendanceView` | **Partial** | Self attendance via staff attendance; documents, profile edit missing. |
| Pre-evaluation | `intern_pre_evaluation.php`, `intern_pre_evaluation_data.php`, `send_intern_pre_eval_reminder.php`, viewers | — | **Missing** | |
| Weekly evaluations | `save_*_weekly_eval.php` (4 departments), `intern_weekly_evaluation_view.php` | `InternsView` (evaluations) | **Incorrect** | Not persisted. |
| Final assessment & certificate | `intern_final_assessment.php`, `includes/internship_certificate_*`, `issue_certificate.php`, `api_internship_certificate_*` | `InternsView` (certificate) | **Partial/Incorrect** | Certificate preview only; no saved certificates, no send. |
| Intern feedback | `intern_feedback_submit.php`, `intern_feedback_view.php`, `intern_feedback_forms`, `intern_feedback_submissions` | `InternsView` feedback | **Incorrect** | `feedbackResponses` is a constant `[]`. |
| Specialist mentorship | `specialist_interns.php`, `specialist_intern_assessments.php`, `save_specialist_intern_*` | `InternsView` (Specialist) | **Incorrect** | Not persisted. |
| Coach/College portal | `coach_dashboard.php`, `coach_intern_hub.php`, `coach_intern_*_view.php` | `CoachView.tsx` | **Incorrect** | Uses empty demo arrays only. |

### 3.8 Athlete portal

| Module | Legacy | Rebuild | Status | Missing / defects |
|---|---|---|---|---|
| Athlete dashboard (plan & credits, appointments, booking requests, cancel, scheduler, reports, counselling notes, extension confirmation, change password) | `athlete_dashboard.php`, `athlete_book_session.php`, `fetch_athlete_scheduler_events.php` | `AthletePortalView.tsx` | **Incorrect** | Uses empty demo arrays; no reads/writes. |

### 3.9 Research, data and misc.

| Module | Legacy | Rebuild | Status |
|---|---|---|---|
| Projects (library, parameter setup, coordination, data entry, CSV import, data explorer, live registry, testee results) — Specialist, Centre Head, Director, IT views | `projects.php`, `centre_head_projects.php`, `director_projects.php`, `api_director_projects.php`, `includes/projects_api_core.php`, `projects/*`, `parameters.php`, `export_project_testees.php`; tables `projects`, `project_*`, `parameters_dictionary`, `test_results` | — | **Missing** |
| Dynamic data ingestion | `dynamic_data_ingestion.php`, `api_dynamic_handler.php`, `ajax_import_old_data.php` | — | **Missing** |
| AMS | `ams.php` | — | **Out of scope** (removed by request, 2026-12-21) |
| Internal messages & notifications | `internal_messages.php`, `api_send_message.php`, `api_get_notifications.php`, `api_mark_*`, `api_ack_dashboard_notifications.php`, `message_reads`, `workspace_notifications` | `MessagesView.tsx`, `Header.tsx` | **Partial** (read receipts/acks missing) |
| IT tickets | `it_tickets.php`, `it_support_tickets.php` | `TicketsView.tsx` | **Partial** (DB + local cache) |
| Inventory | `frontdesk_inventory.php`, `user_inventory.php`, `frontdesk_inventory_assignments` | `InventoryView.tsx` | **Partial** (assignments missing) |
| IT requests | `it_requests.php` | `RequestsView.tsx` | **Partial** |
| Patient analytics | `it_patient_analytics.php`, `includes/patient_analytics.php`, `export_patient_analytics.php` | `AnalyticsView.tsx` | **Partial** |

Maintenance/one-off legacy scripts with no runtime role (not ported by design): `test.php`, `test_syntax.php`, `debug_*.php`, `dump_schema.php`, `check_db.php`, `tmp_fix_schema.php`, `php_replace.php`, `replace_sidebar_text.php`, `tools_replace_it_headers.php`, `repair_snc_exercise_logs.php`, `fix_it_support_el_accrual.php`, `backfill_missing_appointments_history.php`, `migrate_multi_dept_appointments.php`.

## 4. Summary

| Status | Modules |
|---|---|
| Full | 1 (Branches, once C1/C2 are fixed) |
| Partial | 38 |
| Incorrect | 14 (auth, session, RBAC, password change, Physio, S&C, Biomech, reports hub, payroll, interns registry, coordinator hub, weekly evals, coach portal, athlete portal) |
| Missing | 11 (e-mail, cron, reports configuration, coach registration, pre-evaluation, Projects, Dynamic ingestion, AMS, …) |

The rebuild is a substantial UI port, but much of it is not yet a system of record: security is client-side only, and many workflows persist to the browser instead of Supabase.

## 5. Implementation plan (priority order)

1. **Security foundation** — authenticated, role-aware server API; Supabase Auth sessions; lockout; RLS that requires authentication with narrow anonymous exceptions for public forms; remove bundled master credentials; correct password change.
2. **Persistence** — write-through sync of every `STORAGE_KEYS` collection to its Supabase table (with automatic upload of data already in a browser); persistent settings for payroll/permissions/form configuration.
3. **Disconnected modules** — Interns/coordinator/mentor/evaluations, Athlete portal, Coach portal, Specialist reports hub.
4. **Missing modules** — pre-evaluation, final assessment/certificates, coach registration, internship holidays, Projects, Dynamic ingestion, AMS.
5. **Integrations** — e-mail delivery, scheduled jobs, storage buckets for documents.

Progress against this plan is tracked in §6.

## 6. Implementation log

_Status as of 2026-12-19. Every migration listed was dry-run in a transaction with RLS probes, then applied to the live project. Test data created by the live end-to-end scripts was deleted afterwards; the database is back at its baseline (2 registrations, 3 staff, 6 profiles)._

### 6.1 Done

| Plan step | Finding / module | Change | Files |
|---|---|---|---|
| 1 | C1 unauthenticated service-role API | Every `/api/*` route goes through one router with a bearer-token guard and role checks. `/api/db` runs as the caller, so RLS applies; the service role is used only by the auth, users, onboarding, portal and coach-registration handlers. | `server/apiRouter.js`, `server/authGuard.js`, `server/vercelAdapter.js`, `server/dbApi.js`, `api/**` |
| 1 | C2 RLS disabled | Policies rewritten per role (`app_has_role`, `app_is_staff`, `app_my_registration_ids`); anonymous access limited to public-form inserts and public form configuration. | `20261219000100_security_foundation.sql` |
| 1 | C3–C6 login | Server-side login (`/api/auth/login`) with username→email resolution, role match, inactive/suspended checks and the legacy lockout (5 failures / 15 min → 15 min lock, `login_attempts`); real Supabase sessions; master credentials and the passwordless path removed. | `server/authApi.js`, `src/context/AuthContext.tsx`, `src/views/LoginView.tsx` |
| 1 | C8 change password | `/api/auth/change-password` verifies the current password before updating. | `server/authApi.js`, `src/views/ProfileView.tsx` |
| 2 | C7 local-only clinical records | Write-through sync of the `STORAGE_KEYS` collections to their tables (`client_key` + `record_payload`), with upload of data already in a browser and hydration on login. | `20261219000200_client_record_sync.sql`, `src/lib/recordSync.ts`, `src/App.tsx` |
| 2 | C9 settings in localStorage | `app_settings` scoped: payroll keys readable by payroll viewers and writable by payroll managers (the four legacy accounts, plus IT/Super Admin); `user_profile_*` own-row; `attendance_*` readable by any signed-in user; public form config readable anonymously. Payroll profile extras are loaded from the database. | `20261219000300_app_settings_scoping.sql`, `src/lib/payrollService.ts` |
| 2 | Registration form configuration | Public registration form and joining form read the IT-configured fields from the database (`it_reg_fields`, `it_joining_schema`); level of play is fixed as in legacy. | `src/lib/registrationFieldConfig.ts`, `PublicRegistrationFormView.tsx`, `JoiningInformationFormView.tsx` |
| 2 | Walk-in workflow overrides | A newer server row now wins over an older browser override. | `src/lib/walkinWorkflowService.ts`, `20261219000400_registrations_updated_at.sql` |
| 3 | Athlete / visitor onboarding (`it_athlete_visitors.php`) | `POST /api/onboard` creates or reactivates the portal login linked to the registration, or deactivates it; coach onboarding sets the coach flags. Package assignment writes real `patient_packages` rows; manual company entries are real registrations. | `server/onboardApi.js`, `src/lib/onboardingService.ts`, `src/views/AthletesView.tsx`, `20261219000500_portal_onboarding.sql` |
| 3 | Athlete portal (`athlete_dashboard.php` and its endpoints) | Rebuilt on `/api/portal/*`: queue slot, appointments, requests, booking with legacy slot rules (IST, 09:00–19:00, 60-min S&C / 30-min others, 5-min break), package-exhaustion and department-eligibility checks, auto-assignment to the allotted specialist, front-desk notifications, session-extension confirm/decline, reports, credits, profile and password change. Visitors use the same portal. | `server/portalApi.js`, `src/views/AthletePortalView.tsx`, `20261219000600_portal_requests_extensions.sql` |
| 3 | Session extension (`extend_specialist_session.php`) | Specialists now create a *pending* extension chained after the latest one, with overlap and buffer checks; the athlete confirms or declines. Previously it was auto-approved with fixed times. | `src/lib/schedulingRules.ts`, `src/views/SpecialistWorkspaceView.tsx` |
| 3 | Notifications | `system_notifications` is a server table, readable/updatable only by its recipient (or IT/Super Admin); header bell with unread count and mark-read. | `20261219000700_notifications_scoping.sql`, `src/components/NotificationBell.tsx`, `src/components/Header.tsx` |
| 3 | Coach portal (`coach_dashboard.php`) | Coach view shows the coach's real athletes (RLS-limited to rows with its email) and the interns it coordinates, replacing demo data. | `src/views/CoachView.tsx`, `src/lib/organizationDirectory.ts` |
| 3 | Organisation directory (`super_admin_coach_colleges.php`) | Coaches, colleges and companies with counts and collections from registrations; drill-downs with package and sessions attempted/left, intern lists and totals. | `src/views/CoachView.tsx`, `src/lib/organizationDirectory.ts` |
| 4 | Coach registration (`coach_registration_form.php`, `api_submit_coach_registration.php`) | Public form at `#coach-register` (also `/coach_registration_form.php`) with the legacy fields, validation and "Other" handling; `coach_registrations` table (directory readable by Super Admin, Director, IT); mirror `registrations` row for onboarding. | `20261219000800_coach_registrations.sql`, `server/coachApi.js`, `src/views/CoachRegistrationFormView.tsx` |
| 3 | Athlete self-cancel (`cancel_session_allocation.php`) | `POST /api/portal/cancel` with a required reason; legacy 120-minute cutoff and X−1−20 specialist-buffer rule; cancels the matching allocation (reason stored) and request, then re-points the registration to the next active booking or marks it Cancelled. Cancel button and reason dialog in the portal. | `server/portalApi.js`, `src/views/AthletePortalView.tsx`, `20261219000900_session_allocation_cancellation.sql` |
| — | Header | Date picker defaults to today instead of a fixed November 2026 date; "New Registration" hidden for portal roles. | `src/components/Header.tsx` |
| 2 | Per-user permissions (`permissions` / `user_permissions`) | `user_permissions` table with RLS (read own or staff, write IT/SA); `/api/permissions`; triggers keep `profiles.ams_permission` / `centre_head_permission` in step both ways. The IT console stores permissions there instead of `localStorage`. AMS was later removed from the app by request (`20261221000100_remove_ams.sql`). | `20261219001000_internship_programme.sql`, `server/permissionsApi.js`, `src/views/ITControlView.tsx`, `server/userApi.js` |
| 4 | Public registration (`submit_data.php`) | `POST /api/register` for every category: duplicate-phone check (last 10 digits), IST `reg_date`, deterministic UID (`INT000NN` for interns, `ATH/VIS-YYYY-NNN`), registration / coach / coordinator e-mails. The form no longer writes demo arrays or `localStorage`, loads colleges from the database, accepts JPG/PNG photos only, requires Aadhaar and the NOC confirmation for interns, and shows the server UID and the intern login. | `server/internApi.js`, `src/views/PublicRegistrationFormView.tsx` |
| 4 | Intern intake | Photo stored in the private `intern-documents` bucket; batch code from the batch link (`NNN/MM/YY`, 50 per batch) or the college (`NN/COL/MM/YY` + monthly batch number) under an advisory lock; intern login `INT…` with a random password; round-robin mentor allocation (Physio / S&C specialists holding the `mentor` permission, same mentor for weeks 1–4, logged). | `intern_assign_batch`, `intern_allocate_mentor` in the migration; `server/internApi.js` |
| 3 | Intern portal (`intern_dashboard.php`, `intern_attendance.php`, `intern_internship_program.php`, `intern_edit_profile.php`, `intern_upload_documents.php`) | Dashboard (day X of 24, week, mentors, milestones), self attendance (start / switch / end, 8:55–10:00 window or 9:30 for Manjunatha, geofence for In Office), history, profile edit, NOC upload. | `src/views/internship/InternPortal.tsx` |
| 4 | Pre-evaluation (`intern_pre_evaluation.php`) | 20 MCQs + 2 written answers, 15-minute timer with auto-submit, once only; the intern sees right/wrong but never the key. | `server/internshipRules.js`, `InternPortal.tsx` |
| 4 | Final assessment (`intern_final_assessment.php`) | Opens after 24 working days; server-side 15-minute timer from `started_at`, autosave, auto-submit on expiry, once only. | same |
| 3 | Weekly evaluations (four `save_*_weekly_eval.php`) and specialist assessments | One `intern_weekly_evaluations` table with the four legacy rubrics (labels editable by the coordinator), 1–5 ratings, the legacy comment fields, immutable once saved; assessment basis / complete. | `src/views/internship/MentorView.tsx` |
| 3 | Specialist intern workspace (`specialist_interns.php`) | Daily attendance marking, IT daily status (present / leave / absent), mentor-management filter (only this week's assigned interns when enabled). | `MentorView.tsx` |
| 3 | Coordinator hub (`internship_coordinator.php` and its endpoints) | Cohort by month (active cohort from the first Monday), active / past tables with attendance, scores and weekly links, record verification, intern login reset / activate, week 1–4 mentor grid with bulk save, auto-rotate and `.xlsx` / `.csv` import preview (legacy matching scores), mentor-management switch and rotation rebuild / reset (IT/SA), exports (names, mentor schedule, attendance). Admin and Director get the same registry read-only. | `src/views/internship/CoordinatorHub.tsx`, `server/mentorImport.js`, `server/xlsxReader.js` |
| 4 | Certificates (`includes/internship_certificate_*`, `issue_certificate.php`, `api_internship_certificate_send.php`) | Draft with legacy defaults and milestones from the records, saved details, issue once, e-mail with the certificate attached; editable programme titles, signatory names and all certificate texts; print view. | `server/internshipCertificate.js`, `CoordinatorHub.tsx` |
| 4 | Programme settings (`batch_link.php`, `start_batch.php`, `internship_holidays.php`, `internship_assessments.php`, `manage_colleges.php`) | Batch link with capacity per batch and start date, batch holidays (window-checked), pre / final / weekly assessment editors, colleges CRUD. | `src/views/internship/ProgrammeSettings.tsx` |
| 3 | Intern feedback (`it_joining_form.php` feedback tab, `intern_feedback_submit.php`, `intern_feedback_responses.php`) | IT form builder (short, paragraph, multiple choice, checkboxes, 1–5 scale), one published form at a time, one answer per intern, responses with CSV export for coordinators and mentors. Replaces the static placeholder in the Forms console. | `src/views/internship/FeedbackAdmin.tsx`, `src/views/ITFormsView.tsx` |
| 3 | College / company coordinator (`coach_dashboard.php` coordinator mode, `coach_intern_hub.php`) | New `College Coordinator` role with per-coordinator logins created from the hub; read-only view of the interns whose registration lists the coordinator's e-mail (RLS and API), assessments and issued certificates. | `CollegePortal.tsx`, `src/context/AuthContext.tsx`, `src/components/Sidebar.tsx` |
| 5 | E-mail delivery | `nodemailer` (10.6.3, no known advisories) with the legacy three sender mailboxes; never throws, reports `sent` / reason; `MAIL_DISABLED=1` for tests. | `server/mailer.js`, `.env.example` |
| — | Forms console | Registrations tab reads the `registrations` table (it read `localStorage`); coach tab copies the coach-registration link (it copied the joining-form link). | `src/views/ITFormsView.tsx` |
| — | Demo intern views | `InternsView.tsx` and `AdminInternsRegistry.tsx` (empty demo arrays) removed; routes point to the new views. | `src/App.tsx` |

### 6.2 Deliberate deviations from legacy

| Legacy behaviour | Rebuild | Reason |
|---|---|---|
| Portal and coach logins created with password `qwerty123` | Random 12-character password, shown once to the onboarding user | A shared known password is an account-takeover risk. |
| Payroll editable only by four named accounts | Same four accounts, plus IT Support and Super Admin | The rebuild already gave IT/SA payroll access; removing it would break working functionality. |
| Package credits per department bucket | Global credits per registration | The schema has no per-department buckets; legacy also falls back to global credits. |
| Re-onboarding an existing login fails | Existing login of the same role is relinked and reactivated | Supports the deactivate → reactivate cycle legacy did by hand. |
| Each coach form submission inserts a new mirror registration | Existing mirror row is updated | Avoids duplicate coach rows; `coach_registrations` is unique by e-mail as in legacy. |
| Appointment-request notifications by e-mail | In-app notifications | E-mail delivery (PHPMailer) is not yet implemented — see §6.4. |
| Cancelling refunds a typed package credit (`physio_used` / `snc_used` / `psych_used`) and decrements the DYES counter | No separate refund: used credits are counted from non-cancelled allocations, so cancelling returns the credit; the DYES counter is not modelled in the rebuild | The rebuild's `patient_packages` has no typed usage columns, and portal bookings never increment `sessions_completed`. |
| College/Company coordinator login with one shared password (`coach_default_password_hash`), scoped by the typed college name | Per-coordinator `College Coordinator` logins with random passwords, created / reset from the coordinator hub, scoped by the coordinator e-mail on the registrations | A shared password across organisations is insecure; the typed college name was not an access boundary. |
| Four weekly-evaluation tables | One `intern_weekly_evaluations` table keyed by registration, type and week; ratings and comments as JSON | Same fields and rules; one code path. |
| Mentor ids are `users.id` | Mentor ids are profile uuids | The rebuild's staff accounts are Supabase profiles. |
| Intern login e-mail = registration e-mail | Synthetic auth e-mail `int000nn@interns.invalid`; the real e-mail stays on the registration | Interns often share an e-mail with an athlete or coach login, which would collide in Supabase Auth. Interns sign in with the `INT…` username as before. |
| `update_intern_record.php` had no role check | Super Admin, IT, Director, Admin, Intern Coordinator or the `internship_coordinator` permission | Any logged-in user could edit payment and verification fields. |
| Certificate e-mailed as a Dompdf PDF | Certificate e-mailed as an HTML attachment plus the legacy e-mail body | No PDF engine dependency was added; the HTML prints to PDF from any browser. |
| Uploads checked by browser MIME type | File signature (magic bytes) checked server-side | MIME types are client-controlled. |
| Final assessment scored over a fixed 20 questions | Scored over the configured question count | The coordinator editor allows any number of final questions. |
| Mentor rotation page and IT-only intern actions for Super Admin | IT Support included | IT Support already holds the IT console in the rebuild. |
| Random `athlete_uid` suffix | `PREFIX-YYYY-<registration id>` | Unique and reproducible. |

### 6.3 Verification

| Check | Result |
|---|---|
| `npx tsc --noEmit` | clean |
| `npm test` (unit tests for record sync, onboarding rules, walk-in merge, portal slots/credits/eligibility/extensions, organisation directory, coach-form validation, cancellation rules, internship calendar / attendance / geofence / scoring / rubrics / feedback / certificate / mentor import (checked against PHP `similar_text`) / xlsx reader / API guards) | 86 / 86 pass |
| `npm run build` | succeeds; no `qwerty123` or service-role strings in `dist/` |
| Live e2e — authentication, lockout, RLS | 29 / 29 pass |
| Live e2e — onboarding, portal login, deactivation, coach flags, settings scoping, `updated_at` | 19 / 19 pass |
| Live e2e — portal slots, request rules, notifications, auto-assign, package guard, extension response, direct writes blocked | 26 / 26 pass |
| Live e2e — athlete self-cancel: reason, X−1−20, cutoff, allocation/request/registration sync, role and RLS checks | 13 / 13 pass |
| Live e2e — coach registration, upsert, directory RLS, coach onboarding, coach sees only its squad | 10 / 10 pass |
| Live e2e — internship: registration validation, batch code, intern login, RLS, pre-evaluation, final timer, attendance window, NOC, profile protection, feedback, hub / read-only registry, mentor checks, import preview, certificate issue, college coordinator login and scoping, password reset (`MAIL_DISABLED=1`; storage objects, users and rows removed afterwards) | 56 / 56 pass |

### 6.4 Still open

| Plan step | Item |
|---|---|
| 3 | `FrontdeskWalkinsModals` still uses `DEMO_PACKAGES`; Specialist reports hub. (Group sessions and unlock requests were re-checked on 2026-12-22: both are saved to Supabase; the browser copy is only a cache.) |
| 4 | Dynamic data ingestion, reports configuration and branding. Projects and AMS are out of scope by request. |
| 5 | E-mail for the other legacy flows (appointment requests, joining-form receipt, portal credentials from onboarding), scheduled jobs (legacy cron scripts such as `send_intern_pre_eval_reminder.php`), storage buckets for non-intern documents. SMTP credentials must be set in the server environment before any mail is sent. |
| — | Mentor allocation needs Specialists in Physiotherapy or S&C with the `mentor` permission; none hold it yet, so new interns are registered without an automatic mentor until IT grants it. |


### 6.5 Supabase persistence check (2026-12-22)

Every insert/update in `src/` and `server/` (208 calls) was extracted with the TypeScript compiler and compared with the live schema; the fixed payloads were then executed as real users under RLS inside a rolled-back transaction.

| Problem | Effect before the fix | Fix |
|---|---|---|
| `specialist_departments` insert sent a `Date.now()` id (overflows INTEGER) plus two non-columns; error ignored | Department assignments never reached Supabase; activation/deactivation was browser-only | Insert only real columns, keep the DB id, persist activate/deactivate, surface errors; list reads Supabase even when empty (no demo rows) |
| `programmes` insert: same id problem, non-columns, and the generated `remaining_sessions` | Programmes could never be saved; session counts browser-only | Same treatment; `incrementProgrammeCompletedSession` now updates Supabase |
| `reschedule_queue` insert: `Date.now()` id + `athlete_name` | Sessions stopped by a specialist never appeared in the Front Desk / IT reschedule queue | Insert real columns; warn the user if it fails |
| `nutrition_dietary_recalls` insert: `Date.now()` id; recall edits/submission never saved | Recall tokens and specialist comments existed only in one browser | Insert without id; save edits and submission to Supabase |
| `packages.duration_info` / `category` missing (legacy had both) | IT Control silently dropped them | Migration `20261222000100` adds the columns |
| Complimentary leave balances read from browser storage that nothing wrote | Staff could never take CMPL leave | IT Support / Super Admin allocation panel (Attendance → Leave Policies), stored in `app_settings.attendance_cmpl_balances` (IT-only write via RLS); legacy 1-month expiry and deduction rules |

AMS: code removed; `20261221000100_remove_ams.sql` applied (permission triggers no longer reference AMS, the 2 `ams` permission rows deleted). `20261222000200_drop_ams_column.sql` drops `profiles.ams_permission` and must be applied only after this version is deployed, because the currently deployed build still writes that column when creating users.

Not changed: `ClinicalWorkspaceView.tsx` sends a non-existent `athlete_id` to `physio_session_reports`, but the view is not imported anywhere; `BillingView` sends a fixed `department_name` label to `treatment_prices` that the API drops (`department_id` is stored).

### 6.6 Earned-leave accrual (2026-12-22)

Ported from legacy `includes/leave_policy_settings.php` into `src/lib/leaveAccrual.ts` (unit-tested in `tests/leave-accrual.test.ts`):
EL = floor(attended days in the leave year ÷ working-days-per-EL-day), capped at the annual entitlement, plus carry-forward
(previous year's earned minus EL used, capped), minus pending/approved EL. SL and RH balances use the same leave year.
Balances are computed from `staff_attendance` and `leave_requests` each time, so they cannot drift (legacy cached them in
`consultant_leave_quotas.el_balance`).

| Legacy | Now |
|---|---|
| `leave_cycle_start_month/day` (it_leave_management.php calendar tab) | Leave-year start month/day in Attendance → Leave Policies (saved in `attendance_leave_policy`) |
| Probation personal cycles (`el_acc_start_override`, `ajax_it_save_probation_cycle.php`) | Per-staff "Personal cycle start" in the EL table; `app_settings.attendance_el_cycles`, IT Support / Super Admin write only (migration `20261222000300`) |
| "Reset EL accrual" (`leave_policy_reset_user_el_accrual`) | Sets a personal cycle from today: earlier attendance and carry-forward dropped |
| "Fix & Sync EL" (`bulk_fix_it_support_el`) | Corrects attendance rows saved with role "Admin" for IT Support / Frontdesk / Super Admin users, then recalculates |
| Balance checked on apply (`save_leave_application.php`) | Leave screen and My Attendance form both use the computed balances; My Attendance now records the real number of days instead of always 1 |

Deliberate deviations: (1) a day counts as attended when its status is Present, Out of Office or Completed (this app moves one row through those states during the day; legacy kept "Present"); (2) all pending/approved EL and RH in the leave year is deducted, including future-dated requests (legacy only counted up to today, which let staff re-book future EL); (3) Director, Accountant and Intern Coordinator, which exist only in this app, are included in the EL staff list.

Still client-side: like the other leave types, the balance check runs in the browser; a server-side check on `leave_requests` inserts would match legacy's server enforcement.

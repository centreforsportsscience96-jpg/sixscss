-- Internship programme (legacy submit_data.php intern branch, intern_dashboard.php, intern_pre_evaluation.php,
-- intern_final_assessment.php, intern_attendance.php / save_intern_attendance.php, internship_coordinator.php,
-- specialist_interns.php, specialist_intern_assessments.php + save_*_weekly_eval.php, intern_feedback_*,
-- api_internship_certificate_send.php / issue_certificate.php, includes/mentor_rotation_helper.php,
-- includes/internship_holidays_helper.php, get_colleges.php) and per-user permissions (includes/rbac.php
-- permissions + user_permissions).
--
-- Additive only: new tables, new nullable / defaulted columns on registrations, new helper functions, and
-- policy changes listed below. No existing row is modified except:
--   * user_permissions is seeded from the existing profiles.ams_permission / centre_head_permission flags
--     (copied as they are; the flags themselves are not changed);
--   * internship_colleges is seeded with the legacy get_colleges.php list when empty.
--
-- Policy changes to existing objects:
--   * app_is_staff() also excludes the new external 'College Coordinator' role (legacy College / Company
--     login: a college's internship coordinator, identified by registrations.coord_email);
--   * app_my_registration_ids() lets a College Coordinator read the intern registrations whose coord_email
--     is their login e-mail (legacy coach_dashboard.php coordinator mode);
--   * app_settings staff_general no longer covers internship_% / mentor_management_enabled /
--     it_user_permissions; those keys get their own read/write rules (legacy: coordinator / SA / IT only).
--
-- Writes that carry business rules (answer keys, timers, geofence, batch codes, mentor rotation, certificate
-- issue) go through /api/intern/* with the service role; the tables below give API clients read access
-- scoped by RLS and, where legacy allowed direct edits, write access for the legacy roles.

BEGIN;

-- ---------------------------------------------------------------------------------------------------------
-- 1. Per-user permissions (legacy permissions + user_permissions tables)
-- ---------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.user_permissions (
  user_id    uuid NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
  permission text NOT NULL CHECK (permission ~ '^[a-z][a-z_]{1,62}$'),
  granted_by uuid,
  granted_at timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (user_id, permission)
);
CREATE INDEX IF NOT EXISTS user_permissions_permission_idx ON public.user_permissions (permission);

ALTER TABLE public.user_permissions ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.user_permissions FROM anon;

CREATE OR REPLACE FUNCTION public.app_has_permission(p_permission text)
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT EXISTS (
    SELECT 1
    FROM public.user_permissions up
    JOIN public.profiles p ON p.id = up.user_id
    WHERE up.user_id = auth.uid()
      AND up.permission = p_permission
      AND COALESCE(p.is_active, TRUE) AND NOT COALESCE(p.is_suspended, FALSE)
  )
$$;
REVOKE ALL ON FUNCTION public.app_has_permission(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.app_has_permission(text) TO authenticated, service_role;

DROP POLICY IF EXISTS user_permissions_read ON public.user_permissions;
CREATE POLICY user_permissions_read ON public.user_permissions
  FOR SELECT TO authenticated
  USING (user_id = auth.uid() OR public.app_is_staff());

DROP POLICY IF EXISTS user_permissions_it_write ON public.user_permissions;
CREATE POLICY user_permissions_it_write ON public.user_permissions
  FOR ALL TO authenticated
  USING (public.app_has_role('IT Support', 'Super Admin'))
  WITH CHECK (public.app_has_role('IT Support', 'Super Admin'));

-- Keep the two legacy boolean flags on profiles and the permission rows in step, in both directions.
CREATE OR REPLACE FUNCTION public.user_permissions_sync_profile_flags()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_user uuid := COALESCE(NEW.user_id, OLD.user_id);
  v_perm text := COALESCE(NEW.permission, OLD.permission);
  v_has  boolean;
BEGIN
  IF v_perm NOT IN ('ams', 'centre_head') THEN
    RETURN NULL;
  END IF;
  v_has := EXISTS (SELECT 1 FROM public.user_permissions WHERE user_id = v_user AND permission = v_perm);
  IF v_perm = 'ams' THEN
    UPDATE public.profiles SET ams_permission = v_has WHERE id = v_user AND ams_permission IS DISTINCT FROM v_has;
  ELSE
    UPDATE public.profiles SET centre_head_permission = v_has WHERE id = v_user AND centre_head_permission IS DISTINCT FROM v_has;
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_user_permissions_sync_profile_flags ON public.user_permissions;
CREATE TRIGGER trg_user_permissions_sync_profile_flags
  AFTER INSERT OR DELETE ON public.user_permissions
  FOR EACH ROW EXECUTE FUNCTION public.user_permissions_sync_profile_flags();

CREATE OR REPLACE FUNCTION public.profiles_sync_permission_rows()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF NEW.ams_permission IS DISTINCT FROM OLD.ams_permission THEN
    IF COALESCE(NEW.ams_permission, FALSE) THEN
      INSERT INTO public.user_permissions (user_id, permission) VALUES (NEW.id, 'ams') ON CONFLICT DO NOTHING;
    ELSE
      DELETE FROM public.user_permissions WHERE user_id = NEW.id AND permission = 'ams';
    END IF;
  END IF;
  IF NEW.centre_head_permission IS DISTINCT FROM OLD.centre_head_permission THEN
    IF COALESCE(NEW.centre_head_permission, FALSE) THEN
      INSERT INTO public.user_permissions (user_id, permission) VALUES (NEW.id, 'centre_head') ON CONFLICT DO NOTHING;
    ELSE
      DELETE FROM public.user_permissions WHERE user_id = NEW.id AND permission = 'centre_head';
    END IF;
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_profiles_sync_permission_rows ON public.profiles;
CREATE TRIGGER trg_profiles_sync_permission_rows
  AFTER UPDATE OF ams_permission, centre_head_permission ON public.profiles
  FOR EACH ROW EXECUTE FUNCTION public.profiles_sync_permission_rows();

CREATE OR REPLACE FUNCTION public.profiles_seed_permission_rows()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF COALESCE(NEW.ams_permission, FALSE) THEN
    INSERT INTO public.user_permissions (user_id, permission) VALUES (NEW.id, 'ams') ON CONFLICT DO NOTHING;
  END IF;
  IF COALESCE(NEW.centre_head_permission, FALSE) THEN
    INSERT INTO public.user_permissions (user_id, permission) VALUES (NEW.id, 'centre_head') ON CONFLICT DO NOTHING;
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_profiles_seed_permission_rows ON public.profiles;
CREATE TRIGGER trg_profiles_seed_permission_rows
  AFTER INSERT ON public.profiles
  FOR EACH ROW EXECUTE FUNCTION public.profiles_seed_permission_rows();

-- Seed from the current flags, unchanged.
INSERT INTO public.user_permissions (user_id, permission)
SELECT id, 'ams' FROM public.profiles WHERE COALESCE(ams_permission, FALSE)
ON CONFLICT DO NOTHING;
INSERT INTO public.user_permissions (user_id, permission)
SELECT id, 'centre_head' FROM public.profiles WHERE COALESCE(centre_head_permission, FALSE)
ON CONFLICT DO NOTHING;

-- ---------------------------------------------------------------------------------------------------------
-- 2. Roles: external College Coordinator; internship administrators
-- ---------------------------------------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_is_staff()
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT COALESCE(
    public.app_current_role() IS NOT NULL
    AND public.app_current_role() NOT IN ('Athlete', 'Visitor', 'Interns', 'Intern', 'Coach', 'College Coordinator'),
    FALSE)
$$;

CREATE OR REPLACE FUNCTION public.app_my_registration_ids()
RETURNS SETOF integer LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT r.id
  FROM public.registrations r
  JOIN public.profiles p ON p.id = auth.uid()
  WHERE COALESCE(p.is_active, TRUE) AND NOT COALESCE(p.is_suspended, FALSE)
    AND (
          r.id = p.registration_id
       OR (p.role IN ('Athlete', 'Visitor', 'Interns', 'Intern')
           AND NULLIF(TRIM(r.email), '') IS NOT NULL AND LOWER(TRIM(r.email)) = LOWER(TRIM(p.email)))
       OR (p.role = 'Coach'
           AND (LOWER(TRIM(COALESCE(r.coach_email, ''))) = LOWER(TRIM(p.email))
             OR LOWER(TRIM(COALESCE(r.coord_email, ''))) = LOWER(TRIM(p.email))))
       OR (p.role = 'College Coordinator'
           AND LOWER(TRIM(COALESCE(r.category, ''))) = 'intern'
           AND LOWER(TRIM(COALESCE(r.coord_email, ''))) = LOWER(TRIM(p.email)))
    )
$$;

-- Internship administrator: legacy "Super Admin or internship_coordinator permission"; IT Support and the
-- app's internal Intern Coordinator role are included because the new app routes both to the coordinator hub.
CREATE OR REPLACE FUNCTION public.app_is_internship_admin()
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT public.app_has_role('Super Admin', 'IT Support', 'Intern Coordinator')
      OR (public.app_is_staff() AND public.app_has_permission('internship_coordinator'))
$$;
REVOKE ALL ON FUNCTION public.app_is_internship_admin() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.app_is_internship_admin() TO authenticated, service_role;

-- ---------------------------------------------------------------------------------------------------------
-- 3. Registration columns used by the intern flow (legacy registrations columns)
-- ---------------------------------------------------------------------------------------------------------
ALTER TABLE public.registrations
  ADD COLUMN IF NOT EXISTS aadhaar_number         varchar(12),
  ADD COLUMN IF NOT EXISTS passport_number        varchar(20),
  ADD COLUMN IF NOT EXISTS photo_path             text,
  ADD COLUMN IF NOT EXISTS noc_path               text,
  ADD COLUMN IF NOT EXISTS id_card_path           text,
  ADD COLUMN IF NOT EXISTS noc_brought            boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS noc_verified           boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS photo_verified         boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS pre_paid               boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS payment_bank           varchar(100),
  ADD COLUMN IF NOT EXISTS batch_code             varchar(20),
  ADD COLUMN IF NOT EXISTS batch_number           integer,
  ADD COLUMN IF NOT EXISTS reason_for_internship  text,
  ADD COLUMN IF NOT EXISTS specialization         varchar(200),
  ADD COLUMN IF NOT EXISTS degree_completion_date date,
  ADD COLUMN IF NOT EXISTS certificate_issued     boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS certificate_issued_at  timestamptz,
  ADD COLUMN IF NOT EXISTS remarks                text,
  ADD COLUMN IF NOT EXISTS strong_area_1          varchar(255),
  ADD COLUMN IF NOT EXISTS strong_area_2          varchar(255),
  ADD COLUMN IF NOT EXISTS strong_area_3          varchar(255),
  ADD COLUMN IF NOT EXISTS level                  varchar(50),
  ADD COLUMN IF NOT EXISTS how_know_css           varchar(255);

CREATE INDEX IF NOT EXISTS registrations_batch_code_idx ON public.registrations (batch_code);
CREATE INDEX IF NOT EXISTS registrations_coord_email_idx ON public.registrations (LOWER(TRIM(coord_email)));

-- The intern's own registration id (intern logins are linked through profiles.registration_id).
CREATE OR REPLACE FUNCTION public.app_my_intern_registration_id()
RETURNS integer LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT p.registration_id
  FROM public.profiles p
  WHERE p.id = auth.uid() AND p.role IN ('Interns', 'Intern')
    AND COALESCE(p.is_active, TRUE) AND NOT COALESCE(p.is_suspended, FALSE)
$$;
REVOKE ALL ON FUNCTION public.app_my_intern_registration_id() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.app_my_intern_registration_id() TO authenticated, service_role;

-- ---------------------------------------------------------------------------------------------------------
-- 4. Programme tables
-- ---------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.internship_colleges (
  id                bigserial PRIMARY KEY,
  college_name      varchar(255) NOT NULL,
  coordinator_name  varchar(255) NOT NULL DEFAULT '',
  coordinator_phone varchar(20)  NOT NULL DEFAULT '',
  coordinator_email varchar(255) NOT NULL DEFAULT '',
  created_at        timestamptz NOT NULL DEFAULT now(),
  updated_at        timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT internship_colleges_name_key UNIQUE (college_name)
);

INSERT INTO public.internship_colleges (college_name, coordinator_name, coordinator_phone, coordinator_email)
SELECT v.* FROM (VALUES
  ('Hosmat College of Physiotherapy', 'Annie', '8660781904', 'hhei.bng@gmail.com'),
  ('Sanjay Gandhi Institute', '', '', ''),
  ('R V College of Physiotherapy', '', '', ''),
  ('Hillside College of Physiotherapy', '', '', ''),
  ('Alvas College of Physiotherapy', '', '', ''),
  ('Krupanidha College of Physiotherapy', '', '', ''),
  ('Manjunatha College of Physiotherapy', '', '', ''),
  ('The Oxford College of Physiotherapy', 'Janani Radhakrishnan', '8825934550', 'jananiradhakrishnan11@gmail.com'),
  ('Tripura Institute of Paramedical science', '', '', ''),
  ('Acharya Institute', 'Dr. Meghana (PT)', '8617449290', ''),
  ('Columbia College', '', '', '')
) AS v(college_name, coordinator_name, coordinator_phone, coordinator_email)
WHERE NOT EXISTS (SELECT 1 FROM public.internship_colleges);

CREATE TABLE IF NOT EXISTS public.batch_start_dates (
  batch_code varchar(20) PRIMARY KEY,
  start_date date NOT NULL,
  created_by uuid,
  created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.batch_assessments (
  id         bigserial PRIMARY KEY,
  batch_code varchar(20) NOT NULL UNIQUE,
  status     varchar(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'active', 'completed')),
  updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.internship_holidays (
  id           bigserial PRIMARY KEY,
  batch_number integer NOT NULL,
  holiday_date date NOT NULL,
  created_at   timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT internship_holidays_batch_date_key UNIQUE (batch_number, holiday_date)
);

CREATE TABLE IF NOT EXISTS public.intern_mentor_assignments (
  registration_id  integer PRIMARY KEY REFERENCES public.registrations(id) ON DELETE CASCADE,
  week_1_mentor_id uuid REFERENCES public.profiles(id) ON DELETE SET NULL,
  week_2_mentor_id uuid REFERENCES public.profiles(id) ON DELETE SET NULL,
  week_3_mentor_id uuid REFERENCES public.profiles(id) ON DELETE SET NULL,
  week_4_mentor_id uuid REFERENCES public.profiles(id) ON DELETE SET NULL,
  updated_by       uuid,
  updated_at       timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.mentor_rotation_state (
  id              smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  pointer_user_id uuid,
  updated_at      timestamptz NOT NULL DEFAULT now()
);
INSERT INTO public.mentor_rotation_state (id) VALUES (1) ON CONFLICT DO NOTHING;

CREATE TABLE IF NOT EXISTS public.mentor_rotation_log (
  id                  bigserial PRIMARY KEY,
  registration_id     integer NOT NULL,
  assigned_mentor_id  uuid NOT NULL,
  batch_month         varchar(7) NOT NULL,
  pointer_position    integer NOT NULL,
  active_mentor_count integer NOT NULL,
  logged_at           timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS mentor_rotation_log_registration_idx ON public.mentor_rotation_log (registration_id);
CREATE INDEX IF NOT EXISTS mentor_rotation_log_batch_idx ON public.mentor_rotation_log (batch_month);

CREATE TABLE IF NOT EXISTS public.internship_assessment_config (
  assessment_type varchar(40) PRIMARY KEY CHECK (assessment_type IN ('pre_evaluation', 'weekly_assessments', 'final_assessment')),
  payload_json    jsonb NOT NULL,
  updated_by      uuid,
  updated_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.intern_pre_evaluation (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL UNIQUE REFERENCES public.registrations(id) ON DELETE CASCADE,
  q1 char(1), q2 char(1), q3 char(1), q4 char(1), q5 char(1), q6 char(1), q7 char(1), q8 char(1), q9 char(1), q10 char(1),
  q11 char(1), q12 char(1), q13 char(1), q14 char(1), q15 char(1), q16 char(1), q17 char(1), q18 char(1), q19 char(1), q20 char(1),
  q21_text        text,
  q22_text        text,
  total_marks     integer NOT NULL DEFAULT 0,
  auto_submitted  boolean NOT NULL DEFAULT false,
  submitted_at    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.intern_final_assessment (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL UNIQUE REFERENCES public.registrations(id) ON DELETE CASCADE,
  started_at      timestamptz,
  submitted_at    timestamptz,
  answers_json    jsonb NOT NULL DEFAULT '{}'::jsonb,
  score           integer NOT NULL DEFAULT 0,
  total_questions integer NOT NULL DEFAULT 20,
  auto_submitted  boolean NOT NULL DEFAULT false,
  created_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.intern_weekly_evaluations (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
  eval_type       varchar(20) NOT NULL CHECK (eval_type IN ('sports_science', 'sports_physio', 'clinical_physio', 'snc')),
  week_number     smallint NOT NULL CHECK (week_number BETWEEN 1 AND 4),
  mentor_name     varchar(255) NOT NULL DEFAULT '',
  eval_date       date NOT NULL,
  ratings         jsonb NOT NULL,
  comments        jsonb NOT NULL DEFAULT '{}'::jsonb,
  final_score     integer NOT NULL DEFAULT 0,
  created_by      uuid,
  created_at      timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT intern_weekly_evaluations_once UNIQUE (registration_id, eval_type, week_number)
);

CREATE TABLE IF NOT EXISTS public.specialist_intern_assessments (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
  assessment_type varchar(20) NOT NULL CHECK (assessment_type IN ('weekly_1', 'weekly_2', 'weekly_3', 'weekly_4', 'final')),
  basis           text,
  created_by      uuid,
  created_at      timestamptz NOT NULL DEFAULT now(),
  completed_at    timestamptz
);
CREATE INDEX IF NOT EXISTS specialist_intern_assessments_reg_idx ON public.specialist_intern_assessments (registration_id, assessment_type);

CREATE TABLE IF NOT EXISTS public.internship_certificate_saved (
  registration_id  integer PRIMARY KEY REFERENCES public.registrations(id) ON DELETE CASCADE,
  full_name        varchar(255),
  date_from        varchar(100),
  date_to          varchar(100),
  issued_on        varchar(100),
  coordinator_name varchar(255),
  director_name    varchar(255),
  program_title    varchar(255),
  m_pre   boolean NOT NULL DEFAULT false,
  m_w1    boolean NOT NULL DEFAULT false,
  m_w2    boolean NOT NULL DEFAULT false,
  m_w3    boolean NOT NULL DEFAULT false,
  m_w4    boolean NOT NULL DEFAULT false,
  m_final boolean NOT NULL DEFAULT false,
  updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.intern_feedback_forms (
  id             bigserial PRIMARY KEY,
  title          varchar(255) NOT NULL,
  description    text NOT NULL DEFAULT '',
  questions_json jsonb NOT NULL DEFAULT '[]'::jsonb,
  is_published   boolean NOT NULL DEFAULT false,
  created_by     uuid,
  created_at     timestamptz NOT NULL DEFAULT now(),
  updated_at     timestamptz NOT NULL DEFAULT now()
);

-- Legacy: publishing one form unpublishes every other form.
CREATE OR REPLACE FUNCTION public.intern_feedback_forms_single_published()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF NEW.is_published THEN
    UPDATE public.intern_feedback_forms SET is_published = false, updated_at = now()
    WHERE id <> NEW.id AND is_published;
  END IF;
  RETURN NULL;
END $$;
DROP TRIGGER IF EXISTS trg_intern_feedback_forms_single_published ON public.intern_feedback_forms;
CREATE TRIGGER trg_intern_feedback_forms_single_published
  AFTER INSERT OR UPDATE OF is_published ON public.intern_feedback_forms
  FOR EACH ROW WHEN (NEW.is_published) EXECUTE FUNCTION public.intern_feedback_forms_single_published();

CREATE TABLE IF NOT EXISTS public.intern_feedback_submissions (
  id              bigserial PRIMARY KEY,
  form_id         bigint NOT NULL REFERENCES public.intern_feedback_forms(id) ON DELETE CASCADE,
  registration_id integer NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
  answers_json    jsonb NOT NULL DEFAULT '{}'::jsonb,
  submitted_at    timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT intern_feedback_submissions_once UNIQUE (form_id, registration_id)
);

CREATE TABLE IF NOT EXISTS public.intern_self_attendance (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
  attendance_date date NOT NULL,
  start_type      varchar(20) NOT NULL CHECK (start_type IN ('in_office', 'out_of_office', 'leave')),
  start_ts        timestamptz NOT NULL,
  location        varchar(255),
  reason          text,
  end_ts          timestamptz,
  created_at      timestamptz NOT NULL DEFAULT now(),
  updated_at      timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT intern_self_attendance_day_key UNIQUE (registration_id, attendance_date)
);
CREATE INDEX IF NOT EXISTS intern_self_attendance_date_idx ON public.intern_self_attendance (attendance_date);

CREATE TABLE IF NOT EXISTS public.intern_self_attendance_log (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
  attendance_date date NOT NULL,
  logged_at       timestamptz NOT NULL DEFAULT now(),
  action          varchar(32) NOT NULL,
  location        varchar(255),
  reason          text,
  actor_id        uuid
);
CREATE INDEX IF NOT EXISTS intern_self_attendance_log_reg_idx ON public.intern_self_attendance_log (registration_id, attendance_date);

CREATE TABLE IF NOT EXISTS public.intern_attendance (
  id              bigserial PRIMARY KEY,
  registration_id integer NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
  attendance_date date NOT NULL,
  status          varchar(10) NOT NULL CHECK (status IN ('present', 'absent')),
  marked_by       uuid,
  marked_at       timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT intern_attendance_day_key UNIQUE (registration_id, attendance_date)
);

-- ---------------------------------------------------------------------------------------------------------
-- 5. RLS
-- ---------------------------------------------------------------------------------------------------------
DO $$
DECLARE tbl text;
BEGIN
  FOREACH tbl IN ARRAY ARRAY[
    'internship_colleges', 'batch_start_dates', 'batch_assessments', 'internship_holidays',
    'intern_mentor_assignments', 'mentor_rotation_state', 'mentor_rotation_log', 'internship_assessment_config',
    'intern_pre_evaluation', 'intern_final_assessment', 'intern_weekly_evaluations',
    'specialist_intern_assessments', 'internship_certificate_saved', 'intern_feedback_forms',
    'intern_feedback_submissions', 'intern_self_attendance', 'intern_self_attendance_log', 'intern_attendance'
  ] LOOP
    EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', tbl);
    IF tbl <> 'internship_colleges' THEN
      EXECUTE format('REVOKE ALL ON public.%I FROM anon', tbl);
    END IF;
  END LOOP;
END $$;

-- Reference data: colleges are public (registration form); batch dates / holidays readable when signed in.
DROP POLICY IF EXISTS internship_colleges_public_read ON public.internship_colleges;
CREATE POLICY internship_colleges_public_read ON public.internship_colleges
  FOR SELECT TO anon, authenticated USING (TRUE);

DO $$
DECLARE tbl text;
BEGIN
  FOREACH tbl IN ARRAY ARRAY['internship_colleges', 'batch_start_dates', 'batch_assessments', 'internship_holidays',
                             'intern_mentor_assignments', 'internship_assessment_config', 'internship_certificate_saved',
                             'intern_feedback_forms'] LOOP
    EXECUTE format('DROP POLICY IF EXISTS internship_admin_write ON public.%I', tbl);
    EXECUTE format('CREATE POLICY internship_admin_write ON public.%I FOR ALL TO authenticated
                    USING (public.app_is_internship_admin()) WITH CHECK (public.app_is_internship_admin())', tbl);
  END LOOP;

  FOREACH tbl IN ARRAY ARRAY['batch_start_dates', 'batch_assessments', 'internship_holidays'] LOOP
    EXECUTE format('DROP POLICY IF EXISTS signed_in_read ON public.%I', tbl);
    EXECUTE format('CREATE POLICY signed_in_read ON public.%I FOR SELECT TO authenticated USING (TRUE)', tbl);
  END LOOP;

  -- Per-intern records: staff, the intern, and their coach / college coordinator may read.
  FOREACH tbl IN ARRAY ARRAY['intern_mentor_assignments', 'intern_pre_evaluation', 'intern_final_assessment',
                             'intern_weekly_evaluations', 'internship_certificate_saved', 'intern_self_attendance',
                             'intern_self_attendance_log', 'intern_attendance'] LOOP
    EXECUTE format('DROP POLICY IF EXISTS intern_record_read ON public.%I', tbl);
    EXECUTE format('CREATE POLICY intern_record_read ON public.%I FOR SELECT TO authenticated
                    USING (public.app_is_staff() OR registration_id IN (SELECT public.app_my_registration_ids()))', tbl);
  END LOOP;

  FOREACH tbl IN ARRAY ARRAY['mentor_rotation_state', 'mentor_rotation_log'] LOOP
    EXECUTE format('DROP POLICY IF EXISTS internship_admin_read ON public.%I', tbl);
    EXECUTE format('CREATE POLICY internship_admin_read ON public.%I FOR SELECT TO authenticated
                    USING (public.app_is_internship_admin())', tbl);
  END LOOP;
END $$;

DROP POLICY IF EXISTS specialist_intern_assessments_staff_read ON public.specialist_intern_assessments;
CREATE POLICY specialist_intern_assessments_staff_read ON public.specialist_intern_assessments
  FOR SELECT TO authenticated USING (public.app_is_staff());

-- Weekly rubric labels are not secret; MCQ configs (answer keys) are admin-only and served to interns by the API.
DROP POLICY IF EXISTS assessment_config_weekly_staff_read ON public.internship_assessment_config;
CREATE POLICY assessment_config_weekly_staff_read ON public.internship_assessment_config
  FOR SELECT TO authenticated USING (assessment_type = 'weekly_assessments' AND public.app_is_staff());

DROP POLICY IF EXISTS feedback_forms_read ON public.intern_feedback_forms;
CREATE POLICY feedback_forms_read ON public.intern_feedback_forms
  FOR SELECT TO authenticated USING (public.app_is_staff() OR is_published);

-- Legacy intern_feedback_responses.php: Super Admin, IT, coordinators and mentor specialists.
DROP POLICY IF EXISTS feedback_submissions_read ON public.intern_feedback_submissions;
CREATE POLICY feedback_submissions_read ON public.intern_feedback_submissions
  FOR SELECT TO authenticated
  USING (public.app_is_internship_admin()
         OR (public.app_is_staff() AND public.app_has_permission('mentor'))
         OR registration_id = public.app_my_intern_registration_id());

-- Legacy save_specialist_intern_attendance.php: Specialist, IT Support, Super Admin.
DROP POLICY IF EXISTS intern_attendance_mark ON public.intern_attendance;
CREATE POLICY intern_attendance_mark ON public.intern_attendance
  FOR ALL TO authenticated
  USING (public.app_has_role('Specialist', 'IT Support', 'Super Admin'))
  WITH CHECK (public.app_has_role('Specialist', 'IT Support', 'Super Admin'));

-- ---------------------------------------------------------------------------------------------------------
-- 6. app_settings: internship keys are no longer writable by every staff member
-- ---------------------------------------------------------------------------------------------------------
DROP POLICY IF EXISTS staff_general ON public.app_settings;
CREATE POLICY staff_general ON public.app_settings
  FOR ALL TO authenticated
  USING (public.app_is_staff()
         AND setting_key::text NOT LIKE 'payroll\_%'
         AND setting_key::text NOT LIKE 'user\_profile\_%'
         AND setting_key::text NOT LIKE 'internship\_%'
         AND setting_key::text NOT IN ('mentor_management_enabled', 'it_user_permissions'))
  WITH CHECK (public.app_is_staff()
         AND setting_key::text NOT LIKE 'payroll\_%'
         AND setting_key::text NOT LIKE 'user\_profile\_%'
         AND setting_key::text NOT LIKE 'internship\_%'
         AND setting_key::text NOT IN ('mentor_management_enabled', 'it_user_permissions'));

DROP POLICY IF EXISTS internship_settings_read ON public.app_settings;
CREATE POLICY internship_settings_read ON public.app_settings
  FOR SELECT TO authenticated
  USING (public.app_is_staff()
         AND (setting_key::text LIKE 'internship\_%' OR setting_key::text = 'mentor_management_enabled'));

DROP POLICY IF EXISTS internship_settings_write ON public.app_settings;
CREATE POLICY internship_settings_write ON public.app_settings
  FOR ALL TO authenticated
  USING (setting_key::text LIKE 'internship\_%' AND public.app_is_internship_admin())
  WITH CHECK (setting_key::text LIKE 'internship\_%' AND public.app_is_internship_admin());

DROP POLICY IF EXISTS it_only_settings ON public.app_settings;
CREATE POLICY it_only_settings ON public.app_settings
  FOR ALL TO authenticated
  USING (setting_key::text IN ('mentor_management_enabled', 'it_user_permissions')
         AND public.app_has_role('IT Support', 'Super Admin'))
  WITH CHECK (setting_key::text IN ('mentor_management_enabled', 'it_user_permissions')
         AND public.app_has_role('IT Support', 'Super Admin'));

-- ---------------------------------------------------------------------------------------------------------
-- 7. Mentor rotation and batch numbering (service role only; serialised with locks)
-- ---------------------------------------------------------------------------------------------------------
-- Legacy get_active_mentors_by_departments(['Physiotherapy', 'Strength & Conditioning']): Specialists with the
-- mentor permission, active, in a Physiotherapy or S&C department (primary, mapped or specialist department).
CREATE OR REPLACE FUNCTION public.intern_active_mentors()
RETURNS TABLE (user_id uuid, full_name text, department_name text, ord bigint)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT m.id, m.full_name, m.department_name, row_number() OVER (ORDER BY m.created_at, m.id)
  FROM (
    SELECT p.id, COALESCE(NULLIF(TRIM(p.full_name), ''), p.email)::text AS full_name,
           MIN(d.name)::text AS department_name, p.created_at
    FROM public.profiles p
    JOIN public.user_permissions up ON up.user_id = p.id AND up.permission = 'mentor'
    JOIN public.staff s ON s.user_id = p.id
    JOIN public.departments d ON (
         d.id = s.primary_department_id
      OR d.id IN (SELECT udm.department_id FROM public.user_department_mapping udm WHERE udm.staff_id = s.id)
      OR d.id IN (SELECT sd.department_id FROM public.specialist_departments sd
                  WHERE sd.staff_id = s.id AND COALESCE(sd.is_active, TRUE)))
    WHERE p.role = 'Specialist'
      AND COALESCE(p.is_active, TRUE) AND NOT COALESCE(p.is_suspended, FALSE)
      AND (d.name ILIKE 'physiotherapy%' OR d.name ILIKE 'strength%conditioning%')
      AND (auth.uid() IS NULL OR public.app_is_staff())
    GROUP BY p.id, p.full_name, p.email, p.created_at
  ) m
  ORDER BY 4
$$;
REVOKE ALL ON FUNCTION public.intern_active_mentors() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.intern_active_mentors() TO authenticated, service_role;

-- Legacy auto_allocate_mentor_for_intern(): next mentor after the pointer (round robin), same mentor for all
-- four weeks, pointer advanced under a row lock, allocation logged.
CREATE OR REPLACE FUNCTION public.intern_allocate_mentor(p_registration_id integer, p_batch_month text)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_ids   uuid[];
  v_names text[];
  v_cur   uuid;
  v_idx   integer;
  v_next  uuid;
BEGIN
  IF p_registration_id IS NULL OR p_registration_id <= 0 THEN
    RETURN jsonb_build_object('success', false, 'message', 'Invalid registration ID');
  END IF;
  SELECT array_agg(m.user_id ORDER BY m.ord), array_agg(m.full_name ORDER BY m.ord)
    INTO v_ids, v_names
  FROM public.intern_active_mentors() m;
  IF v_ids IS NULL OR array_length(v_ids, 1) IS NULL THEN
    RETURN jsonb_build_object('success', false, 'message', 'No active Physio/S&C mentors found for auto-allocation');
  END IF;
  IF EXISTS (SELECT 1 FROM public.intern_mentor_assignments WHERE registration_id = p_registration_id) THEN
    RETURN jsonb_build_object('success', false, 'message', 'Mentor assignments already exist for this intern');
  END IF;

  SELECT pointer_user_id INTO v_cur FROM public.mentor_rotation_state WHERE id = 1 FOR UPDATE;
  v_idx := array_position(v_ids, v_cur);
  IF v_idx IS NULL THEN
    v_idx := 1;
  ELSE
    v_idx := (v_idx % array_length(v_ids, 1)) + 1;
  END IF;
  v_next := v_ids[v_idx];
  UPDATE public.mentor_rotation_state SET pointer_user_id = v_next, updated_at = now() WHERE id = 1;

  INSERT INTO public.intern_mentor_assignments
    (registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id, updated_at)
  VALUES (p_registration_id, v_next, v_next, v_next, v_next, now());

  INSERT INTO public.mentor_rotation_log
    (registration_id, assigned_mentor_id, batch_month, pointer_position, active_mentor_count)
  VALUES (p_registration_id, v_next, LEFT(COALESCE(p_batch_month, to_char(now(), 'YYYY-MM')), 7), v_idx - 1, array_length(v_ids, 1));

  RETURN jsonb_build_object('success', true, 'assigned_mentor_id', v_next, 'mentor_name', v_names[v_idx],
                            'message', 'Mentor auto-allocated: ' || v_names[v_idx] || ' (all 4 weeks)');
END $$;
REVOKE ALL ON FUNCTION public.intern_allocate_mentor(integer, text) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.intern_allocate_mentor(integer, text) TO service_role;

-- Legacy submit_data.php batch numbering. Batch link (slug MM/YY): NNN/MM/YY, 50 per batch. Otherwise the
-- college code NN/COL/MM/YY plus the monthly batch_number (50 per batch). Serialised by an advisory lock.
CREATE OR REPLACE FUNCTION public.intern_assign_batch(p_registration_id integer, p_batch_slug text, p_college text, p_reg_date date)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  c_cap        constant integer := 50;
  v_code       text;
  v_num        integer := 1;
  v_last       text;
  v_count      integer;
  v_short      text;
  v_key        text;
  v_month_from date := date_trunc('month', p_reg_date)::date;
  v_month_to   date := (date_trunc('month', p_reg_date) + interval '1 month - 1 day')::date;
BEGIN
  PERFORM pg_advisory_xact_lock(hashtext('intern_assign_batch'));

  IF COALESCE(p_batch_slug, '') ~ '^[0-9]{2}/[0-9]{2}$' THEN
    SELECT batch_code INTO v_last FROM public.registrations
    WHERE LOWER(TRIM(COALESCE(category, ''))) = 'intern' AND id <> p_registration_id
      AND batch_code LIKE '___/' || p_batch_slug AND length(batch_code) = 9
    ORDER BY batch_code DESC LIMIT 1;
    IF v_last IS NOT NULL THEN
      v_num := substr(v_last, 1, 3)::integer;
      SELECT count(*) INTO v_count FROM public.registrations
      WHERE LOWER(TRIM(COALESCE(category, ''))) = 'intern' AND batch_code = v_last AND id <> p_registration_id;
      IF v_count >= c_cap THEN v_num := v_num + 1; END IF;
    END IF;
    v_code := CASE WHEN v_num < 10 THEN '00' WHEN v_num < 100 THEN '0' ELSE '' END || v_num || '/' || p_batch_slug;
  ELSE
    v_short := LEFT(UPPER(regexp_replace(COALESCE(p_college, ''), '[^A-Za-z0-9]', '', 'g')), 3);
    v_short := rpad(v_short, 3, 'X');
    v_key := v_short || '/' || to_char(p_reg_date, 'MM') || '/' || to_char(p_reg_date, 'YY');
    SELECT count(*) INTO v_count FROM public.registrations
    WHERE LOWER(TRIM(COALESCE(category, ''))) = 'intern' AND id <> p_registration_id AND batch_code LIKE '%/' || v_key;
    v_code := CASE WHEN v_count + 1 < 10 THEN '0' ELSE '' END || (v_count + 1) || '/' || v_key;

    SELECT COALESCE(MAX(batch_number), 0) INTO v_num FROM public.registrations
    WHERE LOWER(TRIM(COALESCE(category, ''))) = 'intern' AND id <> p_registration_id
      AND reg_date BETWEEN v_month_from AND v_month_to;
    IF v_num = 0 THEN
      v_num := 1;
    ELSE
      SELECT count(*) INTO v_count FROM public.registrations
      WHERE LOWER(TRIM(COALESCE(category, ''))) = 'intern' AND id <> p_registration_id
        AND batch_number = v_num AND reg_date BETWEEN v_month_from AND v_month_to;
      IF v_count >= c_cap THEN v_num := v_num + 1; END IF;
    END IF;
  END IF;

  UPDATE public.registrations SET batch_code = v_code, batch_number = v_num WHERE id = p_registration_id;
  RETURN jsonb_build_object('batch_code', v_code, 'batch_number', v_num);
END $$;
REVOKE ALL ON FUNCTION public.intern_assign_batch(integer, text, text, date) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.intern_assign_batch(integer, text, text, date) TO service_role;

-- ---------------------------------------------------------------------------------------------------------
-- 8. Private storage for intern documents (photo, NOC). Only the service role reads / writes; the API hands
--    out short-lived signed URLs to the intern, their coordinator and staff.
-- ---------------------------------------------------------------------------------------------------------
INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES ('intern-documents', 'intern-documents', false, 1048576,
        ARRAY['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
ON CONFLICT (id) DO NOTHING;

COMMIT;

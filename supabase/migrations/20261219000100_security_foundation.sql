-- =============================================================================
-- Security foundation (feature-parity audit C1–C6)
--   * login_attempts      — legacy admin_login.php brute-force lockout
--   * profile_credentials — IT-issued initial passwords, readable only server-side
--   * profiles.registration_id — legacy users.registration_id (athlete / intern link)
--   * role helper functions + privilege-escalation guard on profiles
--   * role-aware RLS replacing every `USING (true)` policy
-- Idempotent: safe to re-run. Does not drop or truncate any table.
-- =============================================================================

BEGIN;

-- -----------------------------------------------------------------------------
-- 1. Tables
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.login_attempts (
    identifier       VARCHAR(191) PRIMARY KEY,
    attempt_count    INT NOT NULL DEFAULT 0,
    first_attempt_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_attempt_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    locked_until     TIMESTAMPTZ
);

CREATE TABLE IF NOT EXISTS public.profile_credentials (
    user_id          UUID PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    initial_password TEXT,
    updated_at       TIMESTAMPTZ DEFAULT NOW()
);

-- Move plaintext initial passwords out of the widely-readable profiles table.
INSERT INTO public.profile_credentials (user_id, initial_password)
SELECT p.id, p.initial_password
FROM public.profiles p
JOIN auth.users u ON u.id = p.id
WHERE p.initial_password IS NOT NULL AND p.initial_password <> ''
ON CONFLICT (user_id) DO UPDATE SET initial_password = EXCLUDED.initial_password, updated_at = NOW();

UPDATE public.profiles SET initial_password = NULL WHERE initial_password IS NOT NULL;

ALTER TABLE public.profiles
    ADD COLUMN IF NOT EXISTS registration_id INT REFERENCES public.registrations(id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS idx_profiles_registration_id ON public.profiles(registration_id);
CREATE INDEX IF NOT EXISTS idx_profiles_username_lower ON public.profiles(LOWER(username));
CREATE INDEX IF NOT EXISTS idx_profiles_email_lower ON public.profiles(LOWER(email));

-- -----------------------------------------------------------------------------
-- 2. Role helpers (SECURITY DEFINER so they can read profiles under RLS)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.app_current_role()
RETURNS TEXT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT p.role
    FROM public.profiles p
    WHERE p.id = auth.uid()
      AND COALESCE(p.is_active, TRUE)
      AND NOT COALESCE(p.is_suspended, FALSE)
$$;

CREATE OR REPLACE FUNCTION public.app_has_role(VARIADIC roles TEXT[])
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT COALESCE(public.app_current_role() = ANY(roles), FALSE)
$$;

-- Staff = any active internal account. Client / external portals are excluded.
CREATE OR REPLACE FUNCTION public.app_is_staff()
RETURNS BOOLEAN LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT COALESCE(
        public.app_current_role() IS NOT NULL
        AND public.app_current_role() NOT IN ('Athlete', 'Visitor', 'Interns', 'Intern', 'Coach'),
        FALSE)
$$;

-- Registrations the current (client-portal) user may see — legacy athlete/intern/coach scoping.
CREATE OR REPLACE FUNCTION public.app_my_registration_ids()
RETURNS SETOF INT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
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
      )
$$;

REVOKE ALL ON FUNCTION public.app_current_role() FROM PUBLIC;
REVOKE ALL ON FUNCTION public.app_has_role(TEXT[]) FROM PUBLIC;
REVOKE ALL ON FUNCTION public.app_is_staff() FROM PUBLIC;
REVOKE ALL ON FUNCTION public.app_my_registration_ids() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.app_current_role() TO anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.app_has_role(TEXT[]) TO anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.app_is_staff() TO anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.app_my_registration_ids() TO anon, authenticated, service_role;

-- -----------------------------------------------------------------------------
-- 3. Privilege-escalation guard: only IT Support / Super Admin (or the server's
--    service role) may change role, activation, suspension or permission flags.
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.profiles_guard_privileged_columns()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    -- Service role / migrations run without an end-user identity.
    IF auth.uid() IS NULL OR public.app_has_role('IT Support', 'Super Admin') THEN
        RETURN NEW;
    END IF;
    IF NEW.role IS DISTINCT FROM OLD.role
       OR NEW.is_active IS DISTINCT FROM OLD.is_active
       OR NEW.is_suspended IS DISTINCT FROM OLD.is_suspended
       OR NEW.ams_permission IS DISTINCT FROM OLD.ams_permission
       OR NEW.centre_head_permission IS DISTINCT FROM OLD.centre_head_permission
       OR NEW.email IS DISTINCT FROM OLD.email
       OR NEW.username IS DISTINCT FROM OLD.username
       OR NEW.registration_id IS DISTINCT FROM OLD.registration_id
       OR NEW.initial_password IS DISTINCT FROM OLD.initial_password THEN
        RAISE EXCEPTION 'Only IT Support or Super Admin can change account privileges.'
            USING ERRCODE = '42501';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_profiles_guard_privileged_columns ON public.profiles;
CREATE TRIGGER trg_profiles_guard_privileged_columns
    BEFORE UPDATE ON public.profiles
    FOR EACH ROW EXECUTE FUNCTION public.profiles_guard_privileged_columns();

-- New sign-ups can never self-assign a privileged role through user metadata.
CREATE OR REPLACE FUNCTION public.handle_new_user()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    INSERT INTO public.profiles (id, email, full_name, role, username)
    VALUES (
        NEW.id,
        NEW.email,
        COALESCE(NEW.raw_user_meta_data->>'full_name', split_part(NEW.email, '@', 1)),
        -- Accounts are created by the server (service role) which writes the real role
        -- into profiles right after; anything self-registered starts unprivileged.
        CASE
            WHEN NEW.raw_user_meta_data->>'role' IN ('Super Admin', 'IT Support', 'Director') THEN 'Athlete'
            ELSE COALESCE(NEW.raw_user_meta_data->>'role', 'Athlete')
        END,
        COALESCE(NEW.raw_user_meta_data->>'username', split_part(NEW.email, '@', 1))
    )
    ON CONFLICT (id) DO NOTHING;
    RETURN NEW;
END;
$$;

-- -----------------------------------------------------------------------------
-- 4. Row Level Security
-- -----------------------------------------------------------------------------
-- 4a. Drop every existing policy in public and enable RLS everywhere.
DO $$
DECLARE r RECORD;
BEGIN
    FOR r IN SELECT schemaname, tablename, policyname FROM pg_policies WHERE schemaname = 'public' LOOP
        EXECUTE format('DROP POLICY IF EXISTS %I ON %I.%I', r.policyname, r.schemaname, r.tablename);
    END LOOP;
    FOR r IN SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = 'public' AND c.relkind = 'r' LOOP
        EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', r.relname);
    END LOOP;
END $$;

-- Server-only tables: no policies at all (service role bypasses RLS).
REVOKE ALL ON public.login_attempts FROM anon, authenticated;
REVOKE ALL ON public.profile_credentials FROM anon, authenticated;

-- 4b. Default for every other table: active staff only.
DO $$
DECLARE r RECORD;
DECLARE special TEXT[] := ARRAY[
    'login_attempts', 'profile_credentials', 'profiles', 'joining_submissions', 'audit_logs',
    'app_settings', 'departments', 'branches', 'app_roles', 'packages', 'treatment_prices',
    'office_locations', 'staff_holidays', 'registrations', 'staff_attendance', 'leave_requests',
    'messages', 'it_tickets', 'system_notifications'];
BEGIN
    FOR r IN SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = 'public' AND c.relkind = 'r' AND NOT (c.relname = ANY(special)) LOOP
        EXECUTE format('CREATE POLICY staff_all ON public.%I FOR ALL TO authenticated USING (public.app_is_staff()) WITH CHECK (public.app_is_staff())', r.relname);
    END LOOP;
END $$;

-- 4c. Client-portal read access to their own records (athlete / intern / coach).
DO $$
DECLARE t RECORD;
BEGIN
    FOR t IN SELECT * FROM (VALUES
        ('patient_packages', 'registration_id'), ('session_allocations', 'registration_id'),
        ('invoices', 'registration_id'), ('physio_cases', 'athlete_id'),
        ('snc_session_reports', 'athlete_id'), ('biomech_cases', 'athlete_id'),
        ('psychology_session_reports', 'athlete_id'), ('nutrition_session_reports', 'athlete_id'),
        ('nutrition_dietary_recalls', 'registration_id'), ('counselling_notes', 'registration_id'),
        ('appointment_requests', 'registration_id'), ('session_extensions', 'registration_id'),
        ('reschedule_queue', 'registration_id'), ('programmes', 'athlete_id'),
        ('assessment_reports', 'athlete_id'), ('biomech_followup_flags', 'athlete_id')
    ) AS v(tbl, col) LOOP
        IF EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = 'public' AND table_name = t.tbl AND column_name = t.col) THEN
            EXECUTE format('CREATE POLICY client_read_own ON public.%I FOR SELECT TO authenticated USING (%I IN (SELECT public.app_my_registration_ids()))', t.tbl, t.col);
        END IF;
    END LOOP;
END $$;

-- Athletes raise booking requests and answer session-extension prompts (legacy athlete_dashboard.php).
CREATE POLICY client_insert_own ON public.appointment_requests FOR INSERT TO authenticated
    WITH CHECK (registration_id IN (SELECT public.app_my_registration_ids()));
CREATE POLICY client_update_own ON public.session_extensions FOR UPDATE TO authenticated
    USING (registration_id IN (SELECT public.app_my_registration_ids()))
    WITH CHECK (registration_id IN (SELECT public.app_my_registration_ids()));

-- 4d. Public reference data (login page, public registration & joining forms).
DO $$
DECLARE tbl TEXT;
BEGIN
    FOREACH tbl IN ARRAY ARRAY['departments', 'branches', 'app_roles', 'packages', 'treatment_prices', 'office_locations', 'staff_holidays'] LOOP
        EXECUTE format('CREATE POLICY public_read ON public.%I FOR SELECT TO anon, authenticated USING (TRUE)', tbl);
        EXECUTE format($p$CREATE POLICY managers_write ON public.%I FOR ALL TO authenticated
            USING (public.app_has_role('IT Support', 'Super Admin', 'Director', 'Admin', 'Accountant', 'Centre Head', 'Intern Coordinator'))
            WITH CHECK (public.app_has_role('IT Support', 'Super Admin', 'Director', 'Admin', 'Accountant', 'Centre Head', 'Intern Coordinator'))$p$, tbl);
    END LOOP;
END $$;

-- 4e. Registrations: public form inserts; staff manage; clients read their own.
CREATE POLICY public_insert ON public.registrations FOR INSERT TO anon, authenticated WITH CHECK (TRUE);
CREATE POLICY staff_all ON public.registrations FOR ALL TO authenticated
    USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());
CREATE POLICY client_read_own ON public.registrations FOR SELECT TO authenticated
    USING (id IN (SELECT public.app_my_registration_ids()));

-- 4f. Joining form: anyone may submit; bank/PAN data visible to IT console + Director only.
CREATE POLICY public_insert ON public.joining_submissions FOR INSERT TO anon, authenticated WITH CHECK (TRUE);
CREATE POLICY it_manage ON public.joining_submissions FOR ALL TO authenticated
    USING (public.app_has_role('IT Support', 'Super Admin', 'Director'))
    WITH CHECK (public.app_has_role('IT Support', 'Super Admin', 'Director'));

-- 4g. Profiles: staff directory readable when signed in; self-service updates; IT manages.
CREATE POLICY read_signed_in ON public.profiles FOR SELECT TO authenticated USING (public.app_current_role() IS NOT NULL OR id = auth.uid());
CREATE POLICY update_self ON public.profiles FOR UPDATE TO authenticated USING (id = auth.uid()) WITH CHECK (id = auth.uid());
CREATE POLICY it_manage ON public.profiles FOR ALL TO authenticated
    USING (public.app_has_role('IT Support', 'Super Admin'))
    WITH CHECK (public.app_has_role('IT Support', 'Super Admin'));

-- 4h. Audit log: append-only for signed-in users; readable by IT console and Director.
CREATE POLICY insert_signed_in ON public.audit_logs FOR INSERT TO authenticated
    WITH CHECK (public.app_current_role() IS NOT NULL AND (actor_id IS NULL OR actor_id = auth.uid()));
CREATE POLICY it_read ON public.audit_logs FOR SELECT TO authenticated
    USING (public.app_has_role('IT Support', 'Super Admin', 'Director'));

-- 4i. App settings: public form configuration readable anonymously; staff manage.
CREATE POLICY public_form_config ON public.app_settings FOR SELECT TO anon, authenticated
    USING (setting_key IN ('ls:sixs_reg_fields', 'ls:sixs_joining_schema', 'public_registration_fields', 'joining_form_settings'));
CREATE POLICY staff_all ON public.app_settings FOR ALL TO authenticated
    USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());

-- 4j. Own-record tables used by every signed-in role (interns, athletes, staff).
CREATE POLICY staff_all ON public.staff_attendance FOR ALL TO authenticated USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());
CREATE POLICY own_rows ON public.staff_attendance FOR ALL TO authenticated
    USING (user_id = auth.uid()::text) WITH CHECK (user_id = auth.uid()::text);

CREATE POLICY staff_all ON public.leave_requests FOR ALL TO authenticated USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());
CREATE POLICY own_rows ON public.leave_requests FOR ALL TO authenticated
    USING (user_id = auth.uid()::text) WITH CHECK (user_id = auth.uid()::text);

CREATE POLICY staff_all ON public.messages FOR ALL TO authenticated USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());
CREATE POLICY own_rows ON public.messages FOR SELECT TO authenticated
    USING (sender_id = auth.uid()::text OR recipient_id = auth.uid()::text OR recipient_role = public.app_current_role());
CREATE POLICY own_send ON public.messages FOR INSERT TO authenticated
    WITH CHECK (public.app_current_role() IS NOT NULL AND sender_id = auth.uid()::text);
CREATE POLICY own_mark_read ON public.messages FOR UPDATE TO authenticated
    USING (recipient_id = auth.uid()::text) WITH CHECK (recipient_id = auth.uid()::text);

CREATE POLICY staff_all ON public.it_tickets FOR ALL TO authenticated USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());
CREATE POLICY own_rows ON public.it_tickets FOR ALL TO authenticated
    USING (LOWER(COALESCE(requester_email, '')) = LOWER(COALESCE(auth.jwt()->>'email', '')))
    WITH CHECK (LOWER(COALESCE(requester_email, '')) = LOWER(COALESCE(auth.jwt()->>'email', '')));

CREATE POLICY staff_all ON public.system_notifications FOR ALL TO authenticated USING (public.app_is_staff()) WITH CHECK (public.app_is_staff());
CREATE POLICY own_rows ON public.system_notifications FOR SELECT TO authenticated USING (recipient_user_id = auth.uid());
CREATE POLICY own_mark_read ON public.system_notifications FOR UPDATE TO authenticated
    USING (recipient_user_id = auth.uid()) WITH CHECK (recipient_user_id = auth.uid());

COMMIT;

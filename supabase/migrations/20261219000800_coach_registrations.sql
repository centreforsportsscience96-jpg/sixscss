-- Coach & professional registration (legacy coach_registration_form.php + api_submit_coach_registration.php,
-- read by super_admin_coach_colleges.php / director_coach_colleges.php).
-- New table only, plus one nullable column on registrations for the legacy coach_form_data mirror.
-- Writes happen through the server endpoint (/api/coach-registration), which validates the legacy required
-- fields and performs the legacy upsert-by-email; the table is not writable by API clients directly.

BEGIN;

CREATE TABLE IF NOT EXISTS public.coach_registrations (
  id               bigserial PRIMARY KEY,
  first_name       varchar(100) NOT NULL,
  middle_name      varchar(100),
  last_name        varchar(100) NOT NULL,
  date_of_birth    date NOT NULL,
  age              integer,
  gender           varchar(50) NOT NULL,
  nationality      varchar(100) NOT NULL,
  primary_language varchar(100) NOT NULL,
  email            varchar(255) NOT NULL,
  phone_number     varchar(20) NOT NULL,
  address_line1    varchar(255) NOT NULL,
  address_line2    varchar(255),
  pin_code         varchar(10) NOT NULL,
  city             varchar(100) NOT NULL,
  state            varchar(100) NOT NULL,
  primary_sports   varchar(255) NOT NULL,
  years_experience integer NOT NULL CHECK (years_experience >= 0),
  coaching_role    varchar(100) NOT NULL,
  coaching_level   varchar(100) NOT NULL,
  certifications   text,
  institution_name varchar(255) NOT NULL,
  institution_type varchar(100) NOT NULL,
  dyes_location    varchar(100),
  consent_given    boolean NOT NULL DEFAULT false,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX IF NOT EXISTS coach_registrations_email_key ON public.coach_registrations (lower(email));
CREATE INDEX IF NOT EXISTS coach_registrations_institution_idx ON public.coach_registrations (institution_name);

ALTER TABLE public.coach_registrations ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.coach_registrations FROM anon;

DROP POLICY IF EXISTS coach_registrations_directory_read ON public.coach_registrations;
CREATE POLICY coach_registrations_directory_read ON public.coach_registrations
  FOR SELECT TO authenticated
  USING (public.app_has_role('Super Admin', 'Director', 'IT Support'));

DROP POLICY IF EXISTS coach_registrations_it_manage ON public.coach_registrations;
CREATE POLICY coach_registrations_it_manage ON public.coach_registrations
  FOR ALL TO authenticated
  USING (public.app_has_role('Super Admin', 'IT Support'))
  WITH CHECK (public.app_has_role('Super Admin', 'IT Support'));

ALTER TABLE public.registrations ADD COLUMN IF NOT EXISTS coach_form_data jsonb;

COMMIT;

-- Portal onboarding (legacy it_athlete_visitors.php): coach / college access flags on registrations.
-- Additive only: two new boolean columns with defaults; existing rows get false (= not onboarded), which is
-- what legacy's own ALTER TABLE ... DEFAULT 0 produced.

BEGIN;

ALTER TABLE public.registrations
  ADD COLUMN IF NOT EXISTS coach_access_active boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS coach_onboarded boolean NOT NULL DEFAULT false;

CREATE INDEX IF NOT EXISTS registrations_coach_email_lower_idx
  ON public.registrations (lower(trim(coach_email)));

COMMIT;

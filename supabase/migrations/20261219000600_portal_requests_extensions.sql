-- Athlete portal write paths now go through the server (/api/portal/*), which applies the legacy rules from
-- submit_appointment_request.php and respond_session_extension.php. The direct client write policies created
-- in 20261219000100 let a portal user insert arbitrary requests or rewrite any column of their extensions
-- (including the extension times), so they are removed. Read policies are unchanged.

BEGIN;

ALTER TABLE public.session_extensions
  ADD COLUMN IF NOT EXISTS athlete_responded_at timestamptz;

DROP POLICY IF EXISTS client_update_own ON public.session_extensions;
DROP POLICY IF EXISTS athlete_update_own ON public.session_extensions;
DROP POLICY IF EXISTS client_insert_own ON public.appointment_requests;
DROP POLICY IF EXISTS athlete_insert_own ON public.appointment_requests;

COMMIT;

-- Remove AMS from the application (requested 2026-12-21).
-- AMS was only an access flag here (profiles.ams_permission + an 'ams' row in user_permissions); it has no data tables.
-- Safe with older builds still deployed: they may read/write profiles.ams_permission, which this migration keeps.
-- The column itself is dropped by 20261222000200_drop_ams_column.sql once the new app version is deployed.

CREATE OR REPLACE FUNCTION public.profiles_guard_privileged_columns()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path TO 'public' AS $function$
BEGIN
    -- Service role / migrations run without an end-user identity.
    IF auth.uid() IS NULL OR public.app_has_role('IT Support', 'Super Admin') THEN
        RETURN NEW;
    END IF;
    IF NEW.role IS DISTINCT FROM OLD.role
       OR NEW.is_active IS DISTINCT FROM OLD.is_active
       OR NEW.is_suspended IS DISTINCT FROM OLD.is_suspended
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
$function$;

CREATE OR REPLACE FUNCTION public.user_permissions_sync_profile_flags()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path TO 'public' AS $function$
DECLARE
  v_user uuid := COALESCE(NEW.user_id, OLD.user_id);
  v_has  boolean;
BEGIN
  IF COALESCE(NEW.permission, OLD.permission) <> 'centre_head' THEN
    RETURN NULL;
  END IF;
  v_has := EXISTS (SELECT 1 FROM public.user_permissions WHERE user_id = v_user AND permission = 'centre_head');
  UPDATE public.profiles SET centre_head_permission = v_has WHERE id = v_user AND centre_head_permission IS DISTINCT FROM v_has;
  RETURN NULL;
END $function$;

CREATE OR REPLACE FUNCTION public.profiles_sync_permission_rows()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path TO 'public' AS $function$
BEGIN
  IF NEW.centre_head_permission IS DISTINCT FROM OLD.centre_head_permission THEN
    IF COALESCE(NEW.centre_head_permission, FALSE) THEN
      INSERT INTO public.user_permissions (user_id, permission) VALUES (NEW.id, 'centre_head') ON CONFLICT DO NOTHING;
    ELSE
      DELETE FROM public.user_permissions WHERE user_id = NEW.id AND permission = 'centre_head';
    END IF;
  END IF;
  RETURN NULL;
END $function$;

CREATE OR REPLACE FUNCTION public.profiles_seed_permission_rows()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path TO 'public' AS $function$
BEGIN
  IF COALESCE(NEW.centre_head_permission, FALSE) THEN
    INSERT INTO public.user_permissions (user_id, permission) VALUES (NEW.id, 'centre_head') ON CONFLICT DO NOTHING;
  END IF;
  RETURN NULL;
END $function$;

DROP TRIGGER IF EXISTS trg_profiles_sync_permission_rows ON public.profiles;
CREATE TRIGGER trg_profiles_sync_permission_rows
  AFTER UPDATE OF centre_head_permission ON public.profiles
  FOR EACH ROW EXECUTE FUNCTION public.profiles_sync_permission_rows();

DELETE FROM public.user_permissions WHERE permission = 'ams';

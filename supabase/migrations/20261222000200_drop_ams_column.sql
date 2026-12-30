-- Final AMS removal step: drop the unused access flag.
-- APPLY ONLY AFTER the app version without AMS is deployed: older builds (origin/main before this change) still
-- send profiles.ams_permission when creating or updating users, and those requests would fail once it is gone.
-- Nothing reads it any more: AuthContext, server/userApi.js and the permission triggers were updated in
-- 20261221000100_remove_ams.sql. The column only ever held a true/false flag.

ALTER TABLE public.profiles DROP COLUMN IF EXISTS ams_permission;

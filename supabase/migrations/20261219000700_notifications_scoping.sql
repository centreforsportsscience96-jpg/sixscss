-- In-app notifications (legacy workspace_notifications + api_get_notifications.php / mark-read endpoints).
-- Legacy showed each user only the notifications addressed to them. The generic staff_all policy let every
-- staff member read and edit everyone's notifications, so access is narrowed to:
--   insert  any staff member (notifications are created for colleagues, e.g. appointment reassignment)
--   read / mark read / delete   the recipient (by login id, or by their staff record) and IT Support / Super Admin
-- No rows are changed.

BEGIN;

CREATE OR REPLACE FUNCTION public.app_my_staff_ids()
RETURNS SETOF integer
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = public
AS $$
  SELECT s.id FROM public.staff s WHERE s.user_id = auth.uid();
$$;
REVOKE ALL ON FUNCTION public.app_my_staff_ids() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.app_my_staff_ids() TO authenticated;

DROP POLICY IF EXISTS staff_all ON public.system_notifications;
DROP POLICY IF EXISTS own_rows ON public.system_notifications;
DROP POLICY IF EXISTS own_mark_read ON public.system_notifications;
DROP POLICY IF EXISTS notif_insert_staff ON public.system_notifications;
DROP POLICY IF EXISTS notif_read_own ON public.system_notifications;
DROP POLICY IF EXISTS notif_update_own ON public.system_notifications;
DROP POLICY IF EXISTS notif_delete_own ON public.system_notifications;

CREATE POLICY notif_insert_staff ON public.system_notifications
  FOR INSERT TO authenticated
  WITH CHECK (public.app_is_staff());

CREATE POLICY notif_read_own ON public.system_notifications
  FOR SELECT TO authenticated
  USING (
    recipient_user_id = auth.uid()
    OR recipient_staff_id IN (SELECT public.app_my_staff_ids())
    OR public.app_has_role('IT Support', 'Super Admin')
  );

CREATE POLICY notif_update_own ON public.system_notifications
  FOR UPDATE TO authenticated
  USING (
    recipient_user_id = auth.uid()
    OR recipient_staff_id IN (SELECT public.app_my_staff_ids())
    OR public.app_has_role('IT Support', 'Super Admin')
  )
  WITH CHECK (
    recipient_user_id = auth.uid()
    OR recipient_staff_id IN (SELECT public.app_my_staff_ids())
    OR public.app_has_role('IT Support', 'Super Admin')
  );

CREATE POLICY notif_delete_own ON public.system_notifications
  FOR DELETE TO authenticated
  USING (
    recipient_user_id = auth.uid()
    OR recipient_staff_id IN (SELECT public.app_my_staff_ids())
    OR public.app_has_role('IT Support', 'Super Admin')
  );

CREATE INDEX IF NOT EXISTS system_notifications_recipient_user_idx ON public.system_notifications (recipient_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS system_notifications_recipient_staff_idx ON public.system_notifications (recipient_staff_id, created_at DESC);

COMMIT;

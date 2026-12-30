-- Restore staff records and login usernames for staff onboarded through the joining form.
-- Additive only: fills NULL usernames and inserts missing staff rows. Nothing is deleted or overwritten.

-- 1. Usernames issued at onboarding that never reached profiles.username (login looks up profiles.username).
UPDATE public.profiles p
SET username = lower(trim(js.onboarded_username)), updated_at = now()
FROM public.joining_submissions js
WHERE p.username IS NULL
  AND js.onboarded_username IS NOT NULL AND trim(js.onboarded_username) <> ''
  AND (js.user_id = p.id OR lower(js.email) = lower(p.email))
  AND NOT EXISTS (
    SELECT 1 FROM public.profiles o
    WHERE o.id <> p.id AND lower(o.username) = lower(trim(js.onboarded_username))
  );

-- 2. Every internal staff member has a staff row (attendance, leave and payroll link to it).
--    Rows 3 and 7 were deleted outside the app; their original ids are restored so that
--    staff_attendance.staff_id = 3 links again. Booking lists still show clinical roles only.
WITH wanted AS (
  SELECT p.id AS uid,
         CASE p.id WHEN '318f233f-1531-44d7-8260-3bb4700b3e99'::uuid THEN 3
                   WHEN '3d88a00e-90c8-47fb-9c51-7e7e8cdf9a35'::uuid THEN 7 END AS keep_id,
         p.full_name, p.email, p.role, COALESCE(p.is_active, true) AS is_active,
         (SELECT js.contact_number FROM public.joining_submissions js
           WHERE js.user_id = p.id OR lower(js.email) = lower(p.email)
           ORDER BY js.onboarded_at DESC NULLS LAST LIMIT 1) AS phone
  FROM public.profiles p
  WHERE p.full_name IS NOT NULL
    AND lower(coalesce(p.role, '')) NOT IN ('', 'athlete', 'athletes', 'visitor', 'visitors', 'intern', 'interns',
                                          'college coordinator', 'college coordinators', 'college/company')
    AND NOT EXISTS (SELECT 1 FROM public.staff s WHERE s.user_id = p.id)
),
ids AS (
  SELECT w.*, CASE WHEN w.keep_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM public.staff s WHERE s.id = w.keep_id)
                   THEN w.keep_id ELSE nextval('public.staff_id_seq')::int END AS new_id
  FROM wanted w
)
INSERT INTO public.staff (id, user_id, staff_id, full_name, email, phone, designation, is_active)
SELECT new_id, uid, 'CSS-STF-' || lpad(new_id::text, 4, '0'), full_name, email, phone, role, is_active
FROM ids
WHERE NOT EXISTS (SELECT 1 FROM public.staff s WHERE s.staff_id = 'CSS-STF-' || lpad(ids.new_id::text, 4, '0'));

-- Keep the sequence ahead of the restored ids.
SELECT setval('public.staff_id_seq', GREATEST((SELECT max(id) FROM public.staff), (SELECT last_value FROM public.staff_id_seq)));

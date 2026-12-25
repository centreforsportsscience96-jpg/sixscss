-- =============================================================================
-- Phase 0 check: is the data ready for appointment-based specialist access?
--
-- READ-ONLY. One SELECT: it changes nothing. It returns counts and record ids only,
-- no patient names or clinical text.
-- Run it in Supabase: SQL Editor -> New query -> paste -> Run, then share the result table.
--
-- Columns are read through to_jsonb(), so a column that has not been added yet shows
-- as "missing" data instead of stopping the check.
-- =============================================================================
WITH
sess AS (
  SELECT s.id, s.registration_id, s.staff_id, s.department_id, s.scheduled_date,
         s.scheduled_time AS starts,
         COALESCE((to_jsonb(s) ->> 'end_time')::time - s.scheduled_time,
                  make_interval(mins => COALESCE((to_jsonb(d) ->> 'session_duration')::int, 30))) AS length,
         lower(COALESCE(s.status, '')) AS status
  FROM public.session_allocations s
  LEFT JOIN public.departments d ON d.id = s.department_id
),
membership AS (
  SELECT staff_id, department_id FROM public.specialist_departments WHERE COALESCE(is_active, TRUE)
  UNION
  SELECT id, primary_department_id FROM public.staff WHERE primary_department_id IS NOT NULL
),
reports AS (
  SELECT 'physio' AS kind, r.id, c.athlete_id AS patient_id,
         COALESCE((to_jsonb(r) ->> 'specialist_id')::int, c.specialist_id) AS specialist_id,
         r.session_allocation_id AS appointment_id, (to_jsonb(r) ->> 'department_id')::int AS department_id
  FROM public.physio_session_reports r LEFT JOIN public.physio_cases c ON c.id = r.case_id
  UNION ALL
  SELECT 'snc', r.id, r.athlete_id, r.specialist_id,
         (to_jsonb(r) ->> 'appointment_id')::int, (to_jsonb(r) ->> 'department_id')::int
  FROM public.snc_session_reports r
  UNION ALL
  SELECT 'biomech', r.id, r.athlete_id, r.specialist_id,
         (to_jsonb(r) ->> 'appointment_id')::int, (to_jsonb(r) ->> 'department_id')::int
  FROM public.biomech_cases r
  UNION ALL
  SELECT 'psychology', r.id, r.athlete_id, r.specialist_id, r.appointment_id, r.department_id
  FROM public.psychology_session_reports r
  UNION ALL
  SELECT 'nutrition', r.id, r.athlete_id, r.specialist_id, r.appointment_id, r.department_id
  FROM public.nutrition_session_reports r
),
findings (sort, check_name, found, ids) AS (
  SELECT 1, 'INFO: appointments in total', count(*), NULL::text FROM sess
  UNION ALL
  SELECT 2, 'Appointments without a patient', count(*), string_agg(id::text, ', ' ORDER BY id)
  FROM sess WHERE registration_id IS NULL
  UNION ALL
  SELECT 3, 'Appointments without a specialist', count(*), string_agg(id::text, ', ' ORDER BY id)
  FROM sess WHERE staff_id IS NULL
  UNION ALL
  SELECT 4, 'Appointments without a department', count(*), string_agg(id::text, ', ' ORDER BY id)
  FROM sess WHERE department_id IS NULL
  UNION ALL
  SELECT 5, 'Appointments whose specialist does not exist in staff', count(*), string_agg(s.id::text, ', ' ORDER BY s.id)
  FROM sess s WHERE s.staff_id IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM public.staff st WHERE st.id = s.staff_id)
  UNION ALL
  SELECT 6, 'Appointments in a department the specialist is not in now', count(*), string_agg(s.id::text, ', ' ORDER BY s.id)
  FROM sess s WHERE s.staff_id IS NOT NULL AND s.department_id IS NOT NULL
    AND EXISTS (SELECT 1 FROM public.staff st WHERE st.id = s.staff_id)
    AND NOT EXISTS (SELECT 1 FROM membership m WHERE m.staff_id = s.staff_id AND m.department_id = s.department_id)
  UNION ALL
  SELECT 7, 'Overlapping appointments for one specialist (pairs)', count(*),
         string_agg(a.id || '+' || b.id, ', ' ORDER BY a.id, b.id)
  FROM sess a JOIN sess b
    ON b.staff_id = a.staff_id AND b.scheduled_date = a.scheduled_date AND b.id > a.id
   AND (a.scheduled_date + a.starts) < (b.scheduled_date + b.starts + b.length)
   AND (b.scheduled_date + b.starts) < (a.scheduled_date + a.starts + a.length)
  WHERE a.status NOT IN ('cancelled', 'canceled') AND b.status NOT IN ('cancelled', 'canceled')
  UNION ALL
  SELECT 8, 'Patients allotted to a specialist without a saved appointment (hidden from them after the lock)', count(*),
         string_agg(r.id::text, ', ' ORDER BY r.id)
  FROM public.registrations r
  WHERE (to_jsonb(r) ->> 'allotted_staff_id') IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM sess s WHERE s.registration_id = r.id
                    AND s.staff_id = (to_jsonb(r) ->> 'allotted_staff_id')::int
                    AND s.status NOT IN ('cancelled', 'canceled'))
  UNION ALL
  SELECT 10, 'Specialist logins without a staff record', count(*), string_agg(p.id::text, ', ')
  FROM public.profiles p WHERE p.role::text = 'Specialist'
    AND NOT EXISTS (SELECT 1 FROM public.staff st WHERE st.user_id = p.id)
  UNION ALL
  SELECT 11, 'Specialist logins linked to more than one staff record', count(*), string_agg(user_id::text, ', ')
  FROM (SELECT st.user_id FROM public.staff st JOIN public.profiles p ON p.id = st.user_id AND p.role::text = 'Specialist'
        GROUP BY st.user_id HAVING count(*) > 1) x
  UNION ALL
  SELECT 12, 'Active staff records without a linked login', count(*), string_agg(id::text, ', ' ORDER BY id)
  FROM public.staff WHERE user_id IS NULL AND COALESCE(is_active, TRUE)
  UNION ALL
  SELECT 13, 'Specialists without any department', count(*), string_agg(st.id::text, ', ' ORDER BY st.id)
  FROM public.staff st JOIN public.profiles p ON p.id = st.user_id AND p.role::text = 'Specialist'
  WHERE NOT EXISTS (SELECT 1 FROM membership m WHERE m.staff_id = st.id)
  UNION ALL
  SELECT 14, 'INFO: department HODs marked (staff:department)', count(*), string_agg(staff_id || ':' || department_id, ', ')
  FROM public.specialist_departments WHERE is_department_hod AND COALESCE(is_active, TRUE)
  UNION ALL
  SELECT 20, 'INFO: ' || k.kind || ' reports in total', count(r.id), NULL
  FROM (VALUES ('physio'), ('snc'), ('biomech'), ('psychology'), ('nutrition')) k(kind)
  LEFT JOIN reports r ON r.kind = k.kind GROUP BY k.kind
  UNION ALL
  SELECT 21, 'Reports without a patient', count(*), string_agg(kind || ' ' || id, ', ') FROM reports WHERE patient_id IS NULL
  UNION ALL
  SELECT 22, 'Reports without an author', count(*), string_agg(kind || ' ' || id, ', ') FROM reports WHERE specialist_id IS NULL
  UNION ALL
  SELECT 23, 'Reports not linked to an appointment', count(*), string_agg(kind || ' ' || id, ', ') FROM reports WHERE appointment_id IS NULL
  UNION ALL
  SELECT 24, 'Reports linked to another patient''s appointment', count(*), string_agg(r.kind || ' ' || r.id, ', ')
  FROM reports r JOIN sess s ON s.id = r.appointment_id WHERE r.patient_id IS DISTINCT FROM s.registration_id
  UNION ALL
  SELECT 30, 'Reassignments where the appointment still has another specialist', count(*), string_agg(x.appointment_id::text, ', ')
  FROM (SELECT DISTINCT ON (appointment_id) appointment_id, replacement_specialist_id
        FROM public.appointment_reassignments WHERE appointment_id IS NOT NULL
        ORDER BY appointment_id, created_at DESC, id DESC) x
  JOIN sess s ON s.id = x.appointment_id AND s.staff_id IS DISTINCT FROM x.replacement_specialist_id
  UNION ALL
  SELECT 40, 'Attendance rows (last 30 days) not matched to a staff record', count(*), string_agg(a.id::text, ', ' ORDER BY a.id)
  FROM public.staff_attendance a WHERE a.date >= CURRENT_DATE - 30
    AND NOT EXISTS (SELECT 1 FROM public.staff st
                    WHERE st.id = a.staff_id OR st.user_id::text = to_jsonb(a) ->> 'user_id')
  UNION ALL
  SELECT 50, 'Tables with row security switched off', count(*), string_agg(c.relname::text, ', ' ORDER BY c.relname)
  FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
  WHERE n.nspname = 'public' AND c.relkind = 'r' AND NOT c.relrowsecurity
  UNION ALL
  SELECT 51, 'Rules open to people who are not signed in', count(*), string_agg(tablename || '.' || policyname, ', ' ORDER BY tablename)
  FROM pg_policies WHERE schemaname = 'public' AND roles && ARRAY['public', 'anon']::name[]
  UNION ALL
  SELECT 52, 'INFO: tables with the "any staff can do everything" rule', count(*), string_agg(tablename::text, ', ' ORDER BY tablename)
  FROM pg_policies WHERE schemaname = 'public' AND policyname = 'staff_all'
  UNION ALL
  SELECT 60, 'INFO: scheduled jobs (pg_cron) available for the 9:15 reminder: 1 = yes', count(*), NULL
  FROM pg_available_extensions WHERE name = 'pg_cron'
  UNION ALL
  SELECT 61, 'INFO: scheduled jobs (pg_cron) already switched on: 1 = yes', count(*), NULL
  FROM pg_extension WHERE extname = 'pg_cron'
)
SELECT check_name,
       found,
       CASE WHEN check_name LIKE 'INFO:%' THEN 'info' WHEN found = 0 THEN 'ok' ELSE 'needs review' END AS result,
       left(ids, 1000) AS record_ids
FROM findings
ORDER BY sort, check_name;

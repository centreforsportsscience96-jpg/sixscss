-- Older bookings exist only on the patient's record. Cancelling one emptied that slot, so it vanished from
-- Booked Appointments. Now it is kept there as a Cancelled appointment with its reason, and those already
-- cancelled are brought back from the change history. Safe to run more than once. Needs 20261226000200.
BEGIN;

CREATE OR REPLACE FUNCTION public.app_clear_patient_booking(p_registration_id INT, p_date DATE, p_reason TEXT)
RETURNS VOID LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    r RECORD;
    why TEXT := TRIM(COALESCE(p_reason, ''));
BEGIN
    IF NOT public.app_can_change_appointments() THEN
        RAISE EXCEPTION 'Only IT Support can cancel an appointment.' USING ERRCODE = '42501';
    END IF;
    IF LENGTH(why) < 3 THEN RAISE EXCEPTION 'Write a reason for the cancellation.'; END IF;
    SELECT id, appointment_date, appointment_time, allotted_staff_id, allotted_department_id INTO r FROM public.registrations
     WHERE id = p_registration_id AND appointment_date = p_date FOR UPDATE;
    IF NOT FOUND THEN RETURN; END IF; -- already empty in the database
    IF EXISTS (SELECT 1 FROM public.session_allocations sa WHERE sa.registration_id = r.id AND sa.scheduled_date = p_date
                 AND LOWER(COALESCE(sa.status, '')) NOT IN ('cancelled', 'canceled')) THEN
        RAISE EXCEPTION 'This patient has an appointment on that day. Refresh and cancel the appointment itself.';
    END IF;
    INSERT INTO public.session_allocations (registration_id, staff_id, department_id, scheduled_date, scheduled_time, status, cancellation_reason)
    VALUES (r.id, r.allotted_staff_id, r.allotted_department_id, r.appointment_date, COALESCE(r.appointment_time, '00:00'), 'cancelled', why);
    PERFORM public.app_free_patient_slot(r.id, r.appointment_date, r.appointment_time);
    PERFORM public.app_note_appointment_change('appointment_cancelled', 'registrations', r.id,
        jsonb_build_object('specialist_id', r.allotted_staff_id, 'department_id', r.allotted_department_id,
                           'date', r.appointment_date, 'time', r.appointment_time),
        jsonb_build_object('status', 'cancelled'), why);
END $$;

INSERT INTO public.session_allocations (registration_id, staff_id, department_id, scheduled_date, scheduled_time, status, cancellation_reason, created_at)
SELECT DISTINCT ON (r.id, x.d) r.id, s.id, r.allotted_department_id, x.d, x.t, 'cancelled', l.reason, l.created_at
  FROM public.audit_logs l
  CROSS JOIN LATERAL (SELECT (l.previous_value ->> 'date')::DATE AS d,
                             COALESCE((l.previous_value ->> 'time')::TIME, '00:00') AS t) x
  JOIN public.registrations r ON r.id::TEXT = l.affected_record_id
  LEFT JOIN public.staff s ON s.id = (l.previous_value ->> 'specialist_id')::INT
 WHERE l.action_type = 'appointment_cancelled' AND l.affected_record_type = 'registrations' AND x.d IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM public.session_allocations o
                   WHERE o.registration_id = r.id AND o.scheduled_date = x.d AND o.scheduled_time = x.t)
 ORDER BY r.id, x.d, l.created_at DESC;

COMMIT;

-- Shows every cancelled appointment, so you can check the result
SELECT sa.id, r.full_name AS patient, sa.scheduled_date, sa.scheduled_time, sa.cancellation_reason
  FROM public.session_allocations sa JOIN public.registrations r ON r.id = sa.registration_id
 WHERE LOWER(sa.status) IN ('cancelled', 'canceled') ORDER BY sa.scheduled_date DESC;

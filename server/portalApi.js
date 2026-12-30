/**
 * Athlete / Visitor portal (legacy athlete_dashboard.php, submit_appointment_request.php,
 * respond_session_extension.php).
 *
 * Everything is scoped server-side to the caller's own registration, resolved from their login
 * (profiles.registration_id, else the newest athlete / visitor registration with the login email, which is
 * how legacy linked users.username to registrations.email). The service role is used so specialist and
 * department names can be joined without giving portal users read access to the staff directory.
 */
import { supabaseAdmin } from './supabase.js';

export const PORTAL_ROLES = ['Athlete', 'Visitor'];
const PORTAL_CATEGORIES = ['athlete', 'special_athlete', 'visitor'];
const FRONTDESK_NOTIFY_ROLES = ['Frontdesk', 'Admin', 'Admin/Frontdesk', 'Super Admin'];

const ok = (body, status = 200) => ({ status, json: { success: true, ...body } });
const fail = (status, message) => ({ status, json: { success: false, message } });
const norm = (v) => String(v ?? '').trim().toLowerCase();
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

function must(res) {
  if (res.error) throw new Error(res.error.message);
  return res.data;
}

/** Message when the centre is closed that day (Sunday or holiday, not opened by IT Support), else null. */
async function closedDayMessage(date) {
  const { data, error } = await supabaseAdmin.rpc('app_closed_day_reason', { p_date: date });
  // PGRST202: supabase/migrations/20261225000100_closed_days.sql has not been run yet
  if (error?.code === 'PGRST202') return null;
  if (error) throw new Error(error.message);
  return data ? `The centre is closed on this day (${data}). Please choose another day.` : null;
}

/** Client-style numeric id for rows that are mirrored into browser caches (record sync). */
function newClientId() {
  return Date.now() * 1000 + Math.floor(Math.random() * 1000);
}

export async function resolvePortalRegistration(caller) {
  const profile = caller?.profile || {};
  const select =
    'id, athlete_uid, full_name, email, phone, category, sport_type, dob, gender, blood_group, city, state, visit_purpose, ' +
    'reg_date, created_at, referred_to_department_id, referred_to_department, allotted_department_id, allotted_staff_id, ' +
    'appointment_date, appointment_time, appointment_status, specialist_name';
  if (profile.registration_id) {
    const row = must(await supabaseAdmin.from('registrations').select(select).eq('id', profile.registration_id).maybeSingle());
    if (row) return row;
  }
  const email = norm(profile.email || caller?.user?.email);
  if (!email) return null;
  const rows = must(
    await supabaseAdmin
      .from('registrations')
      .select(select)
      .ilike('email', email.replace(/[\\%_]/g, (c) => `\\${c}`))
      .order('id', { ascending: false })
      .limit(20)
  );
  return (rows || []).find((r) => PORTAL_CATEGORIES.includes(norm(r.category).replace(/\s+/g, '_'))) || null;
}

async function nameMaps() {
  const [depts, staff] = await Promise.all([
    supabaseAdmin.from('departments').select('id, name'),
    supabaseAdmin.from('staff').select('id, full_name, primary_department_id'),
  ]);
  const deptName = new Map((must(depts) || []).map((d) => [Number(d.id), d.name]));
  const staffRows = must(staff) || [];
  const staffName = new Map(staffRows.map((s) => [Number(s.id), s.full_name]));
  return { deptName, staffName, staffRows };
}

/** Legacy program type of a department name (submit_appointment_request.php). */
export function departmentProgramType(name) {
  const n = norm(name);
  if (n.includes('physio')) return 'physio';
  if (n.includes('strength') || n.includes('conditioning') || n.includes('s and c') || n.includes('s&c')) return 'snc';
  if (n.includes('psych')) return 'psych';
  return '';
}

/**
 * Global package credits (legacy patient_package_get_global_credits): total sessions over active packages;
 * used = max(recorded completed sessions, active allocations booked since the first package was created).
 */
export function computeGlobalCredits(packages, allocations) {
  const active = (packages || []).filter((p) => !p.status || norm(p.status) === 'active');
  if (active.length === 0) return { total: 0, used: 0, remaining: 0 };
  const total = active.reduce((sum, p) => sum + (Number(p.total_sessions) || 0), 0);
  const recorded = active.reduce((sum, p) => sum + (Number(p.sessions_completed) || 0), 0);
  const startedAt = active
    .map((p) => String(p.created_at || ''))
    .filter(Boolean)
    .sort()[0];
  const dynamic = (allocations || []).filter(
    (a) => norm(a.status) !== 'cancelled' && (!startedAt || String(a.created_at || '') >= startedAt)
  ).length;
  const used = Math.min(Math.max(recorded, dynamic), total);
  return { total, used, remaining: Math.max(0, total - used) };
}

/** Departments a portal user may request (legacy submit_appointment_request.php $dept_allowed). */
export function allowedDepartmentIds({ registration, staffRows, mappings, requests, allocations, departments, credits, role }) {
  const allowed = new Set();
  const add = (v) => {
    const n = Number(v);
    if (n > 0) allowed.add(n);
  };
  add(registration.referred_to_department_id);
  add(registration.allotted_department_id);
  const sid = Number(registration.allotted_staff_id) || 0;
  if (sid > 0) {
    add((staffRows || []).find((s) => Number(s.id) === sid)?.primary_department_id);
    for (const m of mappings || []) if (Number(m.staff_id) === sid) add(m.department_id);
  }
  const refText = norm(registration.referred_to_department);
  if (refText) {
    const match = (departments || []).find((d) => norm(d.name) === refText) ||
      (departments || []).find((d) => norm(d.name).includes(refText) || refText.includes(norm(d.name)));
    if (match) add(match.id);
  }
  for (const r of requests || []) add(r.department_id);
  for (const a of allocations || []) if (norm(a.status) !== 'cancelled') add(a.department_id);
  if (role === 'Athlete' && credits && credits.remaining > 0) {
    for (const d of departments || []) if (departmentProgramType(d.name)) add(d.id);
  }
  return [...allowed];
}

async function loadPortalContext(caller) {
  const registration = await resolvePortalRegistration(caller);
  if (!registration) return { registration: null };
  const rid = registration.id;
  const [maps, allocations, requests, packages, mappings] = await Promise.all([
    nameMaps(),
    supabaseAdmin.from('session_allocations').select('*').eq('registration_id', rid).order('scheduled_date', { ascending: false }).limit(200),
    supabaseAdmin.from('appointment_requests').select('id, department_id, assigned_staff_id, requested_date, slot_start_time, slot_end_time, status, created_at').eq('registration_id', rid).order('created_at', { ascending: false }).limit(50),
    supabaseAdmin.from('patient_packages').select('*').eq('registration_id', rid).order('id', { ascending: false }),
    supabaseAdmin.from('specialist_departments').select('staff_id, department_id, is_active'),
  ]);
  return {
    registration,
    ...maps,
    departments: [...maps.deptName.entries()].map(([id, name]) => ({ id, name })),
    allocations: must(allocations) || [],
    requests: must(requests) || [],
    packages: must(packages) || [],
    mappings: (must(mappings) || []).filter((m) => m.is_active !== false),
  };
}

export async function portalSummaryHandler(caller) {
  const ctx = await loadPortalContext(caller);
  if (!ctx.registration) return fail(404, 'No registration is linked to this login yet. Please contact the front desk.');
  const { registration: reg, deptName, staffName } = ctx;
  const rid = reg.id;

  const [extensions, counselling, snc, physioCases, psych, nutrition] = await Promise.all([
    supabaseAdmin.from('session_extensions').select('*').eq('registration_id', rid).order('created_at', { ascending: true }),
    supabaseAdmin.from('counselling_notes').select('id, note_date, note_text, refer_to_department_id, counsellor_staff_id, created_at').eq('registration_id', rid).order('created_at', { ascending: false }).limit(100),
    supabaseAdmin.from('snc_session_reports').select('id, created_at, session_date, department_id, specialist_id, session_focus, exercises, next_session_goals').eq('athlete_id', rid).not('is_completed', 'is', false).not('specialist_id', 'is', null).order('created_at', { ascending: false }).limit(100),
    supabaseAdmin.from('physio_cases').select('id, specialist_id').eq('athlete_id', rid),
    supabaseAdmin.from('psychology_session_reports').select('*').eq('athlete_id', rid).not('specialist_id', 'is', null).order('created_at', { ascending: false }).limit(100),
    supabaseAdmin.from('nutrition_session_reports').select('*').eq('athlete_id', rid).not('specialist_id', 'is', null).order('created_at', { ascending: false }).limit(100),
  ]);

  const cases = (must(physioCases) || []).filter((c) => c.specialist_id);
  let physioReports = [];
  if (cases.length) {
    const caseSpecialist = new Map(cases.map((c) => [Number(c.id), Number(c.specialist_id)]));
    physioReports = (
      must(
        await supabaseAdmin
          .from('physio_session_reports')
          .select('id, case_id, created_at, report_date, department_id, provisional_diagnosis, treatment_plan, exercise_plan, workflow_status:record_payload->>workflow_status')
          .in('case_id', [...caseSpecialist.keys()])
          .order('created_at', { ascending: false })
          .limit(100)
      ) || []
    )
      .filter((r) => r.workflow_status !== 'Draft')
      .map((r) => ({ ...r, specialist_id: caseSpecialist.get(Number(r.case_id)) }));
  }

  const credits = computeGlobalCredits(ctx.packages, ctx.allocations);
  const role = caller.role;
  const nowMs = Date.now();
  const queueStale = (() => {
    if (!reg.appointment_date || !reg.appointment_time) return true;
    const ts = Date.parse(`${String(reg.appointment_date).slice(0, 10)}T${String(reg.appointment_time).slice(0, 8)}`);
    return !Number.isFinite(ts) || ts < nowMs - 86400000;
  })();

  // Drafts are not shown to the patient
  const isFinished = (r) => r.is_final !== false;
  const report = (type, r, summary) => ({
    id: r.id,
    type,
    created_at: r.created_at || r.report_date || r.session_date,
    department: deptName.get(Number(r.department_id)) || type,
    specialist_name: staffName.get(Number(r.specialist_id)) || '',
    summary,
  });

  return ok({
    role,
    registration: reg,
    queue_slot:
      !queueStale && ['Allotted', 'Extended', 'Pending', 'Allocated to Dept'].includes(String(reg.appointment_status || ''))
        ? {
            appointment_date: reg.appointment_date,
            appointment_time: reg.appointment_time,
            appointment_status: reg.appointment_status,
            specialist_name: staffName.get(Number(reg.allotted_staff_id)) || reg.specialist_name || '',
            department_name: deptName.get(Number(reg.allotted_department_id)) || '',
          }
        : null,
    appointments: ctx.allocations
      .filter((a) => norm(a.status) !== 'cancelled')
      .map((a) => ({
        id: a.id,
        scheduled_date: a.scheduled_date,
        scheduled_time: a.scheduled_time,
        end_time: a.end_time,
        status: a.status,
        session_type: a.session_type,
        appointment_type: a.appointment_type,
        meeting_link: a.meeting_link,
        department_name: deptName.get(Number(a.department_id)) || '',
        specialist_name: staffName.get(Number(a.staff_id)) || '',
      })),
    requests: ctx.requests.map((r) => ({
      ...r,
      department_name: deptName.get(Number(r.department_id)) || '',
      specialist_name: staffName.get(Number(r.assigned_staff_id)) || '',
    })),
    pending_extensions: (must(extensions) || [])
      .filter((e) => norm(e.extension_status || 'pending') === 'pending' && !e.athlete_responded_at)
      .map((e) => ({
        id: e.id,
        original_start: e.original_start,
        original_end: e.original_end,
        extended_start: e.extended_start,
        extended_end: e.extended_end,
        department_name: e.department_name,
        specialist_name: staffName.get(Number(e.staff_id)) || '',
      })),
    packages: ctx.packages.map((p) => ({
      id: p.id,
      package_name: p.package_name,
      total_sessions: p.total_sessions,
      sessions_completed: p.sessions_completed,
      status: p.status,
      start_date: p.start_date,
      expiry_date: p.expiry_date,
    })),
    credits,
    booking: {
      limit_reached: role === 'Athlete' && credits.total > 0 && credits.used >= credits.total,
      allowed_department_ids: allowedDepartmentIds({ ...ctx, credits, role, registration: reg }),
      departments: ctx.departments,
    },
    reports: [
      ...physioReports.map((r) => report('Physiotherapy', r, [r.provisional_diagnosis, r.treatment_plan, r.exercise_plan].filter(Boolean).join(' · '))),
      ...(must(snc) || []).map((r) => report('Strength & Conditioning', r, [r.session_focus, r.next_session_goals].filter(Boolean).join(' · '))),
      ...(must(psych) || []).filter(isFinished).map((r) => report('Psychology', r, '')),
      ...(must(nutrition) || []).filter(isFinished).map((r) => report('Nutrition', r, '')),
    ].sort((a, b) => String(b.created_at || '').localeCompare(String(a.created_at || ''))),
    counselling_notes: (must(counselling) || []).map((n) => ({
      id: n.id,
      note_date: n.note_date || n.created_at,
      note_text: n.note_text,
      referred_department: deptName.get(Number(n.refer_to_department_id)) || '',
      counsellor_name: staffName.get(Number(n.counsellor_staff_id)) || '',
    })),
  });
}

function normalizeSlot(raw) {
  const m = /^(\d{1,2}):(\d{2})/.exec(String(raw || '').trim());
  if (!m) return null;
  const h = Number(m[1]);
  const mi = Number(m[2]);
  if (h > 23 || mi > 59) return null;
  return `${String(h).padStart(2, '0')}:${String(mi).padStart(2, '0')}:00`;
}

function addMinutes(time, minutes) {
  const [h, m] = time.split(':').map(Number);
  const total = Math.min(h * 60 + m + minutes, 23 * 60 + 59);
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}:00`;
}

async function notifyUsers(roles, title, message, metadata) {
  const recipients = must(await supabaseAdmin.from('profiles').select('id').in('role', roles).eq('is_active', true)) || [];
  if (!recipients.length) return;
  const createdAt = new Date().toISOString();
  const rows = recipients.map((u) => {
    const id = newClientId();
    const record = {
      id,
      recipient_user_id: u.id,
      title,
      message,
      notification_type: 'appointment_request',
      metadata,
      is_read: false,
      created_at: createdAt,
    };
    return { client_key: String(id), record_payload: record };
  });
  const { error } = await supabaseAdmin.from('system_notifications').upsert(rows, { onConflict: 'client_key' });
  if (error) console.warn('appointment request notification notice:', error.message);
}

export async function submitAppointmentRequestHandler(caller, body = {}) {
  const departmentId = Number.parseInt(String(body.department_id ?? ''), 10);
  const requestedDate = String(body.requested_date || '').trim();
  const slotStart = normalizeSlot(body.slot_start);
  if (!(departmentId > 0) || !requestedDate || !body.slot_start) return fail(400, 'Missing required fields');
  if (!DATE_RE.test(requestedDate) || Number.isNaN(Date.parse(`${requestedDate}T00:00:00Z`))) return fail(400, 'Invalid date');
  if (!slotStart) return fail(400, 'Invalid slot time');
  const todayIso = new Date().toISOString().slice(0, 10);
  if (requestedDate < todayIso) return fail(400, 'Please choose today or a future date.');
  const closed = await closedDayMessage(requestedDate);
  if (closed) return fail(409, closed);

  const ctx = await loadPortalContext(caller);
  const reg = ctx.registration;
  if (!reg) return fail(404, 'Registration not found or not linked to your account');
  const deptName = ctx.deptName.get(departmentId);
  if (!deptName) return fail(400, 'Unknown department');

  const credits = computeGlobalCredits(ctx.packages, ctx.allocations);
  if (caller.role === 'Athlete' && credits.total > 0 && credits.used >= credits.total) {
    return fail(409, `All sessions in your package are completed (${credits.used}/${credits.total}). New appointment booking is disabled.`);
  }
  const allowed = allowedDepartmentIds({ ...ctx, credits, role: caller.role, registration: reg });
  if (!allowed.includes(departmentId)) {
    return fail(403, "You can only book for your referred department, allocated department, your assigned specialist's department, or a department you already have requests or appointments with.");
  }

  const dept = must(await supabaseAdmin.from('departments').select('session_duration').eq('id', departmentId).maybeSingle());
  const slotEnd = normalizeSlot(body.slot_end) || addMinutes(slotStart, Number(dept?.session_duration) > 0 ? Number(dept.session_duration) : 30);

  const dup = ctx.requests.find(
    (r) => String(r.requested_date).slice(0, 10) === requestedDate && String(r.slot_start_time).slice(0, 8) === slotStart && norm(r.status) === 'pending'
  );
  if (dup) return fail(409, 'You already have a pending request for this date and time');

  // Auto-assign to the athlete's allotted specialist when that specialist works in the requested department.
  let assigned = Number(reg.allotted_staff_id) || 0;
  if (assigned > 0) {
    const staffRow = ctx.staffRows.find((s) => Number(s.id) === assigned);
    const mapped =
      Number(staffRow?.primary_department_id) === departmentId ||
      ctx.mappings.some((m) => Number(m.staff_id) === assigned && Number(m.department_id) === departmentId);
    if (!mapped) assigned = 0;
  }

  let appointmentId = null;
  if (assigned > 0) {
    const booked = await supabaseAdmin
      .from('session_allocations')
      .insert({
        registration_id: reg.id,
        staff_id: assigned,
        department_id: departmentId,
        session_type: 'regular',
        scheduled_date: requestedDate,
        scheduled_time: slotStart,
        end_time: slotEnd,
        status: 'scheduled',
      })
      .select('id')
      .single();
    // P0001: refused by the booking rules (busy, on leave, not In Office). The HOD then chooses someone.
    if (booked.error?.code === 'P0001') {
      if (/^This patient already/.test(booked.error.message)) return fail(409, 'You already have an appointment at this time.');
      assigned = 0;
    } else appointmentId = must(booked).id;
  }

  const clientId = newClientId();
  const createdAt = new Date().toISOString();
  const record = {
    id: clientId,
    registration_id: reg.id,
    athlete_name: reg.full_name,
    athlete_uid: reg.athlete_uid,
    sport_type: reg.sport_type,
    department_id: departmentId,
    department_name: deptName,
    assigned_staff_id: assigned > 0 ? assigned : null,
    specialist_name: assigned > 0 ? ctx.staffName.get(assigned) || '' : '',
    requested_date: requestedDate,
    slot_start_time: slotStart,
    slot_end_time: slotEnd,
    status: assigned > 0 ? 'auto_assigned' : 'pending',
    created_at: createdAt,
  };
  const { data: inserted, error: requestError } = await supabaseAdmin
    .from('appointment_requests')
    .insert({ client_key: String(clientId), record_payload: record })
    .select('id')
    .single();
  if (requestError || !inserted?.id) {
    // Nothing may stay half saved: the patient is told it failed
    if (appointmentId) await supabaseAdmin.from('session_allocations').delete().eq('id', appointmentId);
    return fail(500, 'Failed to submit request');
  }

  if (assigned > 0) {
    must(
      await supabaseAdmin
        .from('registrations')
        .update({
          allotted_staff_id: assigned,
          allotted_department_id: departmentId,
          appointment_status: 'Allotted',
          appointment_date: requestedDate,
          appointment_time: slotStart,
        })
        .eq('id', reg.id)
    );
    return ok({ message: `Appointment confirmed with ${record.specialist_name || 'your specialist'} on ${requestedDate} at ${slotStart.slice(0, 5)}.`, status: 'auto_assigned' }, 201);
  }

  const who = reg.full_name || `registration #${reg.id}`;
  await notifyUsers(
    FRONTDESK_NOTIFY_ROLES,
    'New athlete appointment request',
    `${who} requested an appointment on ${requestedDate} at ${slotStart.slice(0, 5)} for department: ${deptName}. Request ID ${inserted.id}. Use Booked Appointments to track until the HOD assigns a specialist.`,
    { registration_id: reg.id, appointment_request_id: inserted.id, department_id: departmentId }
  );
  return ok(
    {
      message: 'Appointment request submitted. The department HOD will assign a specialist and you will see the appointment once confirmed.',
      status: 'pending',
    },
    201
  );
}

export async function respondSessionExtensionHandler(caller, body = {}) {
  const extensionId = Number.parseInt(String(body.extension_id ?? ''), 10);
  const decision = String(body.decision || '');
  const reason = String(body.reason || '');
  const note = String(body.note || '').trim();
  if (!(extensionId > 0) || !['approved', 'rejected'].includes(decision)) return fail(400, 'Invalid request');
  if (decision === 'rejected' && !['not_extended', 'other'].includes(reason)) return fail(400, 'Select a rejection reason');
  if (decision === 'rejected' && reason === 'other' && !note) return fail(400, 'Please enter a reason');

  const reg = await resolvePortalRegistration(caller);
  if (!reg) return fail(404, 'Registration not found or not linked to your account');
  const ext = must(
    await supabaseAdmin
      .from('session_extensions')
      .select('*')
      .eq('id', extensionId)
      .eq('registration_id', reg.id)
      .maybeSingle()
  );
  if (!ext || norm(ext.extension_status || 'pending') !== 'pending' || ext.athlete_responded_at) {
    return fail(404, 'This extension is no longer awaiting your response.');
  }

  const respondedAt = new Date().toISOString();
  const changes = {
    extension_status: decision,
    athlete_response_reason: decision === 'approved' ? null : reason,
    athlete_response_note: decision === 'approved' ? null : note || null,
    athlete_responded_at: respondedAt,
    active_block: decision === 'approved',
  };
  // Keep the synced payload in step so specialists' cached copies pick up the response.
  const payload = { ...(ext.record_payload || {}), ...changes };
  must(
    await supabaseAdmin
      .from('session_extensions')
      .update({ ...changes, record_payload: ext.record_payload ? payload : null })
      .eq('id', extensionId)
  );

  if (decision === 'approved') {
    must(await supabaseAdmin.from('registrations').update({ appointment_status: 'Extended' }).eq('id', reg.id));
  } else {
    must(
      await supabaseAdmin
        .from('registrations')
        .update({ appointment_status: 'Allotted' })
        .eq('id', reg.id)
        .eq('appointment_status', 'Extended')
    );
  }
  return ok({ message: decision === 'approved' ? 'Extension accepted.' : 'Extension declined.' });
}

/** Clinic-local (Asia/Kolkata) date and minutes since midnight. */
function clinicNow(now = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(now);
  const get = (t) => parts.find((p) => p.type === t)?.value || '00';
  return { date: `${get('year')}-${get('month')}-${get('day')}`, minutes: Number(get('hour')) * 60 + Number(get('minute')) };
}

/**
 * Legacy get_appointment_slots.php: 09:00–19:00, 60-minute slots for Strength & Conditioning and 30-minute
 * slots otherwise, a 5-minute break between slots, past slots skipped today, and slots that already have a
 * pending / assigned request for the department removed.
 */
export function buildDepartmentSlots(departmentName, date, takenStartTimes = [], now = new Date()) {
  const name = String(departmentName || '').toLowerCase();
  const isSnc = name.includes('strength') && name.includes('conditioning');
  const duration = isSnc ? 60 : 30;
  const breakMin = 5;
  const clinic = clinicNow(now);
  const isToday = date === clinic.date;
  const taken = new Set((takenStartTimes || []).map((t) => String(t || '').slice(0, 5)));
  const fmt = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
  const slots = [];
  for (let t = 9 * 60; t + duration <= 19 * 60; ) {
    const start = t;
    if (isToday && start <= clinic.minutes) {
      t += duration + breakMin;
      continue;
    }
    t += duration;
    const slot = { start: fmt(start), end: fmt(t), label: `${fmt(start)} – ${fmt(t)}` };
    if (!taken.has(slot.start)) slots.push(slot);
    t += breakMin;
  }
  return slots;
}

export async function portalSlotsHandler(query) {
  const params = new URLSearchParams(query || '');
  const departmentId = Number.parseInt(params.get('department_id') || '', 10);
  const date = String(params.get('date') || '');
  if (!(departmentId > 0) || !DATE_RE.test(date)) return fail(400, 'Department and date are required');
  if (date < clinicNow().date) return fail(400, 'Date must be today or in the future');
  const dept = must(await supabaseAdmin.from('departments').select('id, name').eq('id', departmentId).maybeSingle());
  if (!dept) return fail(404, 'Department not found');
  const closed = await closedDayMessage(date);
  if (closed) return ok({ department: dept.name, slots: [], closed_message: closed });
  const taken = must(
    await supabaseAdmin
      .from('appointment_requests')
      .select('slot_start_time')
      .eq('requested_date', date)
      .eq('department_id', departmentId)
      .in('status', ['pending', 'assigned'])
  ) || [];
  return ok({ department: dept.name, slots: buildDepartmentSlots(dept.name, date, taken.map((r) => r.slot_start_time)) });
}

// ------------------------------------------------------------------ self-cancel (legacy cancel_session_allocation.php)

/** Legacy CANCELLATION_CUTOFF_MINS_BEFORE_START and CANCELLATION_BUFFER_MINUTES (includes/scheduling_buffer_rules.php). */
export const CANCELLATION_CUTOFF_MINUTES = 120;
export const CANCELLATION_BUFFER_MINUTES = 20;

const hhmmss = (t) => {
  const s = String(t || '').trim();
  return /^\d{1,2}:\d{2}$/.test(s) ? `${s.padStart(5, '0')}:00` : s.slice(0, 8);
};

/** Clinic-local (Asia/Kolkata, UTC+05:30) date + time → epoch ms. */
export function clinicTimestamp(date, time) {
  const ts = Date.parse(`${String(date || '').slice(0, 10)}T${hhmmss(time)}+05:30`);
  return Number.isFinite(ts) ? ts : null;
}

/**
 * Legacy cancellation rules for a portal user:
 *  - on or before (start − 120 minutes);
 *  - X−1−20: the specialist's latest other session ending at or before the start must end at least
 *    20 minutes before it (scheduling_validate_allocation_cancellation).
 * `otherIntervals` are the specialist's non-cancelled sessions for other registrations, as {start, end} ms.
 */
export function validatePortalCancellation(startMs, otherIntervals = [], nowMs = Date.now()) {
  if (startMs == null) return { ok: false, rule: 'INVALID_START', message: 'Invalid session start time.' };
  const deadline = startMs - CANCELLATION_CUTOFF_MINUTES * 60000;
  if (nowMs > deadline) {
    const fmt = (ms) =>
      new Intl.DateTimeFormat('en-IN', { timeZone: 'Asia/Kolkata', hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date(ms));
    return {
      ok: false,
      rule: 'CANCELLATION_TIME_WINDOW',
      message: `Cancellation deadline has passed. You must cancel on or before ${fmt(deadline)} for a session starting at ${fmt(startMs)} (${CANCELLATION_CUTOFF_MINUTES} minutes before start).`,
    };
  }
  const prevEnds = otherIntervals.map((iv) => iv.end).filter((e) => Number.isFinite(e) && e <= startMs);
  if (prevEnds.length && Math.max(...prevEnds) > startMs - CANCELLATION_BUFFER_MINUTES * 60000) {
    return {
      ok: false,
      rule: 'X-1-20',
      message: `Cancellation rule (X−1−20): the previous session on this specialist does not end at least ${CANCELLATION_BUFFER_MINUTES} minutes before this session start — cancellation not allowed.`,
    };
  }
  return { ok: true };
}

/**
 * POST /api/portal/cancel { reason } — the athlete / visitor cancels their own allotted session. Mirrors
 * appointment_cancellation_sync_from_session_allocation: the matching allocation and request are cancelled,
 * then the registration is re-pointed to the next active booking, or marked Cancelled when none remains.
 * Package credits need no separate refund here: used credits are counted from non-cancelled allocations.
 */
export async function cancelPortalSessionHandler(caller, body = {}, nowMs = Date.now()) {
  const reason = String(body.reason ?? body.cancellation_reason ?? '').trim();
  if (!reason) return fail(400, 'Cancellation reason is required');
  const reg = await resolvePortalRegistration(caller);
  if (!reg) return fail(404, 'No registration is linked to this login yet. Please contact the front desk.');
  const staffId = Number(reg.allotted_staff_id) || 0;
  if (staffId <= 0) return fail(400, 'No specialist assignment to cancel');
  const date = String(reg.appointment_date || '').slice(0, 10);
  const time = hhmmss(reg.appointment_time);

  if (date && time) {
    const [others, depts] = await Promise.all([
      supabaseAdmin
        .from('session_allocations')
        .select('scheduled_date, scheduled_time, end_time, department_id, status, registration_id')
        .eq('staff_id', staffId)
        .neq('registration_id', reg.id)
        .eq('scheduled_date', date),
      supabaseAdmin.from('departments').select('id, session_duration'),
    ]);
    const duration = new Map((must(depts) || []).map((d) => [Number(d.id), Number(d.session_duration) || 30]));
    const intervals = (must(others) || [])
      .filter((a) => norm(a.status) !== 'cancelled')
      .map((a) => {
        const start = clinicTimestamp(a.scheduled_date, a.scheduled_time || '09:00');
        const end = a.end_time ? clinicTimestamp(a.scheduled_date, a.end_time) : start + (duration.get(Number(a.department_id)) || 30) * 60000;
        return { start, end };
      });
    const check = validatePortalCancellation(clinicTimestamp(date, time), intervals, nowMs);
    if (!check.ok) return { status: 409, json: { success: false, message: check.message, rule: check.rule } };
  }

  const nowIso = new Date(nowMs).toISOString();
  // 1. allocation
  if (date && time) {
    must(
      await supabaseAdmin
        .from('session_allocations')
        .update({ status: 'cancelled', cancellation_reason: reason, updated_at: nowIso })
        .eq('registration_id', reg.id)
        .eq('staff_id', staffId)
        .eq('scheduled_date', date)
        .eq('scheduled_time', time)
        .neq('status', 'cancelled')
    );
  } else {
    must(
      await supabaseAdmin
        .from('session_allocations')
        .update({ status: 'cancelled', cancellation_reason: reason, updated_at: nowIso })
        .eq('registration_id', reg.id)
        .eq('staff_id', staffId)
        .eq('session_type', 'regular')
        .neq('status', 'cancelled')
    );
  }

  // 2. matching appointment request (record_payload kept in step for the browser caches)
  const requests = must(
    await supabaseAdmin
      .from('appointment_requests')
      .select('id, assigned_staff_id, requested_date, slot_start_time, status, record_payload')
      .eq('registration_id', reg.id)
  ) || [];
  const closed = (s) => ['cancelled', 'rejected'].includes(norm(s));
  for (const r of requests) {
    if (closed(r.status) || Number(r.assigned_staff_id) !== staffId) continue;
    if (String(r.requested_date || '').slice(0, 10) !== date || hhmmss(r.slot_start_time) !== time) continue;
    const payload = r.record_payload && typeof r.record_payload === 'object' ? { ...r.record_payload, status: 'cancelled' } : null;
    must(await supabaseAdmin.from('appointment_requests').update({ status: 'cancelled', updated_at: nowIso, ...(payload ? { record_payload: payload } : {}) }).eq('id', r.id));
  }

  // 3. re-point the registration (appointment_cancellation_realign_registration_allotment)
  const sameSlot = (d, t) => String(d || '').slice(0, 10) === date && hhmmss(t) === time;
  const byDateTime = (a, b) => `${a.d} ${a.t}`.localeCompare(`${b.d} ${b.t}`);
  let next = requests
    .filter((r) => !closed(r.status) && !sameSlot(r.requested_date, r.slot_start_time) && r.requested_date)
    .map((r) => ({ staff: r.assigned_staff_id, d: String(r.requested_date).slice(0, 10), t: hhmmss(r.slot_start_time) }))
    .sort(byDateTime)[0];
  if (!next) {
    const allocs = must(
      await supabaseAdmin.from('session_allocations').select('staff_id, scheduled_date, scheduled_time, status').eq('registration_id', reg.id)
    ) || [];
    next = allocs
      .filter((a) => norm(a.status) !== 'cancelled' && !sameSlot(a.scheduled_date, a.scheduled_time) && a.scheduled_date)
      .map((a) => ({ staff: a.staff_id, d: String(a.scheduled_date).slice(0, 10), t: hhmmss(a.scheduled_time) }))
      .sort(byDateTime)[0];
  }
  must(
    await supabaseAdmin
      .from('registrations')
      .update(
        next
          ? { allotted_staff_id: Number(next.staff) || null, appointment_date: next.d, appointment_time: next.t || null, appointment_status: 'Allotted' }
          : { allotted_staff_id: null, appointment_date: null, appointment_time: null, appointment_status: 'Cancelled' }
      )
      .eq('id', reg.id)
  );
  return ok({ message: 'Session allocation cancelled' });
}

/**
 * Internship programme API (legacy PHP intern pages; see the header of
 * supabase/migrations/20261219001000_internship_programme.sql for the full list).
 *
 *   POST /api/register                      public   registration form, all categories (legacy submit_data.php)
 *   GET  /api/intern/colleges               public   legacy get_colleges.php
 *   …/api/intern/<action>                   bearer   see INTERN_ROUTES below for each action and who may call it
 *
 * Every write runs with the service role after an explicit role / permission check that mirrors the legacy
 * page. Answer keys, timers, attendance windows, geofencing, batch numbering, mentor rotation and certificate
 * eligibility are enforced here, never in the browser.
 */
import crypto from 'node:crypto';
import { supabaseAdmin } from './supabase.js';
import DEFAULTS from './data/internshipAssessmentDefaults.js';
import {
  ASSESSMENT_DURATION_SECONDS,
  CERT_GENERAL_DEFAULTS,
  CERT_PROGRAM_DEFAULTS,
  CERT_TEXT_DEFAULTS,
  EVAL_TYPE_TO_WEEKLY,
  MILESTONE_KEYS,
  PRE_EVAL_QUESTION_COUNT,
  WEEKLY_COMMENT_FIELDS,
  WEEKLY_TYPES,
  activeBatchMonth,
  batchSlugForMonth,
  certificateDefaults,
  cleanFeedbackQuestions,
  cleanFinalAnswers,
  cleanFinalRows,
  currentInternWeek,
  filterBatchHolidays,
  finalSecondsLeft,
  formatLongDate,
  internAttendanceWindow,
  internUsername,
  isFutureCohortMonth,
  isInternCategory,
  isYmd,
  istDate,
  istMinutes,
  mergeCertificate,
  normalizeWeeklyConfig,
  parseCsv,
  preEvaluationBreakdown,
  preEvaluationFromRows,
  preEvaluationToRows,
  programProgress,
  programStartDate,
  publicFinalQuestions,
  publicPreEvaluation,
  resolveCohortMonth,
  scoreFinal,
  scorePreEvaluation,
  toCsv,
  validateFeedbackAnswers,
  validateWeeklyEvaluation,
  verifyGeofence,
} from './internshipRules.js';
import { renderCertificateEmailHtml, renderCertificatePrintHtml } from './internshipCertificate.js';
import { buildMentorImportPreview } from './mentorImport.js';
import { readXlsxRows } from './xlsxReader.js';
import {
  buildCoachAthleteNotificationBody,
  buildCoordinatorInternNotificationBody,
  buildPortalCredentialsBody,
  buildRegistrationSuccessBody,
  isValidEmail,
  mailReasonText,
  sendMail,
} from './mailer.js';

const BUCKET = 'intern-documents';
const PHOTO_MAX_BYTES = 50 * 1024;
const NOC_MAX_BYTES = 50 * 1024;
const IMPORT_MAX_BYTES = 3 * 1024 * 1024;
const INTERN_ROLES = ['Interns', 'Intern'];
const EXTERNAL_ROLES = ['Athlete', 'Visitor', 'Interns', 'Intern', 'Coach', 'College Coordinator'];
const IT_SA = ['IT Support', 'Super Admin'];
const SETTING_KEYS = {
  programs: 'internship_cert_program_options',
  general: 'internship_cert_general',
  texts: 'internship_cert_texts',
  mentorMgmt: 'mentor_management_enabled',
};

const ok = (json = {}, status = 200) => ({ status, json: { success: true, ...json } });
const fail = (status, message, extra = {}) => ({ status, json: { success: false, message, ...extra } });
const norm = (v) => String(v ?? '').trim().toLowerCase();
const int = (v) => {
  const n = Number.parseInt(v, 10);
  return Number.isFinite(n) ? n : 0;
};
const bool = (v) => v === true || v === 1 || v === '1' || v === 'true' || v === 'on';

function db() {
  if (!supabaseAdmin) throw Object.assign(new Error('Server is missing SUPABASE_SERVICE_ROLE_KEY.'), { status: 503 });
  return supabaseAdmin;
}

async function must(promise, context) {
  const { data, error } = await promise;
  if (error) throw new Error(`${context}: ${error.message}`);
  return data;
}

// ---------------------------------------------------------------------------------------------------------
// Caller capabilities
// ---------------------------------------------------------------------------------------------------------
const isStaff = (caller) => Boolean(caller?.role) && !EXTERNAL_ROLES.includes(caller.role);
const isIntern = (caller) => INTERN_ROLES.includes(caller?.role);

async function permissionsOf(caller) {
  if (!caller?.user?.id) return [];
  if (!caller._permissions) {
    const rows = await must(db().from('user_permissions').select('permission').eq('user_id', caller.user.id), 'permissions');
    caller._permissions = (rows || []).map((r) => r.permission);
  }
  return caller._permissions;
}

/** Legacy: Super Admin or internship_coordinator permission (plus IT and the app's internal coordinator role). */
async function isInternshipAdmin(caller) {
  if (['Super Admin', 'IT Support', 'Intern Coordinator'].includes(caller?.role)) return true;
  return isStaff(caller) && (await permissionsOf(caller)).includes('internship_coordinator');
}

/** Legacy rbac_user_is_specialist_equivalent(): Specialist, Centre Head, or the centre-head permission. */
async function isSpecialistEquivalent(caller) {
  if (['Specialist', 'Centre Head'].includes(caller?.role)) return true;
  return isStaff(caller) && (await permissionsOf(caller)).includes('centre_head');
}

async function hasMentorPermission(caller) {
  return isStaff(caller) && (await permissionsOf(caller)).includes('mentor');
}

// ---------------------------------------------------------------------------------------------------------
// Shared loaders
// ---------------------------------------------------------------------------------------------------------
const REG_FIELDS =
  'id, athlete_uid, full_name, email, phone, dob, gender, address, city, state, postal_code, blood_group, category, college, course_type, ' +
  'degree_year, specialization, degree_completion_date, coord_name, coord_phone, coord_email, coach_name, coach_email, reg_date, ' +
  'batch_code, batch_number, photo_path, noc_path, noc_brought, noc_verified, photo_verified, pre_paid, amount_paid, payment_mode, ' +
  'payment_bank, utr_no, certificate_issued, certificate_issued_at, reason_for_internship, aadhaar_number';

async function loadIntern(registrationId) {
  const id = int(registrationId);
  if (id <= 0) return null;
  const row = await must(db().from('registrations').select(REG_FIELDS).eq('id', id).maybeSingle(), 'registration');
  return row && isInternCategory(row.category) ? row : null;
}

async function loadInternsForMonth(ym) {
  const [y, m] = ym.split('-').map(Number);
  const from = `${ym}-01`;
  const to = m === 12 ? `${y + 1}-01-01` : `${y}-${String(m + 1).padStart(2, '0')}-01`;
  const rows = await must(
    db().from('registrations').select(REG_FIELDS).gte('reg_date', from).lt('reg_date', to).order('full_name', { ascending: true }).limit(5000),
    'cohort'
  );
  return (rows || []).filter((r) => isInternCategory(r.category));
}

async function loadSetting(key, fallback) {
  const row = await must(db().from('app_settings').select('setting_value').eq('setting_key', key).maybeSingle(), `setting ${key}`);
  return row ? row.setting_value : fallback;
}

async function saveSetting(key, value) {
  const existing = await must(db().from('app_settings').select('id').eq('setting_key', key).maybeSingle(), `setting ${key}`);
  if (existing) {
    await must(db().from('app_settings').update({ setting_value: value, updated_at: new Date().toISOString() }).eq('id', existing.id), `save ${key}`);
  } else {
    await must(db().from('app_settings').insert({ setting_key: key, setting_value: value }), `save ${key}`);
  }
}

async function mentorManagementEnabled() {
  const v = await loadSetting(SETTING_KEYS.mentorMgmt, 1);
  return !(v === 0 || v === '0' || v === false);
}

async function loadAssessmentConfig(type) {
  const row = await must(
    db().from('internship_assessment_config').select('payload_json').eq('assessment_type', type).maybeSingle(),
    'assessment config'
  );
  const saved = row?.payload_json;
  if (type === 'weekly_assessments') return normalizeWeeklyConfig(saved, DEFAULTS.weekly_assessments);
  if (type === 'pre_evaluation') return saved?.correct && saved?.sections ? saved : DEFAULTS.pre_evaluation;
  if (type === 'final_assessment') return Array.isArray(saved?.questions) && saved.questions.length ? saved : DEFAULTS.final_assessment;
  return saved;
}

async function batchStartMap(codes) {
  const list = [...new Set(codes.filter((c) => c && String(c).length === 9))];
  if (!list.length) return {};
  const rows = await must(db().from('batch_start_dates').select('batch_code, start_date').in('batch_code', list), 'batch start');
  return Object.fromEntries((rows || []).map((r) => [r.batch_code, r.start_date]));
}

async function holidaysForBatches(batchNumbers) {
  const list = [...new Set(batchNumbers.filter((n) => Number(n) > 0).map(Number))];
  if (!list.length) return {};
  const rows = await must(db().from('internship_holidays').select('batch_number, holiday_date').in('batch_number', list), 'holidays');
  const out = {};
  for (const r of rows || []) (out[r.batch_number] ||= []).push(String(r.holiday_date).slice(0, 10));
  return out;
}

async function internWeekInfo(reg, today) {
  const starts = await batchStartMap([reg.batch_code]);
  const holidays = await holidaysForBatches([reg.batch_number]);
  const start = programStartDate(reg.batch_code, reg.reg_date, starts);
  return { program_start: start, ...currentInternWeek(start, today, holidays[reg.batch_number] || []) };
}

async function mentorNames(ids) {
  const list = [...new Set(ids.filter(Boolean))];
  if (!list.length) return {};
  const rows = await must(db().from('profiles').select('id, full_name, email').in('id', list), 'mentor names');
  return Object.fromEntries((rows || []).map((p) => [p.id, p.full_name || p.email]));
}

async function activeMentors() {
  const rows = await must(db().rpc('intern_active_mentors'), 'active mentors');
  return (rows || []).map((r) => ({ id: r.user_id, name: r.full_name, department: r.department_name }));
}

/** Every Specialist holding the mentor permission (legacy import / bulk save candidate list), with departments. */
async function mentorDirectory() {
  const perms = await must(db().from('user_permissions').select('user_id').eq('permission', 'mentor'), 'mentor permission');
  const ids = (perms || []).map((p) => p.user_id);
  if (!ids.length) return [];
  const profiles = await must(db().from('profiles').select('id, full_name, email, username, role').in('id', ids), 'mentor profiles');
  const specialists = (profiles || []).filter((p) => p.role === 'Specialist');
  const staff = await must(db().from('staff').select('id, user_id, primary_department_id').in('user_id', specialists.map((p) => p.id)), 'mentor staff');
  const staffIds = (staff || []).map((s) => s.id);
  const [udm, sd, depts] = await Promise.all([
    staffIds.length ? must(db().from('user_department_mapping').select('staff_id, department_id').in('staff_id', staffIds), 'udm') : [],
    staffIds.length ? must(db().from('specialist_departments').select('staff_id, department_id').eq('is_active', true).in('staff_id', staffIds), 'sd') : [],
    must(db().from('departments').select('id, name'), 'departments'),
  ]);
  const deptName = Object.fromEntries((depts || []).map((d) => [d.id, d.name]));
  return specialists.map((p) => {
    const s = (staff || []).find((x) => x.user_id === p.id);
    const deptIds = new Set([s?.primary_department_id, ...(udm || []).filter((x) => x.staff_id === s?.id).map((x) => x.department_id), ...(sd || []).filter((x) => x.staff_id === s?.id).map((x) => x.department_id)].filter(Boolean));
    const display = p.full_name || String(p.username || p.email || '').split('@')[0].replace(/[._]/g, ' ');
    return {
      id: p.id,
      name: display,
      aliases: [p.full_name, p.username, String(p.username || '').replace(/@.*/, ''), String(p.email || '').replace(/@.*/, '')].filter(Boolean),
      departments: [...deptIds].map((d) => deptName[d]).filter(Boolean),
    };
  });
}

async function milestonesFromDb(registrationId) {
  const [pre, weekly, spec, fin] = await Promise.all([
    must(db().from('intern_pre_evaluation').select('id').eq('registration_id', registrationId).limit(1), 'pre'),
    must(db().from('intern_weekly_evaluations').select('eval_type').eq('registration_id', registrationId), 'weekly'),
    must(db().from('specialist_intern_assessments').select('assessment_type').eq('registration_id', registrationId).not('completed_at', 'is', null), 'spec'),
    must(db().from('intern_final_assessment').select('id').eq('registration_id', registrationId).not('submitted_at', 'is', null).limit(1), 'final'),
  ]);
  const m = { m_pre: pre.length > 0, m_w1: false, m_w2: false, m_w3: false, m_w4: false, m_final: fin.length > 0 };
  const key = { weekly_1: 'm_w1', weekly_2: 'm_w2', weekly_3: 'm_w3', weekly_4: 'm_w4', final: 'm_final' };
  for (const w of weekly) m[key[EVAL_TYPE_TO_WEEKLY[w.eval_type]]] = true;
  for (const s of spec) m[key[s.assessment_type]] = true;
  return m;
}

async function certificateSettings() {
  const [programs, general, texts] = await Promise.all([
    loadSetting(SETTING_KEYS.programs, CERT_PROGRAM_DEFAULTS),
    loadSetting(SETTING_KEYS.general, CERT_GENERAL_DEFAULTS),
    loadSetting(SETTING_KEYS.texts, CERT_TEXT_DEFAULTS),
  ]);
  const programOptions = (Array.isArray(programs) ? programs : []).map((p) => String(p).trim()).filter(Boolean);
  return {
    program_options: programOptions.length ? programOptions : CERT_PROGRAM_DEFAULTS,
    general: {
      coordinator_name: String(general?.coordinator_name || '').trim() || CERT_GENERAL_DEFAULTS.coordinator_name,
      director_name: String(general?.director_name || '').trim() || CERT_GENERAL_DEFAULTS.director_name,
    },
    texts: Object.fromEntries(Object.keys(CERT_TEXT_DEFAULTS).map((k) => [k, String(texts?.[k] || '').trim() || CERT_TEXT_DEFAULTS[k]])),
  };
}

async function certificateData(reg, today) {
  const [settings, milestones, saved] = await Promise.all([
    certificateSettings(),
    milestonesFromDb(reg.id),
    must(db().from('internship_certificate_saved').select('*').eq('registration_id', reg.id).maybeSingle(), 'saved certificate'),
  ]);
  const defaults = certificateDefaults({
    fullName: reg.full_name,
    regDate: reg.reg_date,
    today,
    general: settings.general,
    programOptions: settings.program_options,
    milestones,
  });
  return { settings, data: { ...settings.texts, ...mergeCertificate(defaults, saved) } };
}

async function signedUrl(path) {
  if (!path) return null;
  const { data, error } = await db().storage.from(BUCKET).createSignedUrl(path, 600);
  return error ? null : data?.signedUrl || null;
}

function decodeUpload(base64, maxBytes) {
  const raw = String(base64 || '').replace(/^data:[^;]+;base64,/, '');
  if (!raw) return { error: 'No file was uploaded.' };
  const buf = Buffer.from(raw, 'base64');
  if (!buf.length) return { error: 'The uploaded file is empty.' };
  if (buf.length > maxBytes) return { error: `File is ${(buf.length / 1024).toFixed(1)} KB; the limit is ${Math.round(maxBytes / 1024)} KB.` };
  return { buf };
}

/** Content sniffing (legacy trusted the browser MIME type; the magic bytes are checked here instead). */
function sniffType(buf) {
  if (buf[0] === 0xff && buf[1] === 0xd8 && buf[2] === 0xff) return 'image/jpeg';
  if (buf.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))) return 'image/png';
  if (buf.subarray(0, 5).toString('latin1') === '%PDF-') return 'application/pdf';
  return '';
}

async function uploadDocument(path, buf, contentType) {
  const { error } = await db().storage.from(BUCKET).upload(path, buf, { contentType, upsert: true });
  if (error) throw new Error(`Upload failed: ${error.message}`);
  return path;
}

/** Can this caller read the given intern's records? (staff, the intern, or their college coordinator / coach). */
async function canViewIntern(caller, reg) {
  if (!reg) return false;
  if (isStaff(caller)) return true;
  if (isIntern(caller)) return Number(caller.profile?.registration_id) === Number(reg.id);
  if (['College Coordinator', 'Coach'].includes(caller.role)) return norm(reg.coord_email) && norm(reg.coord_email) === norm(caller.profile?.email);
  return false;
}

async function myIntern(caller) {
  const reg = await loadIntern(caller.profile?.registration_id);
  if (!reg) throw Object.assign(new Error('No internship registration is linked to this login.'), { status: 404 });
  return reg;
}

// ---------------------------------------------------------------------------------------------------------
// Public registration (legacy submit_data.php)
// ---------------------------------------------------------------------------------------------------------
const CATEGORY_LABELS = { athlete: 'Athlete', special_athlete: 'Special Athlete', visitor: 'Visitor', intern: 'Intern' };
const UID_PREFIX = { athlete: 'ATH', special_athlete: 'ATH', visitor: 'VIS', intern: 'INT' };
const PUBLIC_FIELDS = [
  'full_name', 'dob', 'gender', 'phone', 'email', 'address', 'city', 'state', 'postal_code', 'blood_group', 'sport_type', 'visit_purpose',
  'college', 'course_type', 'degree_year', 'specialization', 'degree_completion_date', 'coord_name', 'coord_phone', 'coord_email',
  'coach_name', 'coach_phone', 'coach_email', 'referred_by', 'payment_mode', 'utr_no', 'current_role', 'dominant_side', 'level',
  'how_know_css', 'strong_area_1', 'strong_area_2', 'strong_area_3', 'preferred_date', 'preferred_time_slot', 'billing_category',
  'reason_for_internship', 'passport_number',
];

async function phoneAlreadyRegistered(phone) {
  const digits = String(phone || '').replace(/\D/g, '');
  if (digits.length < 10) return false;
  const last10 = digits.slice(-10);
  const rows = await must(db().from('registrations').select('id, phone').ilike('phone', `%${last10.slice(-4)}`).limit(500), 'phone check');
  return (rows || []).some((r) => String(r.phone || '').replace(/\D/g, '').slice(-10) === last10);
}

async function createInternLogin(reg) {
  const username = internUsername(reg.id);
  const password = crypto.randomBytes(4).toString('hex'); // legacy bin2hex(random_bytes(4))
  // Supabase Auth needs an e-mail; the intern signs in with the username, and the real e-mail stays on the
  // registration (it is often shared with an athlete or coach login, which would collide).
  const loginEmail = `${username.toLowerCase()}@interns.invalid`;
  const { data, error } = await db().auth.admin.createUser({
    email: loginEmail,
    password,
    email_confirm: true,
    user_metadata: { username, full_name: reg.full_name, role: 'Interns' },
  });
  if (error || !data?.user) throw new Error(error?.message || 'Could not create the intern login.');
  const userId = data.user.id;
  const { error: profErr } = await db().from('profiles').upsert(
    {
      id: userId,
      email: loginEmail,
      username,
      full_name: reg.full_name,
      role: 'Interns',
      registration_id: reg.id,
      is_active: true,
      is_suspended: false,
      centre_head_permission: false,
      updated_at: new Date().toISOString(),
    },
    { onConflict: 'id' }
  );
  if (profErr) {
    await db().auth.admin.deleteUser(userId).catch(() => {});
    throw new Error(profErr.message);
  }
  await db().from('profile_credentials').upsert({ user_id: userId, initial_password: password, updated_at: new Date().toISOString() }, { onConflict: 'user_id' });
  return { user_id: userId, username, password };
}

function cleanPublic(body) {
  const out = {};
  for (const k of PUBLIC_FIELDS) {
    if (body[k] === undefined || body[k] === null) continue;
    const v = typeof body[k] === 'string' ? body[k].trim() : body[k];
    if (v === '') continue;
    out[k] = typeof v === 'string' ? v.slice(0, 2000) : v;
  }
  if (out.dob && !isYmd(String(out.dob))) delete out.dob;
  if (out.preferred_date && !isYmd(String(out.preferred_date))) delete out.preferred_date;
  if (out.degree_completion_date && !isYmd(String(out.degree_completion_date))) delete out.degree_completion_date;
  return out;
}

export async function publicRegistrationHandler(body = {}, { nowMs = Date.now() } = {}) {
  const category = norm(body.category).replace(/\s+/g, '_');
  if (!CATEGORY_LABELS[category]) return fail(400, 'Please choose a registration category.');
  const fields = cleanPublic(body);
  if (!fields.full_name) return fail(400, 'Registration failed: Name is required.');
  if (/[0-9]/.test(fields.full_name)) return fail(400, 'Full name should contain only letters and spaces (no numbers).');
  if (!fields.phone) return fail(400, 'Phone number is required.');
  if (fields.email && !isValidEmail(fields.email)) return fail(400, 'Please enter a valid e-mail address.');
  for (const k of ['coach_email', 'coord_email']) if (fields[k] && !isValidEmail(fields[k])) delete fields[k];

  const isInternReg = category === 'intern';
  let photo = null;
  if (isInternReg) {
    const aadhaar = String(body.aadhaar_number || '').replace(/\s+/g, '');
    if (!/^\d{12}$/.test(aadhaar)) return fail(400, 'Aadhaar number must be 12 digits.');
    fields.aadhaar_number = aadhaar;
    if (!bool(body.noc_brought)) return fail(400, 'Please confirm you will bring the NOC from your college.');
    const up = decodeUpload(body.photo_base64, PHOTO_MAX_BYTES);
    if (up.error) return fail(400, `Passport-size photograph: ${up.error}`);
    const type = sniffType(up.buf);
    if (!['image/jpeg', 'image/png'].includes(type)) return fail(400, 'Passport-size photograph must be a JPG or PNG image.');
    if (!fields.college) return fail(400, 'Please select your college/university.');
    photo = { buf: up.buf, type };
    fields.noc_brought = true;
    fields.sport_type = fields.sport_type || 'Academic Internship';
    fields.visit_purpose = 'Internship';
  }

  if (await phoneAlreadyRegistered(fields.phone)) {
    return fail(409, 'This phone number is already registered. Please contact the front desk if you need assistance.');
  }

  const today = istDate(nowMs);
  const insert = {
    ...fields,
    category: CATEGORY_LABELS[category],
    reg_date: today,
    vip_flag: false,
  };
  if (['athlete', 'special_athlete'].includes(category) && fields.coach_email) {
    insert.coach_onboarded = false;
    insert.coach_access_active = false;
  }
  const created = await must(db().from('registrations').insert(insert).select('id').single(), 'registration insert');
  const id = created.id;
  const uid = isInternReg ? internUsername(id) : `${UID_PREFIX[category]}-${today.slice(0, 4)}-${String(id).padStart(3, '0')}`;
  await must(db().from('registrations').update({ athlete_uid: uid }).eq('id', id), 'registration uid');

  const regDateDisplay = formatLongDate(today);
  const result = { registration_id: id, athlete_uid: uid, category: CATEGORY_LABELS[category], mail: [] };

  if (!isInternReg) {
    if (fields.email) {
      const r = await sendMail({
        to: fields.email,
        subject: 'Registration Successful - Sports Science Engine',
        html: buildRegistrationSuccessBody({ fullName: fields.full_name, category: CATEGORY_LABELS[category], phone: fields.phone, date: regDateDisplay }),
      });
      result.mail.push({ to: 'registrant', ...r });
    }
    if (fields.coach_email && ['athlete', 'special_athlete'].includes(category)) {
      const r = await sendMail({
        to: fields.coach_email,
        subject: `Update: Your Athlete ${fields.full_name} has registered at CSS`,
        html: buildCoachAthleteNotificationBody({ coachName: fields.coach_name, athleteName: fields.full_name, sport: fields.sport_type || fields.visit_purpose || '—', date: regDateDisplay }),
      });
      result.mail.push({ to: 'coach', ...r });
    }
    return ok({ message: 'Registration submitted.', ...result }, 201);
  }

  // Intern: photo → batch code → login → mentor → mails (legacy order).
  const ext = photo.type === 'image/png' ? 'png' : 'jpg';
  const photoPath = await uploadDocument(`interns/${id}/photo.${ext}`, photo.buf, photo.type);
  await must(db().from('registrations').update({ photo_path: photoPath }).eq('id', id), 'photo path');
  const batchSlug = /^\d{2}\/\d{2}$/.test(String(body.batch_slug || '')) ? String(body.batch_slug) : '';
  const batch = await must(db().rpc('intern_assign_batch', { p_registration_id: id, p_batch_slug: batchSlug, p_college: fields.college, p_reg_date: today }), 'batch');
  result.batch_code = batch?.batch_code;

  const reg = { id, full_name: fields.full_name };
  const login = await createInternLogin(reg);
  result.username = login.username;
  result.password = login.password;

  const mentor = await must(db().rpc('intern_allocate_mentor', { p_registration_id: id, p_batch_month: today.slice(0, 7) }), 'mentor');
  result.mentor_allocation = mentor;

  const recipients = [...new Set([fields.email, fields.coach_email].filter((e) => e && isValidEmail(e)).map(norm))];
  const body1 = buildRegistrationSuccessBody({
    fullName: fields.full_name,
    category: 'Intern',
    phone: fields.phone,
    date: regDateDisplay,
    internUsername: login.username,
    internPassword: login.password,
  });
  for (const to of recipients) {
    result.mail.push({ to: to === norm(fields.email) ? 'intern' : 'coach', ...(await sendMail({ to, subject: 'Registration Successful - Sports Science Engine', html: body1 })) });
  }
  if (fields.coord_email) {
    let course = fields.course_type || '—';
    if (fields.course_type === 'Master of Science' && fields.specialization) course += ` - ${fields.specialization}`;
    if (fields.degree_year) course += ` (${fields.degree_year})`;
    if (fields.degree_year === 'Completed' && fields.degree_completion_date) course += ` ${fields.degree_completion_date}`;
    result.mail.push({
      to: 'coordinator',
      ...(await sendMail({
        to: fields.coord_email,
        subject: `Internship Registration: ${fields.full_name} - Sports Science Engine`,
        html: buildCoordinatorInternNotificationBody({ coordName: fields.coord_name, internName: fields.full_name, college: fields.college || '—', courseType: course, date: regDateDisplay }),
      })),
    });
  }
  return ok({ message: 'Internship registration submitted.', ...result }, 201);
}

export async function collegesHandler() {
  const rows = await must(db().from('internship_colleges').select('id, college_name, coordinator_name, coordinator_phone, coordinator_email').order('college_name'), 'colleges');
  return ok({ colleges: rows || [] });
}

// ---------------------------------------------------------------------------------------------------------
// Intern portal
// ---------------------------------------------------------------------------------------------------------
async function internMe(caller, nowMs) {
  const reg = await myIntern(caller);
  const today = istDate(nowMs);
  const [week, assignment, pre, fin, form, attToday, locations, weekly] = await Promise.all([
    internWeekInfo(reg, today),
    must(db().from('intern_mentor_assignments').select('*').eq('registration_id', reg.id).maybeSingle(), 'mentors'),
    must(db().from('intern_pre_evaluation').select('total_marks, submitted_at, auto_submitted').eq('registration_id', reg.id).maybeSingle(), 'pre'),
    must(db().from('intern_final_assessment').select('started_at, submitted_at, score, total_questions, auto_submitted').eq('registration_id', reg.id).maybeSingle(), 'final'),
    must(db().from('intern_feedback_forms').select('id, title, description, questions_json').eq('is_published', true).maybeSingle(), 'feedback form'),
    must(db().from('intern_self_attendance').select('*').eq('registration_id', reg.id).eq('attendance_date', today).maybeSingle(), 'attendance'),
    must(db().from('office_locations').select('location_name, latitude, longitude, geofence_radius, is_active').order('sort_order', { ascending: true }), 'locations'),
    must(db().from('intern_weekly_evaluations').select('eval_type, week_number, final_score, eval_date').eq('registration_id', reg.id), 'weekly'),
  ]);
  const names = await mentorNames([1, 2, 3, 4].map((w) => assignment?.[`week_${w}_mentor_id`]));
  let feedback = null;
  if (form) {
    const sub = await must(db().from('intern_feedback_submissions').select('submitted_at').eq('form_id', form.id).eq('registration_id', reg.id).maybeSingle(), 'feedback sub');
    feedback = { form: { id: form.id, title: form.title, description: form.description, questions: form.questions_json || [] }, submitted_at: sub?.submitted_at || null };
  }
  const progress = programProgress(reg.reg_date, today);
  const presentDays = await must(db().from('intern_self_attendance').select('attendance_date').eq('registration_id', reg.id).neq('start_type', 'leave'), 'days present');
  return ok({
    today,
    intern: {
      ...reg,
      aadhaar_number: reg.aadhaar_number ? `XXXX XXXX ${String(reg.aadhaar_number).slice(-4)}` : null,
      photo_url: await signedUrl(reg.photo_path),
      noc_url: await signedUrl(reg.noc_path),
    },
    progress,
    week,
    mentors: [1, 2, 3, 4].map((w) => ({ week: w, mentor_id: assignment?.[`week_${w}_mentor_id`] || null, name: names[assignment?.[`week_${w}_mentor_id`]] || null })),
    pre_evaluation: pre ? { submitted_at: pre.submitted_at, total_marks: pre.total_marks, out_of: PRE_EVAL_QUESTION_COUNT, auto_submitted: pre.auto_submitted } : null,
    final_assessment: {
      eligible: progress.days_elapsed >= progress.total_days,
      started_at: fin?.started_at || null,
      submitted_at: fin?.submitted_at || null,
      score: fin?.submitted_at ? fin.score : null,
      total_questions: fin?.total_questions || 20,
      auto_submitted: Boolean(fin?.auto_submitted),
    },
    weekly_evaluations: weekly || [],
    certificate: { issued: Boolean(reg.certificate_issued), issued_at: reg.certificate_issued_at },
    feedback,
    attendance: {
      today: attToday,
      window: internAttendanceWindow(reg.college),
      locations: (locations || []).filter((l) => l.is_active !== false).map((l) => l.location_name),
      days_present: (presentDays || []).length,
    },
  });
}

async function internPreEvaluation(caller, body, method) {
  const reg = await myIntern(caller);
  const cfg = await loadAssessmentConfig('pre_evaluation');
  const existing = await must(db().from('intern_pre_evaluation').select('*').eq('registration_id', reg.id).maybeSingle(), 'pre');
  if (method === 'GET') {
    if (existing) return ok({ submitted: true, total_marks: existing.total_marks, out_of: PRE_EVAL_QUESTION_COUNT, auto_submitted: existing.auto_submitted, submitted_at: existing.submitted_at, breakdown: preEvaluationBreakdown(cfg, existing), subjective: cfg.subjective, q21_text: existing.q21_text, q22_text: existing.q22_text });
    return ok({ submitted: false, duration_seconds: ASSESSMENT_DURATION_SECONDS, ...publicPreEvaluation(cfg) });
  }
  if (existing) return fail(409, 'You have already submitted the pre-evaluation.');
  const scored = scorePreEvaluation(cfg, body, bool(body.auto_submit));
  if (scored.errors.length) return fail(400, scored.errors[0], { errors: scored.errors });
  const row = { registration_id: reg.id, q21_text: scored.q21_text, q22_text: scored.q22_text, total_marks: scored.total_marks, auto_submitted: bool(body.auto_submit) };
  for (let i = 1; i <= PRE_EVAL_QUESTION_COUNT; i += 1) row[`q${i}`] = scored.answers[`q${i}`];
  const { error } = await db().from('intern_pre_evaluation').insert(row);
  if (error) return error.code === '23505' ? fail(409, 'You have already submitted the pre-evaluation.') : fail(500, error.message);
  return ok({ message: 'Pre-evaluation submitted.', total_marks: scored.total_marks, out_of: PRE_EVAL_QUESTION_COUNT });
}

async function finalAutoSubmitIfExpired(reg, attempt, cfg, nowMs) {
  if (attempt?.started_at && !attempt.submitted_at && finalSecondsLeft(attempt.started_at, nowMs) <= 0) {
    const score = scoreFinal(cfg, attempt.answers_json || {});
    await must(
      db().from('intern_final_assessment').update({ submitted_at: new Date(nowMs).toISOString(), score, total_questions: cfg.questions.length, auto_submitted: true }).eq('registration_id', reg.id).is('submitted_at', null),
      'final auto-submit'
    );
    return { ...attempt, submitted_at: new Date(nowMs).toISOString(), score, total_questions: cfg.questions.length, auto_submitted: true };
  }
  return attempt;
}

async function internFinal(caller, body, method, nowMs) {
  const reg = await myIntern(caller);
  const progress = programProgress(reg.reg_date, istDate(nowMs));
  if (progress.days_elapsed < progress.total_days) {
    return fail(403, `The final assessment opens after ${progress.total_days} working days (currently day ${progress.days_elapsed}).`, { eligible: false });
  }
  const cfg = await loadAssessmentConfig('final_assessment');
  let attempt = await must(db().from('intern_final_assessment').select('*').eq('registration_id', reg.id).maybeSingle(), 'final');
  attempt = await finalAutoSubmitIfExpired(reg, attempt, cfg, nowMs);
  const view = (a) => ({
    eligible: true,
    duration_seconds: ASSESSMENT_DURATION_SECONDS,
    started_at: a?.started_at || null,
    submitted_at: a?.submitted_at || null,
    score: a?.submitted_at ? a.score : null,
    total_questions: a?.total_questions || cfg.questions.length,
    auto_submitted: Boolean(a?.auto_submitted),
    seconds_left: a?.started_at && !a?.submitted_at ? finalSecondsLeft(a.started_at, nowMs) : null,
    questions: a?.started_at && !a?.submitted_at ? publicFinalQuestions(cfg) : [],
    answers: a?.started_at && !a?.submitted_at ? a.answers_json || {} : {},
  });
  if (method === 'GET') return ok(view(attempt));

  const action = String(body.action || '');
  if (attempt?.submitted_at) return fail(409, 'The final assessment has already been submitted.', view(attempt));
  if (action === 'start') {
    if (!attempt) {
      const { error } = await db().from('intern_final_assessment').insert({ registration_id: reg.id, started_at: new Date(nowMs).toISOString(), total_questions: cfg.questions.length });
      if (error && error.code !== '23505') return fail(500, error.message);
    } else if (!attempt.started_at) {
      await must(db().from('intern_final_assessment').update({ started_at: new Date(nowMs).toISOString() }).eq('registration_id', reg.id), 'final start');
    }
    attempt = await must(db().from('intern_final_assessment').select('*').eq('registration_id', reg.id).maybeSingle(), 'final');
    return ok(view(attempt));
  }
  if (action === 'save' || action === 'submit') {
    const answers = cleanFinalAnswers(cfg, body.answers || {});
    if (!attempt) {
      const { error } = await db().from('intern_final_assessment').insert({ registration_id: reg.id, started_at: new Date(nowMs).toISOString(), answers_json: answers, total_questions: cfg.questions.length });
      if (error) return fail(500, error.message);
      attempt = { started_at: new Date(nowMs).toISOString() };
    } else {
      await must(db().from('intern_final_assessment').update({ answers_json: answers }).eq('registration_id', reg.id).is('submitted_at', null), 'final save');
    }
    if (action === 'save') return ok({ saved: true, seconds_left: finalSecondsLeft(attempt.started_at, nowMs) });
    const expired = finalSecondsLeft(attempt.started_at, nowMs) <= 0;
    const score = scoreFinal(cfg, answers);
    await must(
      db().from('intern_final_assessment').update({ submitted_at: new Date(nowMs).toISOString(), score, total_questions: cfg.questions.length, auto_submitted: expired }).eq('registration_id', reg.id).is('submitted_at', null),
      'final submit'
    );
    attempt = await must(db().from('intern_final_assessment').select('*').eq('registration_id', reg.id).maybeSingle(), 'final');
    return ok({ message: 'Final assessment submitted.', ...view(attempt) });
  }
  return fail(400, 'Unknown final assessment action.');
}

async function internFeedbackSubmit(caller, body) {
  const reg = await myIntern(caller);
  const formId = int(body.form_id);
  const form = await must(db().from('intern_feedback_forms').select('id, questions_json').eq('id', formId).eq('is_published', true).maybeSingle(), 'form');
  if (!form) return fail(404, 'This feedback form is closed.');
  const dup = await must(db().from('intern_feedback_submissions').select('id').eq('form_id', formId).eq('registration_id', reg.id).maybeSingle(), 'dup');
  if (dup) return fail(409, 'You have already submitted this feedback.');
  const checked = validateFeedbackAnswers(form.questions_json || [], body.answers || {});
  if (checked.error === 'required') return fail(400, `Please answer the required question: ${checked.question || ''}`.trim());
  if (checked.error) return fail(400, `Invalid answer for: ${checked.question || 'a question'}`);
  const { error } = await db().from('intern_feedback_submissions').insert({ form_id: formId, registration_id: reg.id, answers_json: checked.answers });
  if (error) return error.code === '23505' ? fail(409, 'You have already submitted this feedback.') : fail(500, error.message);
  return ok({ message: 'Thank you! Your feedback has been submitted.' });
}

async function logAttendance(registrationId, date, action, location, reason, actorId, at) {
  await must(
    db().from('intern_self_attendance_log').insert({ registration_id: registrationId, attendance_date: date, logged_at: at, action, location: location || null, reason: reason || null, actor_id: actorId || null }),
    'attendance log'
  );
}

async function internAttendance(caller, body, nowMs) {
  const reg = await myIntern(caller);
  const action = String(body.action || '');
  if (!['start', 'end', 'switch_out_of_office', 'switch_in_office'].includes(action)) return fail(400, 'Invalid action');
  const today = istDate(nowMs);
  const nowIso = new Date(nowMs).toISOString();
  const lat = body.lat === '' || body.lat == null ? NaN : Number(body.lat);
  const lng = body.lng === '' || body.lng == null ? NaN : Number(body.lng);
  let location = String(body.location || '').trim().slice(0, 255);
  let reason = String(body.reason || '').trim().slice(0, 2000);
  const locations = await must(db().from('office_locations').select('location_name, latitude, longitude, geofence_radius, is_active'), 'locations');
  const existing = await must(db().from('intern_self_attendance').select('*').eq('registration_id', reg.id).eq('attendance_date', today).maybeSingle(), 'today');

  if (action === 'start') {
    const win = internAttendanceWindow(reg.college);
    const mins = istMinutes(nowMs);
    if (mins < win.open_minutes) return fail(400, `Attendance marking opens at ${win.open_display}.`);
    if (mins > win.close_minutes) return fail(400, `You failed to mark attendance before ${win.close_display}. You have been marked Absent for today.`);
    if (existing) return fail(409, 'You have already marked your start for today.');
    const startType = norm(body.start_type);
    if (!['in_office', 'out_of_office', 'leave'].includes(startType)) return fail(400, 'Please select In Office, Out of Office, or Leave.');
    if (startType === 'in_office') reason = '';
    if (startType === 'leave') {
      location = '';
      reason = '';
    }
    if (startType === 'in_office' && !location) return fail(400, 'Please select a location for In Office.');
    if (startType === 'in_office') {
      const gf = verifyGeofence({ action, startType, locationName: location, lat, lng, locations });
      if (!gf.allowed) return fail(400, gf.error);
    }
    if (startType === 'out_of_office' && !location) return fail(400, 'Location is required when marking Out of Office.');
    if (startType === 'out_of_office' && !reason) return fail(400, 'Reason is required when marking Out of Office.');
    const { error } = await db().from('intern_self_attendance').insert({ registration_id: reg.id, attendance_date: today, start_type: startType, start_ts: nowIso, location, reason });
    if (error) return error.code === '23505' ? fail(409, 'You have already marked your start for today.') : fail(500, 'Failed to save attendance.');
    await logAttendance(reg.id, today, startType === 'in_office' ? 'start_in_office' : startType === 'leave' ? 'start_leave' : 'start_out_of_office', location, reason, caller.user.id, nowIso);
    return ok({ message: startType === 'in_office' ? 'You are marked In Office.' : startType === 'leave' ? 'Leave recorded.' : 'Out of Office recorded.', start_ts: nowIso, start_type: startType });
  }
  if (action === 'switch_out_of_office') {
    if (!location) return fail(400, 'Location is required.');
    if (!reason) return fail(400, 'Reason is required when marking Out of Office.');
    if (!existing || existing.end_ts || existing.start_type !== 'in_office') return fail(409, 'Could not update. You may have already ended the day or are already Out of Office.');
    await must(db().from('intern_self_attendance').update({ start_type: 'out_of_office', start_ts: nowIso, location, reason, updated_at: nowIso }).eq('id', existing.id), 'switch');
    await logAttendance(reg.id, today, 'switch_out_of_office', location, reason, caller.user.id, nowIso);
    return ok({ message: 'You are now marked Out of Office.', start_ts: nowIso });
  }
  if (action === 'switch_in_office') {
    if (!location) return fail(400, 'Please select or enter a location for In Office.');
    const gf = verifyGeofence({ action, startType: 'in_office', locationName: location, lat, lng, locations });
    if (!gf.allowed) return fail(400, gf.error);
    if (!existing || existing.end_ts || existing.start_type !== 'out_of_office') return fail(409, 'Could not update. You may have already ended the day or are already In Office.');
    await must(db().from('intern_self_attendance').update({ start_type: 'in_office', start_ts: nowIso, location, reason: '', updated_at: nowIso }).eq('id', existing.id), 'switch');
    await logAttendance(reg.id, today, 'switch_in_office', location, '', caller.user.id, nowIso);
    return ok({ message: 'You are now marked In Office.', start_ts: nowIso });
  }
  if (!existing) return fail(400, 'Please mark your start of day before marking End of Day.');
  if (existing.end_ts) return fail(409, 'You have already marked End of Day for today.');
  await must(db().from('intern_self_attendance').update({ end_ts: nowIso, updated_at: nowIso }).eq('id', existing.id).is('end_ts', null), 'end of day');
  await logAttendance(reg.id, today, 'end_of_day', null, null, caller.user.id, nowIso);
  return ok({ message: 'End of Day recorded.', end_ts: nowIso });
}

async function internAttendanceHistory(caller) {
  const reg = await myIntern(caller);
  const rows = await must(db().from('intern_self_attendance').select('attendance_date, start_type, start_ts, location, reason, end_ts').eq('registration_id', reg.id).order('attendance_date', { ascending: false }).limit(120), 'history');
  return ok({ rows: rows || [] });
}

async function internCertificate(caller, query, nowMs) {
  let reg;
  if (isIntern(caller)) reg = await myIntern(caller);
  else {
    reg = await loadIntern(query.registration_id);
    if (!(await canViewIntern(caller, reg))) return fail(403, 'You cannot view this certificate.');
  }
  if (!reg.certificate_issued && !isStaff(caller)) return fail(403, 'Your certificate will be available here once it has been issued.');
  const { data } = await certificateData(reg, istDate(nowMs));
  return ok({ issued: Boolean(reg.certificate_issued), data, html: renderCertificatePrintHtml(data) });
}

const PROFILE_FIELDS = ['full_name', 'phone', 'dob', 'gender', 'address', 'college', 'course_type', 'degree_year', 'state', 'postal_code', 'blood_group'];

async function internProfileUpdate(caller, body) {
  const reg = await myIntern(caller);
  const update = {};
  for (const k of PROFILE_FIELDS) {
    if (body[k] === undefined) continue;
    const v = String(body[k] ?? '').trim();
    if (k === 'full_name' && !v) return fail(400, 'Full name is required.');
    if (k === 'dob' && v && !isYmd(v)) return fail(400, 'Enter a valid date of birth.');
    update[k] = v ? v.slice(0, 500) : null;
  }
  if (!Object.keys(update).length) return fail(400, 'Nothing to update.');
  update.updated_at = new Date().toISOString();
  await must(db().from('registrations').update(update).eq('id', reg.id), 'profile');
  if (update.full_name) await must(db().from('profiles').update({ full_name: update.full_name }).eq('id', caller.user.id), 'profile name');
  return ok({ message: 'Profile updated successfully.' });
}

async function internNocUpload(caller, body) {
  const reg = await myIntern(caller);
  const up = decodeUpload(body.file_base64, NOC_MAX_BYTES);
  if (up.error) return fail(400, `NOC: ${up.error}`);
  const type = sniffType(up.buf);
  if (!['image/jpeg', 'application/pdf'].includes(type)) return fail(400, 'NOC must be a JPG image or a PDF.');
  const path = await uploadDocument(`interns/${reg.id}/noc.${type === 'application/pdf' ? 'pdf' : 'jpg'}`, up.buf, type);
  await must(db().from('registrations').update({ noc_path: path, updated_at: new Date().toISOString() }).eq('id', reg.id), 'noc path');
  return ok({ message: 'NOC uploaded.', noc_url: await signedUrl(path) });
}

// ---------------------------------------------------------------------------------------------------------
// Coordinator hub (legacy internship_coordinator.php)
// ---------------------------------------------------------------------------------------------------------
async function cohortStats(interns, today) {
  const ids = interns.map((i) => i.id);
  if (!ids.length) return { rows: [] };
  const [att, pre, fin, weekly, spec, assignments, starts, holidays] = await Promise.all([
    must(db().from('intern_self_attendance').select('registration_id, attendance_date, start_type').in('registration_id', ids), 'att'),
    must(db().from('intern_pre_evaluation').select('id, registration_id, total_marks, submitted_at').in('registration_id', ids), 'pre'),
    must(db().from('intern_final_assessment').select('registration_id, score, total_questions, submitted_at, started_at').in('registration_id', ids), 'final'),
    must(db().from('intern_weekly_evaluations').select('id, registration_id, eval_type, week_number, final_score, eval_date, mentor_name').in('registration_id', ids), 'weekly'),
    must(db().from('specialist_intern_assessments').select('registration_id, assessment_type, basis, created_at, completed_at').in('registration_id', ids), 'spec'),
    must(db().from('intern_mentor_assignments').select('*').in('registration_id', ids), 'assignments'),
    batchStartMap(interns.map((i) => i.batch_code)),
    holidaysForBatches(interns.map((i) => i.batch_number)),
  ]);
  const by = (rows) => rows.reduce((m, r) => ((m[r.registration_id] ||= []).push(r), m), {});
  const attBy = by(att || []);
  const weeklyBy = by(weekly || []);
  const specBy = by(spec || []);
  const preBy = Object.fromEntries((pre || []).map((r) => [r.registration_id, r]));
  const finBy = Object.fromEntries((fin || []).map((r) => [r.registration_id, r]));
  const asgBy = Object.fromEntries((assignments || []).map((r) => [r.registration_id, r]));
  const rows = interns.map((i) => {
    const progress = programProgress(i.reg_date, today);
    const start = programStartDate(i.batch_code, i.reg_date, starts);
    const days = new Set((attBy[i.id] || []).filter((a) => a.start_type !== 'leave').map((a) => String(a.attendance_date)));
    const f = finBy[i.id];
    return {
      id: i.id,
      full_name: i.full_name,
      email: i.email,
      phone: i.phone,
      college: i.college,
      coord_name: i.coord_name,
      coord_email: i.coord_email,
      reg_date: i.reg_date,
      batch_code: i.batch_code,
      batch_number: i.batch_number,
      athlete_uid: i.athlete_uid,
      certificate_issued: Boolean(i.certificate_issued),
      certificate_issued_at: i.certificate_issued_at,
      photo_verified: i.photo_verified,
      noc_verified: i.noc_verified,
      noc_brought: i.noc_brought,
      pre_paid: i.pre_paid,
      amount_paid: i.amount_paid,
      payment_bank: i.payment_bank,
      payment_mode: i.payment_mode,
      utr_no: i.utr_no,
      days_present: days.size,
      progress,
      eligible: progress.days_elapsed >= progress.total_days,
      week: currentInternWeek(start, today, holidays[i.batch_number] || []),
      program_start: start,
      pre_evaluation: preBy[i.id] ? { id: preBy[i.id].id, total_marks: preBy[i.id].total_marks, submitted_at: preBy[i.id].submitted_at } : null,
      final_assessment: f?.submitted_at ? { score: f.score, total_questions: f.total_questions, submitted_at: f.submitted_at } : f?.started_at ? { in_progress: true } : null,
      weekly: (weeklyBy[i.id] || []).map((w) => ({ id: w.id, eval_type: w.eval_type, weekly: EVAL_TYPE_TO_WEEKLY[w.eval_type], week_number: w.week_number, final_score: w.final_score, eval_date: w.eval_date, mentor_name: w.mentor_name })),
      specialist_assessments: specBy[i.id] || [],
      mentors: [1, 2, 3, 4].map((w) => asgBy[i.id]?.[`week_${w}_mentor_id`] || null),
    };
  });
  return { rows };
}

async function hubHandler(caller, query, nowMs) {
  const today = istDate(nowMs);
  const defaultMonth = activeBatchMonth(today);
  const month = resolveCohortMonth(query.month, defaultMonth);
  const interns = await loadInternsForMonth(month);
  const [{ rows }, mentors, directory, mgmt, settings, colleges, rotationState, rotationLog] = await Promise.all([
    cohortStats(interns, today),
    activeMentors(),
    mentorDirectory(),
    mentorManagementEnabled(),
    certificateSettings(),
    must(db().from('internship_colleges').select('*').order('college_name'), 'colleges'),
    must(db().from('mentor_rotation_state').select('*').eq('id', 1).maybeSingle(), 'rotation'),
    must(db().from('mentor_rotation_log').select('*').order('logged_at', { ascending: false }).limit(50), 'rotation log'),
  ]);
  const holidayRows = await must(db().from('internship_holidays').select('batch_number, holiday_date').in('batch_number', [...new Set(interns.map((i) => i.batch_number).filter(Boolean))].length ? [...new Set(interns.map((i) => i.batch_number).filter(Boolean))] : [-1]), 'holidays');
  const batches = {};
  for (const i of interns) {
    if (!i.batch_number) continue;
    const b = (batches[i.batch_number] ||= { batch_number: i.batch_number, period_start: i.reg_date, count: 0 });
    b.count += 1;
    if (String(i.reg_date) < String(b.period_start)) b.period_start = i.reg_date;
  }
  for (const b of Object.values(batches)) {
    b.window_end = new Date(Date.parse(`${b.period_start}T00:00:00Z`) + 23 * 86400000).toISOString().slice(0, 10);
    b.holidays = (holidayRows || []).filter((h) => h.batch_number === b.batch_number).map((h) => String(h.holiday_date).slice(0, 10)).sort();
  }
  const names = await mentorNames(rows.flatMap((r) => r.mentors));
  return ok({
    today,
    month,
    default_month: defaultMonth,
    is_future_month: isFutureCohortMonth(month, today),
    batch_slug: batchSlugForMonth(month),
    active: rows.filter((r) => !r.certificate_issued),
    past: rows.filter((r) => r.certificate_issued),
    mentor_names: names,
    active_mentors: mentors,
    mentor_directory: directory.map(({ id, name, departments }) => ({ id, name, departments })),
    mentor_management_enabled: mgmt,
    certificate_settings: settings,
    colleges: colleges || [],
    batches: Object.values(batches).sort((a, b) => a.batch_number - b.batch_number),
    rotation: { pointer_user_id: rotationState?.pointer_user_id || null, pointer_name: rotationState?.pointer_user_id ? (await mentorNames([rotationState.pointer_user_id]))[rotationState.pointer_user_id] : null, log: rotationLog || [] },
    can_manage_settings: IT_SA.includes(caller.role),
    can_administer: await isInternshipAdmin(caller),
  });
}

/** Legacy ajax_save_bulk_mentors.php: each non-empty mentor must hold the mentor permission. */
async function saveMentorsHandler(caller, body) {
  const rows = Array.isArray(body.rows) ? body.rows : [];
  if (!rows.length) return fail(400, 'No mentor schedules to save.');
  const directory = await mentorDirectory();
  const valid = new Set(directory.map((m) => m.id));
  const nowIso = new Date().toISOString();
  const upserts = [];
  for (const r of rows) {
    const regId = int(r.registration_id);
    const reg = await loadIntern(regId);
    if (!reg) return fail(400, `Registration ${regId} is not an intern.`);
    const rec = { registration_id: regId, updated_at: nowIso, updated_by: caller.user.id };
    for (let w = 1; w <= 4; w += 1) {
      const id = r[`week_${w}_mentor_id`] || null;
      if (id && !valid.has(id)) return fail(400, `Week ${w} mentor for ${reg.full_name} does not have the mentor permission.`);
      rec[`week_${w}_mentor_id`] = id;
    }
    upserts.push(rec);
  }
  await must(db().from('intern_mentor_assignments').upsert(upserts, { onConflict: 'registration_id' }), 'mentor save');
  return ok({ message: `Saved mentor schedule for ${upserts.length} intern(s).`, saved: upserts.length });
}

async function importMentorsHandler(caller, body, nowMs) {
  const name = String(body.file_name || '').toLowerCase();
  const ext = name.split('.').pop();
  if (!['xlsx', 'csv'].includes(ext)) return fail(400, 'Only .xlsx or .csv files are supported.');
  const up = decodeUpload(body.content_base64, IMPORT_MAX_BYTES);
  if (up.error) return fail(400, up.error);
  let rows;
  try {
    rows = ext === 'xlsx' ? readXlsxRows(up.buf) : parseCsv(up.buf.toString('utf8'));
  } catch (err) {
    return fail(400, `Failed to read the file: ${err.message}`);
  }
  const month = resolveCohortMonth(body.month, activeBatchMonth(istDate(nowMs)));
  const interns = (await loadInternsForMonth(month)).filter((i) => !i.certificate_issued).map((i) => ({ id: i.id, name: i.full_name, college: i.college || '' }));
  const preview = buildMentorImportPreview(rows, interns, await mentorDirectory());
  return preview.ok ? ok({ ...preview, month }) : fail(400, preview.message);
}

async function mentorManagementHandler(caller, body) {
  if (!IT_SA.includes(caller.role)) return fail(403, 'Only IT Support or Super Admin can change mentor management.');
  await saveSetting(SETTING_KEYS.mentorMgmt, bool(body.enabled) ? 1 : 0);
  return ok({ message: `Mentor management ${bool(body.enabled) ? 'enabled' : 'disabled'}.` });
}

/** Legacy admin_mentor_rotation.php (Super Admin; IT included as in the rest of the IT console). */
async function rotationHandler(caller, body) {
  if (!IT_SA.includes(caller.role)) return fail(403, 'Only IT Support or Super Admin can manage the mentor rotation.');
  const mentors = await activeMentors();
  const state = await must(db().from('mentor_rotation_state').select('*').eq('id', 1).maybeSingle(), 'rotation');
  if (body.action === 'rebuild') {
    if (!mentors.length) return fail(400, 'Cannot rebuild: no active mentors');
    const actions = [];
    if (!mentors.some((m) => m.id === state?.pointer_user_id)) {
      actions.push('Pointer mentor is no longer active. Moving to first active mentor.');
      await must(db().from('mentor_rotation_state').update({ pointer_user_id: mentors[0].id, updated_at: new Date().toISOString() }).eq('id', 1), 'rotation');
    } else actions.push('Pointer mentor is still active. No adjustment needed.');
    actions.push(`Active mentor count: ${mentors.length}`);
    return ok({ message: 'Rotation state rebuilt successfully', actions });
  }
  if (body.action === 'reset') {
    const target = body.mentor_id || null;
    if (target && !mentors.some((m) => m.id === target)) return fail(400, 'Choose an active mentor.');
    await must(db().from('mentor_rotation_state').update({ pointer_user_id: target, updated_at: new Date().toISOString() }).eq('id', 1), 'rotation');
    return ok({ message: target ? 'Rotation pointer reset.' : 'Rotation pointer cleared; the next intern goes to the first active mentor.' });
  }
  return fail(400, 'Unknown rotation action.');
}

async function certificateSettingsHandler(caller, body) {
  const programs = (Array.isArray(body.program_options) ? body.program_options : String(body.program_options || '').split(/\r?\n/))
    .map((p) => String(p).trim())
    .filter(Boolean);
  const general = {
    coordinator_name: String(body.general?.coordinator_name || '').trim(),
    director_name: String(body.general?.director_name || '').trim(),
  };
  const texts = Object.fromEntries(Object.keys(CERT_TEXT_DEFAULTS).map((k) => [k, String(body.texts?.[k] ?? '').trim()]));
  await saveSetting(SETTING_KEYS.programs, programs.length ? programs : CERT_PROGRAM_DEFAULTS);
  await saveSetting(SETTING_KEYS.general, general);
  await saveSetting(SETTING_KEYS.texts, texts);
  return ok({ message: 'Certificate settings saved.', certificate_settings: await certificateSettings() });
}

async function certificateDraftHandler(caller, query, nowMs) {
  const reg = await loadIntern(query.registration_id);
  if (!reg) return fail(404, 'Intern not found');
  const today = istDate(nowMs);
  const { settings, data } = await certificateData(reg, today);
  const progress = programProgress(reg.reg_date, today);
  return ok({ data, settings, progress, eligible: progress.days_elapsed >= progress.total_days, issued: Boolean(reg.certificate_issued), email: reg.email });
}

/**
 * action 'save'  – store the edited certificate fields (legacy internship_cert_upsert_saved)
 * action 'issue' – legacy issue_certificate.php: mark issued (no e-mail)
 * action 'send'  – legacy api_internship_certificate_send.php: e-mail the certificate, then mark issued
 */
async function certificateActionHandler(caller, body, nowMs) {
  const reg = await loadIntern(body.registration_id);
  if (!reg) return fail(404, 'Intern record not found');
  const today = istDate(nowMs);
  const action = String(body.action || 'save');
  const progress = programProgress(reg.reg_date, today);
  if (action !== 'save' && progress.days_elapsed < progress.total_days) {
    return fail(400, `Certificate can be issued only after 24 working days, excluding Sundays (currently ${progress.days_elapsed} of 24).`);
  }
  if (action !== 'save' && reg.certificate_issued) return fail(409, 'Certificate was already issued for this intern.');
  const { settings, data } = await certificateData(reg, today);
  const edits = body.data || {};
  for (const k of ['full_name', 'date_from', 'date_to', 'issued_on', 'coordinator_name', 'director_name']) {
    const v = String(edits[k] ?? '').trim();
    if (v) data[k] = v.slice(0, 255);
  }
  for (const k of MILESTONE_KEYS) if (k in edits) data[k] = bool(edits[k]);
  if ('program_title' in edits) {
    const pt = String(edits.program_title || '').trim();
    data.program_title = settings.program_options.includes(pt) ? pt : settings.program_options[0];
  }
  const saved = { registration_id: reg.id, updated_at: new Date().toISOString() };
  for (const k of ['full_name', 'date_from', 'date_to', 'issued_on', 'coordinator_name', 'director_name', 'program_title', ...MILESTONE_KEYS]) saved[k] = data[k];
  await must(db().from('internship_certificate_saved').upsert(saved, { onConflict: 'registration_id' }), 'certificate save');
  if (action === 'save') return ok({ message: 'Certificate details saved.', data });

  if (action === 'send') {
    if (!isValidEmail(reg.email)) return fail(400, 'Could not send email. Check the intern has a valid email address.');
    const sent = await sendMail({
      to: reg.email,
      subject: 'Your Internship Completion Certificate – Sports Science Engine',
      html: renderCertificateEmailHtml(data),
      attachments: [{ filename: `Internship-Certificate-${String(data.full_name || 'certificate').replace(/[^A-Za-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'Internship-Certificate'}.html`, content: renderCertificatePrintHtml(data), contentType: 'text/html' }],
    });
    if (!sent.sent) return fail(502, `Could not send email. ${mailReasonText(sent.reason)}`, { mail: sent });
  }
  await must(db().from('registrations').update({ certificate_issued: true, certificate_issued_at: new Date(nowMs).toISOString() }).eq('id', reg.id).eq('certificate_issued', false), 'issue');
  return ok({ message: action === 'send' ? `Internship certificate emailed to ${reg.email}.` : 'Certificate issued.', data });
}

async function batchStartHandler(caller, body, nowMs) {
  const code = String(body.batch_code || '').trim();
  if (!/^\d{3}\/\d{2}\/\d{2}$/.test(code)) return fail(400, 'Invalid batch code.');
  const startDate = isYmd(String(body.start_date || '')) ? String(body.start_date) : istDate(nowMs);
  await must(db().from('batch_start_dates').upsert({ batch_code: code, start_date: startDate, created_by: caller.user.id }, { onConflict: 'batch_code' }), 'batch start');
  return ok({ message: `Batch ${code} started on ${formatLongDate(startDate)}.` });
}

async function batchLinkHandler(caller, query, nowMs) {
  const month = resolveCohortMonth(query.month, activeBatchMonth(istDate(nowMs)));
  const slug = batchSlugForMonth(month);
  const rows = await must(db().from('registrations').select('id, batch_code, category, certificate_issued').like('batch_code', `___/${slug}`), 'batch link');
  const counts = {};
  for (const r of rows || []) {
    if (!isInternCategory(r.category) || r.certificate_issued || String(r.batch_code).length !== 9) continue;
    counts[r.batch_code] = (counts[r.batch_code] || 0) + 1;
  }
  const starts = await batchStartMap(Object.keys(counts));
  return ok({
    month,
    slug,
    capacity: 50,
    batches: Object.keys(counts).sort().map((code) => ({ batch_code: code, count: counts[code], start_date: starts[code] || null })),
  });
}

/** Legacy save: replaces the batch's holidays with the dates inside its 24-day window (Sundays excluded). */
async function holidaysHandler(caller, body) {
  const batchNumber = int(body.batch_number);
  if (batchNumber <= 0) return fail(400, 'Choose a batch.');
  const regs = await must(db().from('registrations').select('reg_date, category').eq('batch_number', batchNumber), 'batch');
  const dates = (regs || []).filter((r) => isInternCategory(r.category)).map((r) => String(r.reg_date).slice(0, 10)).sort();
  if (!dates.length) return fail(404, 'No interns in this batch.');
  const keep = filterBatchHolidays(Array.isArray(body.dates) ? body.dates : [], dates[0]);
  await must(db().from('internship_holidays').delete().eq('batch_number', batchNumber), 'holidays clear');
  if (keep.length) await must(db().from('internship_holidays').insert(keep.map((d) => ({ batch_number: batchNumber, holiday_date: d }))), 'holidays insert');
  const dropped = (body.dates || []).length - keep.length;
  return ok({ message: `Saved ${keep.length} holiday(s) for batch ${batchNumber}.${dropped > 0 ? ` ${dropped} date(s) outside the batch window or on Sundays were ignored.` : ''}`, dates: keep });
}

async function collegesAdminHandler(caller, body) {
  const action = String(body.action || 'save');
  if (action === 'delete') {
    await must(db().from('internship_colleges').delete().eq('id', int(body.id)), 'college delete');
    return ok({ message: 'College removed.' });
  }
  const name = String(body.college_name || '').trim();
  if (!name) return fail(400, 'College name is required.');
  const email = String(body.coordinator_email || '').trim();
  if (email && !isValidEmail(email)) return fail(400, 'Enter a valid coordinator e-mail.');
  const rec = {
    college_name: name.slice(0, 255),
    coordinator_name: String(body.coordinator_name || '').trim().slice(0, 255),
    coordinator_phone: String(body.coordinator_phone || '').trim().slice(0, 20),
    coordinator_email: email.slice(0, 255),
    updated_at: new Date().toISOString(),
  };
  const id = int(body.id);
  const { error } = id > 0 ? await db().from('internship_colleges').update(rec).eq('id', id) : await db().from('internship_colleges').insert(rec);
  if (error) return error.code === '23505' ? fail(409, 'A college with this name already exists.') : fail(500, error.message);
  return ok({ message: id > 0 ? 'College updated.' : 'College added.' });
}

async function assessmentConfigGet() {
  const [pre, fin, weekly] = await Promise.all([
    loadAssessmentConfig('pre_evaluation'),
    loadAssessmentConfig('final_assessment'),
    loadAssessmentConfig('weekly_assessments'),
  ]);
  return ok({
    pre_evaluation: { rows: preEvaluationToRows(pre), subjective: pre.subjective || {} },
    final_assessment: { rows: cleanFinalRows(fin.questions) },
    weekly_assessments: weekly,
  });
}

/** Legacy coordinator edits: pre-evaluation exactly 20 MCQs; final at least 1; weekly labels / titles only. */
async function assessmentConfigSave(caller, body) {
  const type = String(body.type || '');
  let payload;
  if (type === 'pre_evaluation') {
    payload = preEvaluationFromRows(body.rows, body.subjective_21, body.subjective_22);
    if (Object.keys(payload.correct).length !== PRE_EVAL_QUESTION_COUNT) return fail(400, `Pre-evaluation must have exactly ${PRE_EVAL_QUESTION_COUNT} questions (currently ${Object.keys(payload.correct).length}).`);
  } else if (type === 'final_assessment') {
    const rows = cleanFinalRows(body.rows);
    if (!rows.length) return fail(400, 'Final assessment needs at least one question.');
    payload = { questions: rows };
  } else if (type === 'weekly_assessments') {
    payload = normalizeWeeklyConfig(body.weekly, DEFAULTS.weekly_assessments);
  } else return fail(400, 'Unknown assessment type.');
  await must(db().from('internship_assessment_config').upsert({ assessment_type: type, payload_json: payload, updated_by: caller.user.id, updated_at: new Date().toISOString() }, { onConflict: 'assessment_type' }), 'config save');
  return ok({ message: 'Assessment configuration saved.' });
}

/** Legacy get_intern_coordinator_assessment_detail.php (+ coach / specialist detail views). */
async function assessmentDetailHandler(caller, query) {
  const reg = await loadIntern(query.registration_id);
  if (!(await canViewIntern(caller, reg))) return fail(403, 'You cannot view this intern.');
  const type = String(query.type || '');
  if (type === 'pre') {
    const row = await must(db().from('intern_pre_evaluation').select('*').eq('registration_id', reg.id).maybeSingle(), 'pre');
    if (!row) return fail(404, 'Pre-evaluation not submitted.');
    const cfg = await loadAssessmentConfig('pre_evaluation');
    const correct = cfg.correct || {};
    const breakdown = preEvaluationBreakdown(cfg, row).map((b) => (isStaff(caller) ? { ...b, correct_option: correct[String(b.number)] || null } : b));
    return ok({ intern: { id: reg.id, full_name: reg.full_name }, total_marks: row.total_marks, out_of: PRE_EVAL_QUESTION_COUNT, submitted_at: row.submitted_at, auto_submitted: row.auto_submitted, breakdown, subjective: cfg.subjective, q21_text: row.q21_text, q22_text: row.q22_text });
  }
  if (type === 'final') {
    const row = await must(db().from('intern_final_assessment').select('*').eq('registration_id', reg.id).maybeSingle(), 'final');
    if (!row?.submitted_at) return fail(404, 'Final assessment not submitted.');
    const cfg = await loadAssessmentConfig('final_assessment');
    const items = cfg.questions.map((q, i) => {
      const given = row.answers_json?.[`q${i + 1}`] || null;
      const right = String(q.answer || 'A').toUpperCase();
      return { number: i + 1, section: q.section, question: q.question, given, given_text: given ? q[given] : '', correct: given === right, ...(isStaff(caller) ? { correct_option: right } : {}) };
    });
    return ok({ intern: { id: reg.id, full_name: reg.full_name }, score: row.score, total_questions: row.total_questions, submitted_at: row.submitted_at, auto_submitted: row.auto_submitted, items });
  }
  if (type === 'weekly') {
    const row = await must(db().from('intern_weekly_evaluations').select('*').eq('registration_id', reg.id).eq('id', int(query.id)).maybeSingle(), 'weekly');
    if (!row) return fail(404, 'Weekly evaluation not found.');
    const rubric = (await loadAssessmentConfig('weekly_assessments'))[EVAL_TYPE_TO_WEEKLY[row.eval_type]];
    return ok({ intern: { id: reg.id, full_name: reg.full_name }, evaluation: row, rubric, comment_fields: WEEKLY_COMMENT_FIELDS[row.eval_type] });
  }
  return fail(400, 'Unknown assessment type.');
}

/** Legacy update_intern_record.php (verification / payment flags). */
async function internRecordHandler(caller, body) {
  const reg = await loadIntern(body.registration_id);
  if (!reg) return fail(404, 'Invalid ID');
  const update = {
    photo_verified: bool(body.photo_verified),
    noc_verified: bool(body.noc_verified),
    pre_paid: bool(body.pre_paid),
    amount_paid: String(body.amount_paid ?? '').trim() || null,
    payment_bank: String(body.payment_bank ?? '').trim().slice(0, 100) || null,
    updated_at: new Date().toISOString(),
  };
  await must(db().from('registrations').update(update).eq('id', reg.id), 'intern record');
  return ok({ message: 'Intern record updated.' });
}

async function internLoginProfile(registrationId) {
  return must(db().from('profiles').select('id, username, is_active, email').eq('registration_id', registrationId).in('role', INTERN_ROLES).maybeSingle(), 'intern login');
}

/**
 * action 'toggle'          legacy it_intern_toggle_active.php: IT / SA / Admin / Director, certificate-issued interns only
 * action 'set-active'      legacy set_intern_active.php: SA / Director / Admin / specialist-equivalent
 * action 'reset-password'  legacy it_reset_intern_password.php: IT console; creates the login when missing
 */
async function internLoginHandler(caller, body) {
  const reg = await loadIntern(body.registration_id);
  if (!reg) return fail(404, 'Intern not found');
  const action = String(body.action || '');
  const login = await internLoginProfile(reg.id);
  if (action === 'reset-password') {
    if (!IT_SA.includes(caller.role)) return fail(403, 'Only IT Support or Super Admin can reset intern passwords.');
    const password = crypto.randomBytes(4).toString('hex');
    if (!login) {
      const created = await createInternLogin(reg);
      return ok({ message: `Intern login created: ${created.username}`, username: created.username, password: created.password });
    }
    const { error } = await db().auth.admin.updateUserById(login.id, { password });
    if (error) return fail(500, error.message);
    await db().from('profile_credentials').upsert({ user_id: login.id, initial_password: password, updated_at: new Date().toISOString() }, { onConflict: 'user_id' });
    return ok({ message: `Password reset for ${login.username}.`, username: login.username, password });
  }
  if (!login) return fail(404, 'This intern has no login yet.');
  const want = bool(body.active);
  if (action === 'toggle') {
    if (![...IT_SA, 'Admin', 'Director'].includes(caller.role)) return fail(403, 'You cannot change intern logins.');
    if (!reg.certificate_issued) return fail(400, 'Login can be toggled only for interns whose certificate has been issued.');
  } else if (action === 'set-active') {
    if (!(['Super Admin', 'Director', 'Admin'].includes(caller.role) || (await isSpecialistEquivalent(caller)))) return fail(403, 'You cannot change intern logins.');
  } else return fail(400, 'Unknown login action.');
  await must(db().from('profiles').update({ is_active: want, updated_at: new Date().toISOString() }).eq('id', login.id), 'login toggle');
  return ok({ message: `Intern login ${want ? 'activated' : 'deactivated'}.` });
}

/**
 * College / company coordinator login (legacy College / Company login on coord_email). Legacy used one shared
 * password for every coordinator; here each coordinator gets their own login and a random password.
 */
async function collegeLoginHandler(caller, body) {
  const email = norm(body.email);
  if (!isValidEmail(email)) return fail(400, 'Enter the coordinator e-mail used on the intern registrations.');
  const interns = await must(db().from('registrations').select('id, category, coord_name, college').ilike('coord_email', email), 'coordinator interns');
  const mine = (interns || []).filter((r) => isInternCategory(r.category));
  if (!mine.length) return fail(404, 'No intern registration lists this coordinator e-mail.');
  const existing = await must(db().from('profiles').select('id, role, username').ilike('email', email).maybeSingle(), 'existing');
  const password = crypto.randomBytes(6).toString('hex');
  let username = email;
  if (existing) {
    if (existing.role !== 'College Coordinator') return fail(409, `${email} already has a ${existing.role} login.`);
    const { error } = await db().auth.admin.updateUserById(existing.id, { password });
    if (error) return fail(500, error.message);
    await db().from('profiles').update({ is_active: true, updated_at: new Date().toISOString() }).eq('id', existing.id);
    await db().from('profile_credentials').upsert({ user_id: existing.id, initial_password: password, updated_at: new Date().toISOString() }, { onConflict: 'user_id' });
    username = existing.username || email;
  } else {
    const fullName = mine.find((r) => r.coord_name)?.coord_name || mine[0].college || 'College Coordinator';
    const { data, error } = await db().auth.admin.createUser({ email, password, email_confirm: true, user_metadata: { username: email, full_name: fullName, role: 'College Coordinator' } });
    if (error || !data?.user) return fail(500, error?.message || 'Could not create the login.');
    const { error: pe } = await db().from('profiles').upsert({ id: data.user.id, email, username: email, full_name: fullName, role: 'College Coordinator', is_active: true, is_suspended: false, centre_head_permission: false, updated_at: new Date().toISOString() }, { onConflict: 'id' });
    if (pe) {
      await db().auth.admin.deleteUser(data.user.id).catch(() => {});
      return fail(500, pe.message);
    }
    await db().from('profile_credentials').upsert({ user_id: data.user.id, initial_password: password, updated_at: new Date().toISOString() }, { onConflict: 'user_id' });
  }
  const mail = bool(body.send_email)
    ? await sendMail({ to: email, sender: 'info', subject: 'Your College / Company coordinator login - Sports Science Engine', html: buildPortalCredentialsBody({ fullName: mine[0].coord_name || 'Coordinator', roleLabel: 'College / Company', username, password, loginUrl: body.login_url }) })
    : null;
  return ok({ message: existing ? 'Coordinator password reset.' : 'Coordinator login created.', username, password, interns: mine.length, mail });
}

async function documentHandler(caller, query) {
  const reg = await loadIntern(query.registration_id);
  if (!(await canViewIntern(caller, reg))) return fail(403, 'You cannot view this document.');
  const path = query.kind === 'noc' ? reg.noc_path : reg.photo_path;
  if (!path) return fail(404, 'No document on file.');
  return ok({ url: await signedUrl(path) });
}

async function exportHandler(caller, query, nowMs) {
  const month = resolveCohortMonth(query.month, activeBatchMonth(istDate(nowMs)));
  const interns = await loadInternsForMonth(month);
  const type = String(query.type || 'names');
  if (type === 'names') {
    return ok({ filename: `interns-${month}.csv`, csv: toCsv(['Intern Name', 'College', 'Batch', 'Phone', 'Email', 'Registered'], interns.map((i) => [i.full_name, i.college, i.batch_code, i.phone, i.email, i.reg_date])) });
  }
  if (type === 'mentor-schedule') {
    const asg = await must(db().from('intern_mentor_assignments').select('*').in('registration_id', interns.length ? interns.map((i) => i.id) : [-1]), 'assignments');
    const by = Object.fromEntries((asg || []).map((a) => [a.registration_id, a]));
    const names = await mentorNames((asg || []).flatMap((a) => [a.week_1_mentor_id, a.week_2_mentor_id, a.week_3_mentor_id, a.week_4_mentor_id]));
    return ok({ filename: `mentor-schedule-${month}.csv`, csv: toCsv(['Intern Name', 'College', 'Week 1', 'Week 2', 'Week 3', 'Week 4'], interns.map((i) => [i.full_name, i.college, ...[1, 2, 3, 4].map((w) => names[by[i.id]?.[`week_${w}_mentor_id`]] || '')])) });
  }
  if (type === 'attendance') {
    const att = await must(db().from('intern_self_attendance').select('*').in('registration_id', interns.length ? interns.map((i) => i.id) : [-1]).order('attendance_date'), 'attendance');
    const name = Object.fromEntries(interns.map((i) => [i.id, i]));
    const t = (iso) => (iso ? new Date(Date.parse(iso) + 330 * 60000).toISOString().slice(11, 16) : '');
    return ok({ filename: `intern-attendance-${month}.csv`, csv: toCsv(['Date', 'Intern Name', 'College', 'Status', 'Start', 'Location', 'Reason', 'End of Day'], (att || []).map((a) => [a.attendance_date, name[a.registration_id]?.full_name, name[a.registration_id]?.college, a.start_type, t(a.start_ts), a.location, a.reason, t(a.end_ts)])) });
  }
  return fail(400, 'Unknown export.');
}

// ---------------------------------------------------------------------------------------------------------
// Feedback forms (legacy it_joining_form.php feedback tab; responses: intern_feedback_responses.php)
// ---------------------------------------------------------------------------------------------------------
async function feedbackFormsGet() {
  const forms = await must(db().from('intern_feedback_forms').select('*').order('id', { ascending: false }), 'forms');
  const subs = await must(db().from('intern_feedback_submissions').select('form_id'), 'subs');
  const count = (subs || []).reduce((m, s) => ((m[s.form_id] = (m[s.form_id] || 0) + 1), m), {});
  return ok({ forms: (forms || []).map((f) => ({ ...f, submissions: count[f.id] || 0 })) });
}

async function feedbackFormsPost(caller, body) {
  const action = String(body.action || 'save');
  const id = int(body.id);
  if (action === 'publish' || action === 'unpublish') {
    await must(db().from('intern_feedback_forms').update({ is_published: action === 'publish', updated_at: new Date().toISOString() }).eq('id', id), 'publish');
    return ok({ message: action === 'publish' ? 'Form published (other forms unpublished).' : 'Form unpublished.' });
  }
  if (action === 'delete') {
    await must(db().from('intern_feedback_submissions').delete().eq('form_id', id), 'delete submissions');
    await must(db().from('intern_feedback_forms').delete().eq('id', id), 'delete form');
    return ok({ message: 'Form and its submissions deleted.' });
  }
  const title = String(body.title || '').trim();
  const questions = cleanFeedbackQuestions(body.questions);
  if (!title) return fail(400, 'Feedback form title is required.');
  if (!questions.length) return fail(400, 'Add at least one question.');
  const rec = { title: title.slice(0, 255), description: String(body.description || '').trim(), questions_json: questions, updated_at: new Date().toISOString() };
  if (id > 0) {
    await must(db().from('intern_feedback_forms').update(rec).eq('id', id), 'form update');
    return ok({ message: 'Feedback form updated.', id });
  }
  const created = await must(db().from('intern_feedback_forms').insert({ ...rec, is_published: false, created_by: caller.user.id }).select('id').single(), 'form create');
  return ok({ message: 'Feedback form created.', id: created.id });
}

async function feedbackResponsesHandler(caller, query) {
  const formId = int(query.form_id);
  const form = formId
    ? await must(db().from('intern_feedback_forms').select('*').eq('id', formId).maybeSingle(), 'form')
    : await must(db().from('intern_feedback_forms').select('*').eq('is_published', true).maybeSingle(), 'form');
  if (!form) return ok({ form: null, responses: [] });
  const subs = await must(db().from('intern_feedback_submissions').select('*').eq('form_id', form.id).order('submitted_at', { ascending: false }), 'subs');
  const regIds = (subs || []).map((s) => s.registration_id);
  const regs = regIds.length ? await must(db().from('registrations').select('id, full_name, college, batch_code, reg_date').in('id', regIds), 'regs') : [];
  const byId = Object.fromEntries((regs || []).map((r) => [r.id, r]));
  return ok({ form, responses: (subs || []).map((s) => ({ ...s, intern: byId[s.registration_id] || null })) });
}

// ---------------------------------------------------------------------------------------------------------
// Specialist / mentor (legacy specialist_interns.php, specialist_intern_assessments.php, save_*)
// ---------------------------------------------------------------------------------------------------------
async function specialistHandler(caller, query, nowMs) {
  const today = istDate(nowMs);
  const defaultMonth = activeBatchMonth(today);
  const month = resolveCohortMonth(query.month, defaultMonth);
  const date = isYmd(String(query.date || '')) ? String(query.date) : today;
  const isPast = month < defaultMonth;
  const isItAccess = IT_SA.includes(caller.role);
  const cohort = (await loadInternsForMonth(month)).filter((i) => !i.certificate_issued);
  const inWindow = cohort.filter((i) => {
    const reg = String(i.reg_date).slice(0, 10);
    return date >= reg && date <= programProgress(reg, reg).period_end;
  });
  const { rows } = await cohortStats(cohort, today);
  const mgmt = await mentorManagementEnabled();
  let visible = rows;
  if (!isItAccess && mgmt && !isPast) {
    visible = rows.filter((r) => r.mentors[r.week.week - 1] === caller.user.id);
  }
  const ids = inWindow.map((i) => i.id);
  const [overrides, self] = await Promise.all([
    must(db().from('intern_attendance').select('registration_id, status').eq('attendance_date', date).in('registration_id', ids.length ? ids : [-1]), 'overrides'),
    must(db().from('intern_self_attendance').select('registration_id, start_type, location, start_ts, end_ts').eq('attendance_date', date).in('registration_id', ids.length ? ids : [-1]), 'self'),
  ]);
  const ov = Object.fromEntries((overrides || []).map((o) => [o.registration_id, o.status]));
  const sf = Object.fromEntries((self || []).map((s) => [s.registration_id, s]));
  const visibleIds = new Set(visible.map((r) => r.id));
  const attendance = inWindow
    .filter((i) => isItAccess || !mgmt || isPast || visibleIds.has(i.id))
    .map((i) => ({ registration_id: i.id, full_name: i.full_name, college: i.college, batch_code: i.batch_code, status: ov[i.id] || (sf[i.id] ? 'present' : 'absent'), override: ov[i.id] || null, self: sf[i.id] || null }));
  const names = await mentorNames(visible.flatMap((r) => r.mentors));
  return ok({
    today,
    month,
    default_month: defaultMonth,
    date,
    is_it_access: isItAccess,
    mentor_management_enabled: mgmt,
    mentor_filtered_empty: !isItAccess && mgmt && cohort.length > 0 && visible.length === 0,
    interns: visible,
    attendance,
    mentor_names: names,
    weekly_config: await loadAssessmentConfig('weekly_assessments'),
    comment_fields: WEEKLY_COMMENT_FIELDS,
    weekly_types: WEEKLY_TYPES,
    my_name: caller.profile?.full_name || '',
    can_evaluate: await isSpecialistEquivalent(caller),
  });
}

async function specialistAttendanceHandler(caller, body) {
  if (!['Specialist', ...IT_SA].includes(caller.role)) return fail(403, 'Only Specialists, IT Support or Super Admin can mark intern attendance.');
  const date = String(body.date || '');
  if (!isYmd(date)) return fail(400, 'Choose a date.');
  const entries = Object.entries(body.statuses || {}).filter(([, s]) => ['present', 'absent'].includes(s));
  if (!entries.length) return fail(400, 'Nothing to save.');
  const nowIso = new Date().toISOString();
  await must(
    db().from('intern_attendance').upsert(entries.map(([rid, status]) => ({ registration_id: int(rid), attendance_date: date, status, marked_by: caller.user.id, marked_at: nowIso })), { onConflict: 'registration_id,attendance_date' }),
    'attendance save'
  );
  return ok({ message: `Attendance saved for ${entries.length} intern(s).` });
}

/** Legacy save_it_intern_attendance.php: absent deletes the day; leave 00:00; present = in office 09:00. */
async function itDailyStatusHandler(caller, body, nowMs) {
  if (!IT_SA.includes(caller.role)) return fail(403, 'Only IT Support or Super Admin can set intern daily status.');
  const reg = await loadIntern(body.registration_id);
  if (!reg) return fail(404, 'Intern not found');
  const date = isYmd(String(body.date || '')) ? String(body.date) : istDate(nowMs);
  const status = String(body.status || '');
  const nowIso = new Date(nowMs).toISOString();
  if (status === 'absent') {
    await must(db().from('intern_self_attendance').delete().eq('registration_id', reg.id).eq('attendance_date', date), 'absent');
    await logAttendance(reg.id, date, 'it_set_absent', null, null, caller.user.id, nowIso);
    return ok({ message: 'Marked absent.' });
  }
  if (!['present', 'leave'].includes(status)) return fail(400, 'Invalid status.');
  const startTs = new Date(Date.parse(`${date}T${status === 'leave' ? '00:00' : '09:00'}:00+05:30`)).toISOString();
  await must(
    db().from('intern_self_attendance').upsert({ registration_id: reg.id, attendance_date: date, start_type: status === 'leave' ? 'leave' : 'in_office', start_ts: startTs, location: status === 'leave' ? null : 'Set by IT', reason: null, updated_at: nowIso }, { onConflict: 'registration_id,attendance_date' }),
    'daily status'
  );
  await logAttendance(reg.id, date, status === 'leave' ? 'it_set_leave' : 'it_set_present', null, null, caller.user.id, nowIso);
  return ok({ message: status === 'leave' ? 'Marked on leave.' : 'Marked present.' });
}

async function weeklyEvaluationHandler(caller, body) {
  if (!(await isSpecialistEquivalent(caller))) return fail(403, 'Only Specialists can submit weekly evaluations.');
  const reg = await loadIntern(body.registration_id);
  if (!reg) return fail(404, 'Intern not found');
  const evalType = String(body.eval_type || '');
  const weeklyKey = EVAL_TYPE_TO_WEEKLY[evalType];
  if (!weeklyKey) return fail(400, 'Unknown evaluation type.');
  const rubric = (await loadAssessmentConfig('weekly_assessments'))[weeklyKey];
  const v = validateWeeklyEvaluation(rubric, evalType, body);
  if (v.errors.length) return fail(400, v.errors[0], { errors: v.errors });
  const { error } = await db().from('intern_weekly_evaluations').insert({
    registration_id: reg.id,
    eval_type: evalType,
    week_number: v.week_number,
    mentor_name: v.mentor_name,
    eval_date: v.eval_date,
    ratings: v.ratings,
    comments: v.comments,
    final_score: v.final_score,
    created_by: caller.user.id,
  });
  if (error) return error.code === '23505' ? fail(409, `Week ${v.week_number} ${rubric.display_title} evaluation is already completed and cannot be edited.`) : fail(500, error.message);
  await completeSpecialistAssessment(reg.id, weeklyKey, caller.user.id);
  return ok({ message: 'Weekly evaluation saved.', final_score: v.final_score });
}

async function completeSpecialistAssessment(registrationId, type, userId) {
  const latest = await must(db().from('specialist_intern_assessments').select('id').eq('registration_id', registrationId).eq('assessment_type', type).order('created_at', { ascending: false }).limit(1), 'latest');
  const nowIso = new Date().toISOString();
  if (latest?.length) await must(db().from('specialist_intern_assessments').update({ completed_at: nowIso }).eq('id', latest[0].id), 'complete');
  else await must(db().from('specialist_intern_assessments').insert({ registration_id: registrationId, assessment_type: type, created_by: userId, completed_at: nowIso }), 'complete insert');
}

/** Legacy save_specialist_intern_assessment.php (basis) and complete_specialist_intern_assessment.php. */
async function specialistAssessmentHandler(caller, body) {
  if (!(await isSpecialistEquivalent(caller))) return fail(403, 'Only Specialists can record intern assessments.');
  const reg = await loadIntern(body.registration_id);
  if (!reg) return fail(404, 'Intern not found');
  const type = String(body.assessment_type || '');
  if (!['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4', 'final'].includes(type)) return fail(400, 'Unknown assessment type.');
  if (body.action === 'complete') {
    await completeSpecialistAssessment(reg.id, type, caller.user.id);
    return ok({ message: 'Assessment marked complete.' });
  }
  const basis = String(body.basis || '').trim();
  if (!basis) return fail(400, 'Write the basis of the assessment.');
  await must(db().from('specialist_intern_assessments').insert({ registration_id: reg.id, assessment_type: type, basis: basis.slice(0, 10000), created_by: caller.user.id }), 'basis');
  return ok({ message: 'Assessment basis saved.' });
}

// ---------------------------------------------------------------------------------------------------------
// College / company coordinator (legacy coach_dashboard.php coordinator mode + coach_intern_hub.php)
// ---------------------------------------------------------------------------------------------------------
async function collegeHandler(caller, nowMs) {
  const email = norm(caller.profile?.email);
  const regs = await must(db().from('registrations').select(REG_FIELDS).ilike('coord_email', email).order('reg_date', { ascending: false }).limit(2000), 'college interns');
  const interns = (regs || []).filter((r) => isInternCategory(r.category) && norm(r.coord_email) === email);
  const { rows } = await cohortStats(interns, istDate(nowMs));
  const names = await mentorNames(rows.flatMap((r) => r.mentors));
  const forms = await must(db().from('intern_feedback_submissions').select('registration_id, form_id, answers_json, submitted_at').in('registration_id', interns.length ? interns.map((i) => i.id) : [-1]), 'feedback');
  return ok({ interns: rows, mentor_names: names, feedback: forms || [], colleges: [...new Set(interns.map((i) => i.college).filter(Boolean))] });
}

// ---------------------------------------------------------------------------------------------------------
// Router
// ---------------------------------------------------------------------------------------------------------
const ADMIN = 'internship_admin';
const STAFF = 'staff';
const INTERN = 'intern';
const ANY = 'any';
const COLLEGE = 'college';
const IT = 'it';
const FEEDBACK_VIEWER = 'feedback_viewer';
/** Legacy interns.php / director_interns.php registry: read-only for Admin / Director, full for internship admins. */
const REGISTRY = 'registry';

/** action → { METHOD: [guard, handler] } */
const INTERN_ROUTES = {
  me: { GET: [INTERN, (c, b, q, n) => internMe(c, n)] },
  'pre-evaluation': { GET: [INTERN, (c) => internPreEvaluation(c, {}, 'GET')], POST: [INTERN, (c, b) => internPreEvaluation(c, b, 'POST')] },
  final: { GET: [INTERN, (c, b, q, n) => internFinal(c, {}, 'GET', n)], POST: [INTERN, (c, b, q, n) => internFinal(c, b, 'POST', n)] },
  feedback: { POST: [INTERN, (c, b) => internFeedbackSubmit(c, b)] },
  attendance: { GET: [INTERN, (c) => internAttendanceHistory(c)], POST: [INTERN, (c, b, q, n) => internAttendance(c, b, n)] },
  profile: { POST: [INTERN, (c, b) => internProfileUpdate(c, b)] },
  noc: { POST: [INTERN, (c, b) => internNocUpload(c, b)] },
  certificate: { GET: [ANY, (c, b, q, n) => internCertificate(c, q, n)], POST: [ADMIN, (c, b, q, n) => certificateActionHandler(c, b, n)] },
  'certificate-draft': { GET: [ADMIN, (c, b, q, n) => certificateDraftHandler(c, q, n)] },
  'certificate-settings': { POST: [ADMIN, (c, b) => certificateSettingsHandler(c, b)] },
  hub: { GET: [REGISTRY, (c, b, q, n) => hubHandler(c, q, n)] },
  mentors: { POST: [ADMIN, (c, b) => saveMentorsHandler(c, b)] },
  'mentors-import': { POST: [ADMIN, (c, b, q, n) => importMentorsHandler(c, b, n)] },
  'mentor-management': { POST: [ADMIN, (c, b) => mentorManagementHandler(c, b)] },
  rotation: { POST: [ADMIN, (c, b) => rotationHandler(c, b)] },
  'batch-link': { GET: [ADMIN, (c, b, q, n) => batchLinkHandler(c, q, n)] },
  'batch-start': { POST: [ADMIN, (c, b, q, n) => batchStartHandler(c, b, n)] },
  holidays: { POST: [ADMIN, (c, b) => holidaysHandler(c, b)] },
  'colleges-admin': { POST: [ADMIN, (c, b) => collegesAdminHandler(c, b)] },
  'assessment-config': { GET: [ADMIN, () => assessmentConfigGet()], POST: [ADMIN, (c, b) => assessmentConfigSave(c, b)] },
  'assessment-detail': { GET: [ANY, (c, b, q) => assessmentDetailHandler(c, q)] },
  'intern-record': { POST: [STAFF, (c, b) => internRecordHandler(c, b)] },
  'intern-login': { POST: [STAFF, (c, b) => internLoginHandler(c, b)] },
  'college-login': { POST: [ADMIN, (c, b) => collegeLoginHandler(c, b)] },
  document: { GET: [ANY, (c, b, q) => documentHandler(c, q)] },
  export: { GET: [REGISTRY, (c, b, q, n) => exportHandler(c, q, n)] },
  'feedback-forms': { GET: [IT, () => feedbackFormsGet()], POST: [IT, (c, b) => feedbackFormsPost(c, b)] },
  'feedback-responses': { GET: [FEEDBACK_VIEWER, (c, b, q) => feedbackResponsesHandler(c, q)] },
  specialist: { GET: [STAFF, (c, b, q, n) => specialistHandler(c, q, n)] },
  'specialist-attendance': { POST: [STAFF, (c, b) => specialistAttendanceHandler(c, b)] },
  'it-daily-status': { POST: [STAFF, (c, b, q, n) => itDailyStatusHandler(c, b, n)] },
  'weekly-evaluation': { POST: [STAFF, (c, b) => weeklyEvaluationHandler(c, b)] },
  'specialist-assessment': { POST: [STAFF, (c, b) => specialistAssessmentHandler(c, b)] },
  college: { GET: [COLLEGE, (c, b, q, n) => collegeHandler(c, n)] },
};

/** Legacy update_intern_record.php had no role check; it is limited to the roles that open the intern registry. */
const RECORD_ROLES = ['Super Admin', 'IT Support', 'Director', 'Admin', 'Intern Coordinator'];

async function guardAllows(guard, caller, action) {
  switch (guard) {
    case ANY:
      return true;
    case INTERN:
      return isIntern(caller);
    case STAFF:
      if (!isStaff(caller)) return false;
      if (action === 'intern-record') return RECORD_ROLES.includes(caller.role) || (await isInternshipAdmin(caller));
      if (action === 'specialist') return ['Specialist', 'Centre Head', ...IT_SA].includes(caller.role) || (await isSpecialistEquivalent(caller));
      return true;
    case ADMIN:
      return isInternshipAdmin(caller);
    case IT:
      return IT_SA.includes(caller.role);
    case REGISTRY:
      return (isStaff(caller) && RECORD_ROLES.includes(caller.role)) || isInternshipAdmin(caller);
    case FEEDBACK_VIEWER:
      return (await isInternshipAdmin(caller)) || (await hasMentorPermission(caller));
    case COLLEGE:
      return ['College Coordinator', 'Coach'].includes(caller.role);
    default:
      return false;
  }
}

export async function internApiHandler({ action, method, caller, body = {}, query = {}, nowMs = Date.now() }) {
  try {
    if (action === 'colleges' && method === 'GET') return await collegesHandler();
    const route = INTERN_ROUTES[action];
    if (!route) return fail(404, 'Unknown internship endpoint.');
    const entry = route[method];
    if (!entry) return fail(405, 'Method not allowed.');
    if (!caller) return fail(401, 'Please sign in.');
    const [guard, handler] = entry;
    if (!(await guardAllows(guard, caller, action))) return fail(403, 'You do not have access to this internship feature.');
    return await handler(caller, body || {}, query || {}, nowMs);
  } catch (err) {
    console.error(`intern api ${action}:`, err);
    return fail(err.status || 500, err.message || 'Server error');
  }
}

export const __test = { sniffType, decodeUpload, guardAllows, cleanPublic };

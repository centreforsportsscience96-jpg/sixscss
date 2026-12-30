/**
 * Internship programme rules shared by the API (server/internApi.js) and the React views.
 * Pure functions only (no I/O, no Node or browser APIs) so both bundles can import them.
 *
 * Every date here is a clinic-local (Asia/Kolkata) calendar date string 'YYYY-MM-DD'.
 * Sources: legacy includes/internship_holidays_helper.php, includes/intern_batch_month_helper.php,
 * attendance_rules_config.php, includes/attendance_lunch_helpers.php, intern_pre_evaluation.php,
 * intern_final_assessment.php, includes/internship_assessment_config.php, intern_feedback_submit.php,
 * it_joining_form.php (feedback builder), includes/internship_certificate_data.php.
 */

export const PROGRAM_TOTAL_DAYS = 24;
export const BATCH_CAPACITY = 50;
export const PRE_EVAL_QUESTION_COUNT = 20;
export const ASSESSMENT_DURATION_SECONDS = 15 * 60;
export const IST_OFFSET_MINUTES = 330;

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// ---------------------------------------------------------------------------------------------------------
// Dates (IST)
// ---------------------------------------------------------------------------------------------------------
const pad2 = (n) => String(n).padStart(2, '0');

/** Clinic-local calendar date for an instant. */
export function istDate(nowMs = Date.now()) {
  const d = new Date(nowMs + IST_OFFSET_MINUTES * 60000);
  return `${d.getUTCFullYear()}-${pad2(d.getUTCMonth() + 1)}-${pad2(d.getUTCDate())}`;
}

/** Minutes since local midnight (IST) for an instant. */
export function istMinutes(nowMs = Date.now()) {
  const d = new Date(nowMs + IST_OFFSET_MINUTES * 60000);
  return d.getUTCHours() * 60 + d.getUTCMinutes();
}

export function isYmd(v) {
  return typeof v === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(v) && !Number.isNaN(Date.parse(`${v}T00:00:00Z`));
}

function ymdToUtc(ymd) {
  return Date.parse(`${String(ymd).slice(0, 10)}T00:00:00Z`);
}

function utcToYmd(ms) {
  const d = new Date(ms);
  return `${d.getUTCFullYear()}-${pad2(d.getUTCMonth() + 1)}-${pad2(d.getUTCDate())}`;
}

export function addDays(ymd, n) {
  return utcToYmd(ymdToUtc(ymd) + n * 86400000);
}

/** 0 = Sunday … 6 = Saturday. */
export function weekday(ymd) {
  return new Date(ymdToUtc(ymd)).getUTCDay();
}

/**
 * Legacy get_intern_progress_excluding_sundays_only(): the 24-day window counts every day except Sundays
 * (coordinator holidays are inside the 24). Used for certificate / final-assessment eligibility.
 */
export function programProgress(regDate, today) {
  const start = String(regDate || today).slice(0, 10);
  let count = 0;
  let periodEnd = start;
  let t = start;
  while (count < PROGRAM_TOTAL_DAYS) {
    if (weekday(t) !== 0) count += 1;
    periodEnd = t;
    t = addDays(t, 1);
  }
  const end = today < periodEnd ? today : periodEnd;
  let elapsed = 0;
  for (let d = start; d <= end; d = addDays(d, 1)) {
    if (weekday(d) !== 0) elapsed += 1;
  }
  return { days_elapsed: elapsed, period_end: periodEnd, total_days: PROGRAM_TOTAL_DAYS };
}

export const isProgramComplete = (regDate, today) => {
  const p = programProgress(regDate, today);
  return p.days_elapsed >= p.total_days;
};

/** Legacy get_intern_program_start_date(): batch-link codes (NNN/MM/YY) use batch_start_dates when set. */
export function programStartDate(batchCode, regDate, batchStartDates = {}) {
  const code = String(batchCode || '');
  const reg = String(regDate || '').slice(0, 10);
  if (code.length !== 9 || (code.match(/\//g) || []).length !== 2) return reg;
  const start = batchStartDates[code];
  return start ? String(start).slice(0, 10) : reg;
}

/**
 * Legacy getCurrentInternWeek(): working days since programme start, excluding Sundays and the batch's
 * coordinator holidays. Week 1 = days 1–6 … Week 4 = days 19–24.
 */
export function currentInternWeek(programStart, today, holidayDates = []) {
  const start = String(programStart || '').slice(0, 10);
  if (!start || start > today) return { week: 1, day_start: 1, day_end: 6, working_days_elapsed: 0 };
  const holidays = new Set(holidayDates.map((d) => String(d).slice(0, 10)));
  let elapsed = 0;
  for (let d = start; d <= today; d = addDays(d, 1)) {
    if (weekday(d) !== 0 && !holidays.has(d)) elapsed += 1;
  }
  if (elapsed <= 0) return { week: 1, day_start: 1, day_end: 6, working_days_elapsed: 0 };
  const week = Math.min(4, Math.ceil(elapsed / 6));
  return { week, day_start: (week - 1) * 6 + 1, day_end: Math.min(week * 6, 24), working_days_elapsed: elapsed };
}

/** Legacy getActiveBatchMonth(): the current month only from its first Monday, else the previous month. */
export function activeBatchMonth(today) {
  const [y, m] = today.split('-').map(Number);
  const first = `${y}-${pad2(m)}-01`;
  const firstMonday = addDays(first, (8 - weekday(first)) % 7);
  if (today < firstMonday) {
    const prev = m === 1 ? `${y - 1}-12` : `${y}-${pad2(m - 1)}`;
    return prev;
  }
  return `${y}-${pad2(m)}`;
}

export function resolveCohortMonth(value, fallback) {
  return /^\d{4}-\d{2}$/.test(String(value || '')) ? String(value) : fallback;
}

export const isFutureCohortMonth = (ym, today) => ym > today.slice(0, 7);

/** Legacy batch link slug for a month: MM/YY. */
export function batchSlugForMonth(ym) {
  const [y, m] = ym.split('-');
  return `${m}/${y.slice(2)}`;
}

/** Interns who belong to a cohort month (legacy: reg_date within the month). */
export const inCohortMonth = (regDate, ym) => String(regDate || '').slice(0, 7) === ym;

/**
 * Legacy internship_holidays save rule: only dates inside the batch window
 * [MIN(reg_date) of the batch, +23 days] and not Sundays are kept.
 */
export function filterBatchHolidays(dates, periodStart) {
  const start = String(periodStart).slice(0, 10);
  const end = addDays(start, 23);
  const out = new Set();
  for (const raw of dates || []) {
    const d = String(raw || '').trim().slice(0, 10);
    if (!isYmd(d) || d < start || d > end || weekday(d) === 0) continue;
    out.add(d);
  }
  return [...out].sort();
}

// ---------------------------------------------------------------------------------------------------------
// Attendance (legacy attendance_rules_config.php + save_intern_attendance.php)
// ---------------------------------------------------------------------------------------------------------
function minutesDisplay(mins) {
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  if (h < 12) return `${h}:${pad2(m)} AM`;
  if (h === 12) return `12:${pad2(m)} PM`;
  return `${h - 12}:${pad2(m)} PM`;
}

/** Interns mark 8:55–10:00 AM; Manjunatha College keeps the default 8:55–9:30 AM window. */
export function internAttendanceWindow(college) {
  const isManjunatha = String(college || '').trim().toLowerCase() === 'manjunatha college of physiotherapy';
  const open = 8 * 60 + 55;
  const close = isManjunatha ? 9 * 60 + 30 : 10 * 60;
  return { open_minutes: open, close_minutes: close, open_display: minutesDisplay(open), close_display: minutesDisplay(close) };
}

export function geoDistanceMeters(lat1, lng1, lat2, lng2) {
  const R = 6371000;
  const rad = (x) => (x * Math.PI) / 180;
  const dPhi = rad(lat2 - lat1);
  const dLambda = rad(lng2 - lng1);
  const a = Math.sin(dPhi / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLambda / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
}

/** Legacy attendance_verify_geofence(): applies to In Office start / switch to a configured location only. */
export function verifyGeofence({ action, startType, locationName, lat, lng, locations = [] }) {
  const inOffice = action === 'switch_in_office' || (action === 'start' && startType === 'in_office');
  if (!inOffice) return { allowed: true };
  const name = String(locationName || '').trim();
  if (!name || /^others?$/i.test(name)) return { allowed: true };
  const loc = locations.find((l) => String(l.location_name || '').trim() === name);
  if (!loc || loc.latitude == null || loc.longitude == null) return { allowed: true };
  const radius = Number(loc.geofence_radius) > 0 ? Number(loc.geofence_radius) : 100;
  const hasCoords = Number.isFinite(lat) && Number.isFinite(lng);
  if (!hasCoords) {
    return {
      allowed: false,
      radius,
      error: `GPS coordinates are required to mark attendance for '${name}'. Please ensure location services are enabled on your device.`,
    };
  }
  const distance = geoDistanceMeters(Number(loc.latitude), Number(loc.longitude), lat, lng);
  if (distance > radius) {
    return {
      allowed: false,
      distance: Math.round(distance * 10) / 10,
      radius,
      error: `Geo-fence restriction: You are ${Math.round(distance)} meters away from '${name}'. In Office attendance is only permitted within ${radius} meters.`,
    };
  }
  return { allowed: true, distance: Math.round(distance * 10) / 10, radius };
}

// ---------------------------------------------------------------------------------------------------------
// Assessments
// ---------------------------------------------------------------------------------------------------------
const LETTERS = ['A', 'B', 'C', 'D'];
const letter = (v) => {
  const s = String(v ?? '').trim().toUpperCase();
  return LETTERS.includes(s) ? s : '';
};

/** Pre-evaluation config without the answer key (what the intern may see). */
export function publicPreEvaluation(cfg) {
  return {
    sections: (cfg?.sections || []).map((s) => ({ title: s.title, questions: s.questions })),
    subjective: cfg?.subjective || { 21: 'Question 21', 22: 'Question 22' },
    question_count: Object.keys(cfg?.correct || {}).length,
  };
}

/**
 * Legacy intern_pre_evaluation.php scoring: 1 mark per correct MCQ. Manual submit requires every MCQ and both
 * subjective answers; auto-submit (timer) accepts blanks and fills subjective answers with "— (Time expired)".
 */
export function scorePreEvaluation(cfg, body = {}, autoSubmit = false) {
  const correct = cfg?.correct || {};
  const total = Math.max(PRE_EVAL_QUESTION_COUNT, Object.keys(correct).length);
  const answers = {};
  const errors = [];
  let marks = 0;
  for (let i = 1; i <= total; i += 1) {
    const v = letter(body[`q${i}`]);
    if (!v && !autoSubmit) errors.push(`Question ${i}: Please select an option.`);
    answers[`q${i}`] = v || null;
    if (v && v === String(correct[String(i)] || '').toUpperCase()) marks += 1;
  }
  let q21 = String(body.q21_text ?? '').trim();
  let q22 = String(body.q22_text ?? '').trim();
  if (!autoSubmit) {
    if (!q21) errors.push('Question 21: Please write your answer.');
    if (!q22) errors.push('Question 22: Please write your answer.');
  } else {
    if (!q21) q21 = '— (Time expired)';
    if (!q22) q22 = '— (Time expired)';
  }
  return { errors, answers, q21_text: q21, q22_text: q22, total_marks: marks };
}

/** Per-question result for the intern: right / wrong and their own answer; never the correct option. */
export function preEvaluationBreakdown(cfg, row) {
  const correct = cfg?.correct || {};
  const out = [];
  for (const section of cfg?.sections || []) {
    for (const num of Object.keys(section.questions || {}).sort((a, b) => Number(a) - Number(b))) {
      const given = letter(row?.[`q${num}`]);
      out.push({
        number: Number(num),
        section: section.title,
        text: section.questions[num]?.text || '',
        given: given || null,
        given_text: given ? section.questions[num]?.options?.[given] || '' : '',
        correct: Boolean(given) && given === String(correct[num] || '').toUpperCase(),
      });
    }
  }
  return out;
}

/** Final assessment questions (legacy intern_final_assessment.php) without answers. */
export function publicFinalQuestions(cfg) {
  return (cfg?.questions || []).map((q, i) => ({
    number: i + 1,
    section: String(q.section || 'General'),
    question: String(q.question || ''),
    options: { A: String(q.A || ''), B: String(q.B || ''), C: String(q.C || ''), D: String(q.D || '') },
  }));
}

export function cleanFinalAnswers(cfg, raw = {}) {
  const n = Math.max(PRE_EVAL_QUESTION_COUNT, (cfg?.questions || []).length);
  const answers = {};
  for (let i = 1; i <= n; i += 1) answers[`q${i}`] = letter(raw[`q${i}`]);
  return answers;
}

/** Legacy fa_score_answers(): count of correct answers. */
export function scoreFinal(cfg, answers = {}) {
  let score = 0;
  (cfg?.questions || []).forEach((q, i) => {
    const a = letter(answers[`q${i + 1}`]);
    if (a && a === String(q.answer || 'A').toUpperCase()) score += 1;
  });
  return score;
}

export function finalSecondsLeft(startedAtIso, nowMs = Date.now()) {
  if (!startedAtIso) return ASSESSMENT_DURATION_SECONDS;
  const elapsed = Math.floor((nowMs - Date.parse(startedAtIso)) / 1000);
  return Math.max(0, ASSESSMENT_DURATION_SECONDS - elapsed);
}

/** Legacy internship_assessment_pre_eval_cfg_to_flat(): config → editable rows. */
export function preEvaluationToRows(cfg) {
  const rows = [];
  const correct = cfg?.correct || {};
  for (const sec of cfg?.sections || []) {
    const title = String(sec.title || 'Section').trim();
    for (const num of Object.keys(sec.questions || {}).sort((a, b) => Number(a) - Number(b))) {
      const q = sec.questions[num] || {};
      const ans = letter(correct[num]) || 'A';
      rows.push({
        section: title,
        question: String(q.text || '').trim(),
        A: String(q.options?.A || '').trim(),
        B: String(q.options?.B || '').trim(),
        C: String(q.options?.C || '').trim(),
        D: String(q.options?.D || '').trim(),
        answer: ans,
      });
    }
  }
  return rows;
}

/** Legacy internship_assessment_pre_eval_build_from_flat(): rows → config (numbered 1..n in order). */
export function preEvaluationFromRows(rows, subjective21, subjective22) {
  const correct = {};
  const sectionOrder = [];
  const sections = new Map();
  let num = 1;
  for (const row of rows || []) {
    const text = String(row?.question || '').trim();
    if (!text) continue;
    const title = String(row?.section || '').trim() || 'Section';
    if (!sections.has(title)) {
      sections.set(title, { title, questions: {} });
      sectionOrder.push(title);
    }
    sections.get(title).questions[num] = {
      text,
      options: { A: String(row.A || '').trim(), B: String(row.B || '').trim(), C: String(row.C || '').trim(), D: String(row.D || '').trim() },
    };
    correct[String(num)] = letter(row.answer) || 'A';
    num += 1;
  }
  return {
    correct,
    sections: sectionOrder.map((t) => sections.get(t)),
    subjective: { 21: String(subjective21 || '').trim() || 'Question 21', 22: String(subjective22 || '').trim() || 'Question 22' },
  };
}

export function cleanFinalRows(rows) {
  return (rows || [])
    .map((r) => ({
      section: String(r?.section || '').trim() || 'General',
      question: String(r?.question || '').trim(),
      A: String(r?.A || '').trim(),
      B: String(r?.B || '').trim(),
      C: String(r?.C || '').trim(),
      D: String(r?.D || '').trim(),
      answer: letter(r?.answer) || 'A',
      marks: Math.max(1, Number.parseInt(r?.marks, 10) || 1),
    }))
    .filter((r) => r.question);
}

// Weekly evaluations: legacy weekly_1..4 ↔ evaluation table.
export const WEEKLY_TYPES = {
  weekly_1: 'sports_science',
  weekly_2: 'sports_physio',
  weekly_3: 'clinical_physio',
  weekly_4: 'snc',
};
export const EVAL_TYPE_TO_WEEKLY = Object.fromEntries(Object.entries(WEEKLY_TYPES).map(([k, v]) => [v, k]));

/** The three free-text fields of each legacy weekly form, with the legacy labels. */
export const WEEKLY_COMMENT_FIELDS = {
  sports_science: [
    ['strengths_demonstrated', 'Strengths demonstrated'],
    ['areas_needing_development', 'Areas needing development'],
    ['learning_recommendation', 'Learning recommendation'],
  ],
  sports_physio: [
    ['strongest_skill_this_week', 'Strongest skill shown this week'],
    ['area_needing_improvement', 'Area needing improvement'],
    ['recommended_focus_next_week', 'Recommended focus for next week'],
  ],
  clinical_physio: [
    ['best_learning_moment_observed', 'Best learning moment observed'],
    ['clinical_skill_needing_improvement', 'Clinical skill needing improvement'],
    ['suggested_learning_focus', 'Suggested learning focus'],
  ],
  snc: [
    ['key_strengths_observed_this_week', 'Key strengths observed this week'],
    ['areas_needing_improvement', 'Areas needing improvement'],
    ['recommended_focus_next_week', 'Recommended focus for next week'],
  ],
};

/** Legacy internship_assessment_merge_weekly_groups(): saved labels over the canonical fields. */
export function normalizeWeeklyConfig(saved, defaults) {
  const out = {};
  for (const wk of Object.keys(defaults)) {
    const base = defaults[wk];
    const s = saved && typeof saved === 'object' ? saved[wk] : null;
    if (!s || !Array.isArray(s.groups)) {
      out[wk] = base;
      continue;
    }
    out[wk] = {
      display_title: String(s.display_title || '').trim() || base.display_title,
      groups: base.groups.map((cg, gi) => {
        const sg = s.groups[gi] || {};
        return {
          title: String(sg.title || '').trim() || cg.title,
          items: cg.items.map((ci, ii) => ({
            field: ci.field,
            label: String(sg.items?.[ii]?.label || '').trim() || ci.label,
            max_rating: 5,
          })),
        };
      }),
    };
  }
  return out;
}

/** Validate a weekly evaluation submission against the rubric (all 1–5 ratings required). */
export function validateWeeklyEvaluation(rubric, evalType, body = {}) {
  const errors = [];
  const ratings = {};
  let total = 0;
  for (const g of rubric?.groups || []) {
    for (const it of g.items || []) {
      const v = Number.parseInt(body?.ratings?.[it.field], 10);
      if (!(v >= 1 && v <= 5)) errors.push(`Rate "${it.label}" from 1 to 5.`);
      else {
        ratings[it.field] = v;
        total += v;
      }
    }
  }
  const comments = {};
  for (const [field] of WEEKLY_COMMENT_FIELDS[evalType] || []) {
    comments[field] = String(body?.comments?.[field] ?? '').trim();
  }
  const week = Number.parseInt(body?.week_number, 10);
  if (!(week >= 1 && week <= 4)) errors.push('Select the week (1–4).');
  const evalDate = String(body?.eval_date || '').slice(0, 10);
  if (!isYmd(evalDate)) errors.push('Select the evaluation date.');
  const mentorName = String(body?.mentor_name || '').trim();
  if (!mentorName) errors.push('Mentor name is required.');
  return { errors, ratings, comments, final_score: total, week_number: week, eval_date: evalDate, mentor_name: mentorName };
}

// ---------------------------------------------------------------------------------------------------------
// Feedback forms
// ---------------------------------------------------------------------------------------------------------
export const FEEDBACK_TYPES = ['short', 'paragraph', 'multiple_choice', 'checkboxes', 'linear_scale'];

/** Legacy it_joining_form.php feedback save: id required, unknown type → short, choice types need options. */
export function cleanFeedbackQuestions(questions) {
  const clean = [];
  for (const q of Array.isArray(questions) ? questions : []) {
    if (!q || typeof q !== 'object') continue;
    const id = String(q.id || '').trim();
    if (!id) continue;
    const type = FEEDBACK_TYPES.includes(String(q.type)) ? String(q.type) : 'short';
    const item = { id, type, title: String(q.title || '').trim(), required: Boolean(q.required) };
    if (type === 'multiple_choice' || type === 'checkboxes') {
      const opts = (Array.isArray(q.options) ? q.options : []).map((o) => String(o).trim()).filter(Boolean);
      item.options = opts.length ? opts : ['Option 1'];
    }
    clean.push(item);
  }
  return clean;
}

/** Legacy intern_feedback_submit.php answer validation. Returns { error } or { answers }. */
export function validateFeedbackAnswers(questions, raw = {}) {
  const answers = {};
  for (const q of questions || []) {
    const id = String(q?.id || '');
    if (!id) continue;
    const type = String(q.type || 'short');
    const required = Boolean(q.required);
    if (type === 'checkboxes') {
      const sel = Array.isArray(raw[id]) ? raw[id].map((v) => String(v).trim()) : [];
      if (required && sel.length === 0) return { error: 'required', question: q.title };
      const opts = Array.isArray(q.options) ? q.options : [];
      if (sel.some((v) => !opts.includes(v))) return { error: 'invalid', question: q.title };
      answers[id] = sel;
    } else if (type === 'linear_scale') {
      const val = raw[id] == null ? '' : String(raw[id]).trim();
      if (required && val === '') return { error: 'required', question: q.title };
      if (val !== '' && !/^[1-5]$/.test(val)) return { error: 'invalid', question: q.title };
      answers[id] = val;
    } else {
      const val = Array.isArray(raw[id]) || raw[id] == null ? '' : String(raw[id]).trim();
      if (required && val === '') return { error: 'required', question: q.title };
      if (type === 'multiple_choice' && val !== '' && !(q.options || []).includes(val)) return { error: 'invalid', question: q.title };
      answers[id] = val;
    }
  }
  return { answers };
}

// ---------------------------------------------------------------------------------------------------------
// Certificate (legacy includes/internship_certificate_data.php / _settings.php)
// ---------------------------------------------------------------------------------------------------------
export const CERT_TEXT_DEFAULTS = {
  institution_title: 'Sports Science Engine',
  association_line: '(In Association with Department of Youth Empowerment and Sports, Govt. of Karnataka)',
  address_line: 'Gate no. 8 & 10, Sree Kanteerava Stadium, Bangalore, 560027.',
  certificate_title: 'CERTIFICATE',
  certificate_subtitle: 'OF COMPLETION',
  certify_line: 'This is to certify',
  completion_line: 'for the successful completion of the',
  held_from_prefix: 'held from',
  held_to_connector: 'to',
  milestone_heading: 'Assessment Milestones',
  milestone_status_heading: 'Status',
  milestone_pre_label: 'Pre - Evaluation',
  milestone_w1_label: 'Weekly Assessment - 1',
  milestone_w2_label: 'Weekly Assessment - 2',
  milestone_w3_label: 'Weekly Assessment - 3',
  milestone_w4_label: 'Weekly Assessment - 4',
  milestone_final_label: 'Final Assessment',
  coordinator_designation: 'Internship Coordinator',
  director_designation: 'Director',
  seal_text: 'OFFICIAL SEAL',
  issued_on_prefix: 'Issued on',
  watermark_text: 'ILITMYSPORT',
};
export const CERT_GENERAL_DEFAULTS = { coordinator_name: 'Gayatri', director_name: 'Antony Chacko' };
export const CERT_PROGRAM_DEFAULTS = ['Internship Program'];
export const MILESTONE_KEYS = ['m_pre', 'm_w1', 'm_w2', 'm_w3', 'm_w4', 'm_final'];

function ordinal(n) {
  const s = ['th', 'st', 'nd', 'rd'];
  const v = n % 100;
  return `${n}${s[(v - 20) % 10] || s[v] || s[0]}`;
}

/** PHP date('F j, Y'). */
export function formatLongDate(ymd) {
  const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number);
  return `${MONTHS[m - 1]} ${d}, ${y}`;
}

/** PHP date('jS \o\f F, Y'). */
export function formatOrdinalDate(ymd) {
  const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number);
  return `${ordinal(d)} of ${MONTHS[m - 1]}, ${y}`;
}

/** Legacy internship_cert_defaults() (milestones are supplied by the caller from the database). */
export function certificateDefaults({ fullName, regDate, today, general, programOptions, milestones }) {
  const start = String(regDate || today).slice(0, 10);
  const prog = programProgress(start, today);
  return {
    full_name: String(fullName || '').trim(),
    date_from: formatLongDate(start),
    date_to: formatOrdinalDate(prog.period_end),
    issued_on: formatLongDate(today),
    coordinator_name: general?.coordinator_name || CERT_GENERAL_DEFAULTS.coordinator_name,
    director_name: general?.director_name || CERT_GENERAL_DEFAULTS.director_name,
    program_title: (programOptions && programOptions[0]) || CERT_PROGRAM_DEFAULTS[0],
    ...Object.fromEntries(MILESTONE_KEYS.map((k) => [k, Boolean(milestones?.[k])])),
  };
}

/** Legacy internship_cert_merge(): saved text fields win when non-empty; milestones are OR-ed. */
export function mergeCertificate(defaults, saved) {
  if (!saved) return { ...defaults };
  const out = { ...defaults };
  for (const k of ['full_name', 'date_from', 'date_to', 'issued_on', 'coordinator_name', 'director_name', 'program_title']) {
    const v = String(saved[k] ?? '').trim();
    if (v) out[k] = v;
  }
  for (const k of MILESTONE_KEYS) out[k] = Boolean(defaults[k]) || Boolean(saved[k]);
  return out;
}

// ---------------------------------------------------------------------------------------------------------
// CSV (mentor import / exports)
// ---------------------------------------------------------------------------------------------------------
/** RFC 4180 CSV → rows of strings. */
export function parseCsv(text) {
  const rows = [];
  let row = [];
  let field = '';
  let quoted = false;
  const s = String(text || '').replace(/^\uFEFF/, '');
  for (let i = 0; i < s.length; i += 1) {
    const ch = s[i];
    if (quoted) {
      if (ch === '"' && s[i + 1] === '"') {
        field += '"';
        i += 1;
      } else if (ch === '"') quoted = false;
      else field += ch;
    } else if (ch === '"') quoted = true;
    else if (ch === ',') {
      row.push(field);
      field = '';
    } else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && s[i + 1] === '\n') i += 1;
      row.push(field);
      rows.push(row);
      row = [];
      field = '';
    } else field += ch;
  }
  if (field !== '' || row.length) {
    row.push(field);
    rows.push(row);
  }
  return rows.filter((r) => r.some((c) => String(c).trim() !== ''));
}

// ---------------------------------------------------------------------------------------------------------
// Misc
// ---------------------------------------------------------------------------------------------------------
/** Legacy intern login: 'INT' + registration id padded to 5 digits. */
export const internUsername = (registrationId) => `INT${String(registrationId).padStart(5, '0')}`;

export const isInternCategory = (category) => String(category || '').trim().toLowerCase() === 'intern';

export function csvEscape(v) {
  const s = v == null ? '' : String(v);
  return /[",\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
}

export function toCsv(header, rows) {
  return [header, ...rows].map((r) => r.map(csvEscape).join(',')).join('\r\n');
}

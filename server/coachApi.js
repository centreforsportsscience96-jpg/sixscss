/**
 * Public coach & professional registration (legacy api_submit_coach_registration.php).
 *
 * Same required fields and "Other" normalisation as legacy. The coach_registrations row is upserted by email
 * (legacy ON DUPLICATE KEY UPDATE on the unique email) and a 'coach' registrations row is kept as the mirror the
 * IT onboarding hub's Coach tab reads. Unlike legacy, a repeat submission updates the existing mirror row for
 * that email instead of inserting another copy.
 */
import { supabaseAdmin } from './supabase.js';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const str = (v) => String(v ?? '').trim();
const fail = (status, message) => ({ status, json: { success: false, message } });

function pickOther(value, other) {
  return value.toLowerCase() === 'other' && other ? other : value;
}

/** Validate and normalise a submission. Returns { error } or { row, payload, fullName, email }. */
export function normalizeCoachRegistration(body = {}) {
  const firstName = str(body.firstName);
  const middleName = str(body.middleName);
  const lastName = str(body.lastName);
  const email = str(body.email).toLowerCase();
  if (!firstName || !lastName || !email || !EMAIL_RE.test(email)) return { error: 'Required fields are missing or invalid.' };

  const gender = pickOther(str(body.gender), str(body.otherGenderText));
  const role = pickOther(str(body.role), str(body.otherRoleText));
  const club = pickOther(str(body.club), str(body.otherClubText));
  const dyesLocation = pickOther(str(body.dyesLocation), str(body.otherDyesLocationText));
  const dob = str(body.dob);
  const nationality = str(body.nationality);
  const language = str(body.language);
  const phone = str(body.phone);
  const addressLine1 = str(body.addressLine1);
  const addressLine2 = str(body.addressLine2);
  const pin = str(body.pin);
  const city = str(body.city);
  const state = str(body.state);
  const sport = str(body.sport);
  const experienceRaw = str(body.experience);
  const experience = Number.parseInt(experienceRaw || '0', 10);
  const level = str(body.level);
  const certifications = str(body.certifications);
  const instType = str(body.instType);
  const consent = body.consent === true || body.consent === 1 || body.consent === '1' || body.consent === 'on';

  if (
    !dob || !DATE_RE.test(dob) || !gender || !nationality || !language || !phone || !addressLine1 || !pin ||
    !city || !state || !sport || !Number.isFinite(experience) || experience < 0 || !role || !level || !club ||
    !instType || !consent
  ) {
    return { error: 'Required fields are missing or invalid.' };
  }

  const ageRaw = str(body.age);
  const age = ageRaw && /^\d+$/.test(ageRaw) ? Number(ageRaw) : null;
  const fullName = [firstName, middleName, lastName].filter(Boolean).join(' ');
  const payload = {
    firstName, middleName, lastName, fullName, dob, age: ageRaw, gender, nationality, language, email, phone,
    addressLine1, addressLine2, pin, city, state, sport, experience: String(experience), role, level,
    certifications, club, instType, dyesLocation, consent: 1,
  };
  const row = {
    first_name: firstName,
    middle_name: middleName || null,
    last_name: lastName,
    date_of_birth: dob,
    age,
    gender,
    nationality,
    primary_language: language,
    email,
    phone_number: phone,
    address_line1: addressLine1,
    address_line2: addressLine2 || null,
    pin_code: pin,
    city,
    state,
    primary_sports: sport,
    years_experience: experience,
    coaching_role: role,
    coaching_level: level,
    certifications: certifications || null,
    institution_name: club,
    institution_type: instType,
    dyes_location: dyesLocation || null,
    consent_given: true,
  };
  return { row, payload, fullName, email };
}

export async function submitCoachRegistrationHandler(body = {}) {
  if (!supabaseAdmin || !process.env.SUPABASE_SERVICE_ROLE_KEY) {
    return fail(503, 'Registration is temporarily unavailable. Please try again later.');
  }
  const norm = normalizeCoachRegistration(body);
  if (norm.error) return fail(400, norm.error);
  const { row, payload, fullName, email } = norm;
  const escaped = email.replace(/[\\%_]/g, (c) => `\\${c}`);
  const now = new Date().toISOString();

  const { data: existing, error: findErr } = await supabaseAdmin
    .from('coach_registrations')
    .select('id')
    .ilike('email', escaped)
    .limit(1);
  if (findErr) return fail(500, 'Could not save the registration.');
  const { error: saveErr } = existing?.length
    ? await supabaseAdmin.from('coach_registrations').update({ ...row, updated_at: now }).eq('id', existing[0].id)
    : await supabaseAdmin.from('coach_registrations').insert(row);
  if (saveErr) return fail(500, 'Could not save the registration.');

  const mirror = {
    full_name: fullName,
    email,
    phone: row.phone_number,
    coach_name: fullName,
    coach_email: email,
    category: 'coach',
    sport_type: row.primary_sports,
    city: row.city,
    state: row.state,
    reg_date: now,
    coach_form_data: payload,
  };
  const { data: mirrors } = await supabaseAdmin
    .from('registrations')
    .select('id')
    .eq('category', 'coach')
    .ilike('coach_email', escaped)
    .order('id', { ascending: false })
    .limit(1);
  const { error: mirrorErr } = mirrors?.length
    ? await supabaseAdmin.from('registrations').update(mirror).eq('id', mirrors[0].id)
    : await supabaseAdmin.from('registrations').insert(mirror);
  if (mirrorErr) console.warn('coach registration mirror notice:', mirrorErr.message);

  return {
    status: 201,
    json: {
      success: true,
      message: `Thank you, ${fullName}. Your details have been recorded and sent to our team. IT will provision your portal access after review.`,
    },
  };
}

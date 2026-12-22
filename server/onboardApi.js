/**
 * Portal onboarding for athletes, visitors and coaches / colleges / companies.
 *
 * Mirrors legacy it_athlete_visitors.php (and the login provisioning in process_payment.php):
 *   identity (athlete / special athlete / visitor registration)
 *     onboard    -> one Athlete or Visitor login per registration email, linked via registration_id; an existing
 *                   login with that email + role is re-linked (legacy "already") instead of duplicated.
 *     deactivate -> logins linked to the registration are set inactive (legacy users.active = 0).
 *   coach (coach / college / company rows keyed by coach_email)
 *     onboard    -> Coach login for coach_email with a fresh portal password, then
 *                   registrations.coach_access_active = coach_onboarded = true for that coach email.
 *     deactivate -> coach_access_active = false for the coach email and the Coach login set inactive.
 *
 * Deliberate differences from legacy, both for security:
 *   - Athlete/Visitor logins get a random password instead of the fixed shared "qwerty123".
 *   - Credentials are returned to the operator (and kept in profile_credentials for the IT console)
 *     rather than e-mailed, because the rebuilt app has no mail transport configured.
 */
import crypto from 'node:crypto';
import { supabaseAdmin } from './supabase.js';

const IDENTITY_CATEGORIES = new Set(['athlete', 'special_athlete', 'visitor']);
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const norm = (v) => String(v ?? '').trim().toLowerCase();
const normCategory = (v) => norm(v).replace(/\s+/g, '_');

export function generatePortalPassword() {
  // Same entropy as legacy bin2hex(random_bytes(6)).
  return crypto.randomBytes(6).toString('hex');
}

const result = (status, body) => ({ status, json: body });
const fail = (status, message) => result(status, { success: false, message });

async function storeInitialPassword(userId, password) {
  const { error } = await supabaseAdmin
    .from('profile_credentials')
    .upsert({ user_id: userId, initial_password: password, updated_at: new Date().toISOString() }, { onConflict: 'user_id' });
  if (error) console.warn('profile_credentials upsert notice:', error.message);
}

async function findProfileByEmail(email) {
  const escaped = email.replace(/[\\%_]/g, (c) => `\\${c}`);
  const { data, error } = await supabaseAdmin
    .from('profiles')
    .select('id, email, username, role, is_active, registration_id')
    .ilike('email', escaped)
    .limit(5);
  if (error) throw new Error(error.message);
  return (data || []).find((p) => norm(p.email) === email) || null;
}

/** Create the auth user + profile for a portal role. */
async function createPortalLogin({ email, fullName, role, registrationId, password }) {
  const { data, error } = await supabaseAdmin.auth.admin.createUser({
    email,
    password,
    email_confirm: true,
    user_metadata: { username: email, full_name: fullName, role },
  });
  if (error || !data?.user) throw new Error(error?.message || 'Could not create the portal login.');
  const userId = data.user.id;
  const { error: profErr } = await supabaseAdmin.from('profiles').upsert(
    {
      id: userId,
      email,
      username: email,
      full_name: fullName,
      role,
      registration_id: registrationId ?? null,
      is_active: true,
      is_suspended: false,
      centre_head_permission: false,
      updated_at: new Date().toISOString(),
    },
    { onConflict: 'id' }
  );
  if (profErr) {
    // Do not leave a half-created login behind.
    await supabaseAdmin.auth.admin.deleteUser(userId).catch(() => {});
    throw new Error(profErr.message);
  }
  await storeInitialPassword(userId, password);
  return userId;
}

async function loadRegistration(id) {
  const { data, error } = await supabaseAdmin
    .from('registrations')
    .select('id, full_name, email, category, coach_name, coach_email, college')
    .eq('id', id)
    .maybeSingle();
  if (error) throw new Error(error.message);
  return data;
}

async function onboardIdentity(reg) {
  const category = normCategory(reg.category || 'athlete');
  if (!IDENTITY_CATEGORIES.has(category)) {
    return fail(400, 'Only athlete, special athlete and visitor registrations can be onboarded here.');
  }
  const email = norm(reg.email);
  if (!EMAIL_RE.test(email)) return fail(400, 'This registration has no valid email address to use as the login.');
  const role = category === 'visitor' ? 'Visitor' : 'Athlete';

  const existing = await findProfileByEmail(email);
  if (existing) {
    if (existing.role !== role) {
      return fail(409, `${email} already has a ${existing.role} login. A second login cannot share the same email.`);
    }
    const { error } = await supabaseAdmin
      .from('profiles')
      .update({ registration_id: reg.id, is_active: true, updated_at: new Date().toISOString() })
      .eq('id', existing.id);
    if (error) return fail(500, error.message);
    return result(200, {
      success: true,
      status: 'already',
      message: `${email} already had a portal login (${role}); it is now linked to this registration and active.`,
      account: { user_id: existing.id, username: email, role, is_active: true },
    });
  }

  const password = generatePortalPassword();
  const userId = await createPortalLogin({
    email,
    fullName: String(reg.full_name || email).trim(),
    role,
    registrationId: reg.id,
    password,
  });
  return result(201, {
    success: true,
    status: 'created',
    message: `${role} portal login created for ${email}.`,
    account: { user_id: userId, username: email, role, is_active: true, password },
  });
}

async function onboardCoach(reg) {
  const email = norm(reg.coach_email);
  if (!EMAIL_RE.test(email)) return fail(400, 'This registration has no valid coach / college email.');
  const displayName = String(reg.coach_name || reg.college || 'Coach').trim();
  const password = generatePortalPassword();

  const existing = await findProfileByEmail(email);
  let userId;
  if (existing) {
    if (existing.role !== 'Coach') {
      return fail(409, `${email} already has a ${existing.role} login. A coach login cannot share the same email.`);
    }
    userId = existing.id;
    const { error: pwErr } = await supabaseAdmin.auth.admin.updateUserById(userId, { password });
    if (pwErr) return fail(500, pwErr.message);
    const { error } = await supabaseAdmin
      .from('profiles')
      .update({ is_active: true, updated_at: new Date().toISOString() })
      .eq('id', userId);
    if (error) return fail(500, error.message);
    await storeInitialPassword(userId, password);
  } else {
    userId = await createPortalLogin({ email, fullName: displayName, role: 'Coach', registrationId: null, password });
  }

  const { error: flagErr } = await supabaseAdmin
    .from('registrations')
    .update({ coach_access_active: true, coach_onboarded: true })
    .ilike('coach_email', email.replace(/[\\%_]/g, (c) => `\\${c}`));
  if (flagErr) return fail(500, flagErr.message);

  return result(existing ? 200 : 201, {
    success: true,
    status: existing ? 'refreshed' : 'created',
    message: existing
      ? `Coach portal password reset and access re-activated for ${email}.`
      : `Coach portal login created for ${email}.`,
    account: { user_id: userId, username: email, role: 'Coach', is_active: true, password },
  });
}

async function deactivateIdentity(reg) {
  const { data, error } = await supabaseAdmin
    .from('profiles')
    .update({ is_active: false, updated_at: new Date().toISOString() })
    .eq('registration_id', reg.id)
    .in('role', ['Athlete', 'Visitor'])
    .select('id');
  if (error) return fail(500, error.message);
  if (!data || data.length === 0) return fail(404, 'No athlete / visitor login is linked to this registration.');
  return result(200, { success: true, status: 'deactivated', message: 'Portal access deactivated.' });
}

async function deactivateCoach(reg) {
  const email = norm(reg.coach_email);
  if (!email) return fail(400, 'This registration has no coach / college email.');
  const escaped = email.replace(/[\\%_]/g, (c) => `\\${c}`);
  const { error } = await supabaseAdmin
    .from('registrations')
    .update({ coach_access_active: false })
    .ilike('coach_email', escaped);
  if (error) return fail(500, error.message);
  const { error: profErr } = await supabaseAdmin
    .from('profiles')
    .update({ is_active: false, updated_at: new Date().toISOString() })
    .ilike('email', escaped)
    .eq('role', 'Coach');
  if (profErr) return fail(500, profErr.message);
  return result(200, { success: true, status: 'deactivated', message: 'Coach portal access deactivated.' });
}

/**
 * POST /api/onboard  { registration_id, type: 'identity' | 'coach', action: 'onboard' | 'deactivate' }
 * Caller authorisation is checked by the router.
 */
export async function onboardHandler(body = {}) {
  if (!supabaseAdmin || !process.env.SUPABASE_SERVICE_ROLE_KEY) {
    return fail(503, 'SUPABASE_SERVICE_ROLE_KEY is required on the server to provision portal logins.');
  }
  const registrationId = Number.parseInt(String(body.registration_id ?? ''), 10);
  if (!Number.isFinite(registrationId) || registrationId <= 0) return fail(400, 'A saved registration is required.');
  const type = body.type === 'coach' ? 'coach' : 'identity';
  const action = body.action === 'deactivate' ? 'deactivate' : 'onboard';

  const reg = await loadRegistration(registrationId);
  if (!reg) return fail(404, 'Registration not found.');

  if (action === 'deactivate') return type === 'coach' ? deactivateCoach(reg) : deactivateIdentity(reg);
  return type === 'coach' ? onboardCoach(reg) : onboardIdentity(reg);
}

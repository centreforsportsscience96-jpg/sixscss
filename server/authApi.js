/**
 * Authentication endpoints — server-side port of legacy `admin_login.php`,
 * `change_my_password.php` / `api_change_my_password.php`.
 *
 * Rules preserved from the PHP implementation:
 *  - login is username (or e-mail) + selected role + password;
 *  - deactivated accounts and suspended accounts are refused;
 *  - brute-force lockout: 5 failures within 15 minutes lock the identifier
 *    (client IP + role + username) for 15 minutes; success clears the counter;
 *  - no shared/master password path.
 * Passwords are verified by Supabase Auth (bcrypt), never compared in the browser.
 */
import { supabaseAdmin, isSupabaseConfigured } from './supabase.js';
import { createAnonClient, resolveRequestUser, clearTokenCache } from './authGuard.js';

const LOCK_THRESHOLD = 5;
const DECAY_SECONDS = 900;
const LOCK_SECONDS = 900;

/** Login-page role label -> stored profile role (same mapping the React login used). */
const ROLE_LABEL_MAP = {
  'Admin/Frontdesk': 'Admin',
  'Admin / Front Desk': 'Admin',
  'Front Desk': 'Admin',
  Frontdesk: 'Admin',
  'College/Company': 'College Coordinator',
  Visitor: 'Athlete',
  Intern: 'Interns',
};

const norm = (v) => String(v || '').trim().toLowerCase();

function lockIdentifier(ip, role, username) {
  return `${ip}|${role}|${norm(username)}`.slice(0, 191);
}

async function lockoutRemaining(identifier) {
  if (!supabaseAdmin) return 0;
  const { data } = await supabaseAdmin
    .from('login_attempts')
    .select('locked_until')
    .eq('identifier', identifier)
    .maybeSingle();
  if (!data?.locked_until) return 0;
  const remaining = Math.ceil((new Date(data.locked_until).getTime() - Date.now()) / 1000);
  return remaining > 0 ? remaining : 0;
}

async function recordFailure(identifier) {
  if (!supabaseAdmin) return;
  const now = new Date();
  const { data: row } = await supabaseAdmin
    .from('login_attempts')
    .select('attempt_count, last_attempt_at')
    .eq('identifier', identifier)
    .maybeSingle();

  if (!row) {
    await supabaseAdmin.from('login_attempts').insert({
      identifier,
      attempt_count: 1,
      first_attempt_at: now.toISOString(),
      last_attempt_at: now.toISOString(),
    });
    return;
  }
  const stale = (now.getTime() - new Date(row.last_attempt_at).getTime()) / 1000 > DECAY_SECONDS;
  const next = stale ? 1 : Number(row.attempt_count || 0) + 1;
  const update =
    next >= LOCK_THRESHOLD
      ? {
          attempt_count: 0,
          last_attempt_at: now.toISOString(),
          locked_until: new Date(now.getTime() + LOCK_SECONDS * 1000).toISOString(),
        }
      : { attempt_count: next, last_attempt_at: now.toISOString() };
  await supabaseAdmin.from('login_attempts').update(update).eq('identifier', identifier);
}

async function clearAttempts(identifier) {
  if (!supabaseAdmin) return;
  await supabaseAdmin.from('login_attempts').delete().eq('identifier', identifier);
}

function publicProfile(profile) {
  if (!profile) return null;
  const { initial_password: _omit, ...rest } = profile;
  return rest;
}

/**
 * POST /api/auth/login  { username, password, role, college? }
 * -> { success, session: { access_token, refresh_token, expires_at }, profile }
 */
export async function loginHandler(body = {}, ip = 'unknown') {
  if (!isSupabaseConfigured() || !supabaseAdmin) {
    return { status: 503, json: { success: false, message: 'Authentication service is not configured.' } };
  }
  const username = String(body.username || '').trim();
  const password = String(body.password || '');
  const selectedRole = String(body.role || '').trim();
  const targetRole = ROLE_LABEL_MAP[selectedRole] || selectedRole;

  if (!username || !password || !selectedRole) {
    return { status: 400, json: { success: false, message: 'Username, password and role are required.' } };
  }

  const identifier = lockIdentifier(ip, selectedRole, username);
  const remaining = await lockoutRemaining(identifier);
  if (remaining > 0) {
    const mins = Math.ceil(remaining / 60);
    return {
      status: 429,
      json: {
        success: false,
        message: `Too many failed login attempts. Please try again in ${mins} minute${mins === 1 ? '' : 's'}.`,
      },
    };
  }

  const fail = async (message, status = 401) => {
    await recordFailure(identifier);
    return { status, json: { success: false, message } };
  };

  // Resolve the account by username or e-mail (case-insensitive).
  const lookup = norm(username);
  // Quote the value for PostgREST and neutralise LIKE wildcards; exact match is re-checked below.
  const quoted = `"${lookup.replace(/["\\]/g, '').replace(/[%_]/g, (c) => `\\${c}`)}"`;
  const { data: candidates, error: lookupErr } = await supabaseAdmin
    .from('profiles')
    .select('*')
    .or(`username.ilike.${quoted},email.ilike.${quoted}`)
    .limit(10);
  if (lookupErr) {
    return { status: 500, json: { success: false, message: 'Service temporarily unavailable.' } };
  }

  const roleMatches = (p) => {
    const r = norm(p.role);
    return r === norm(targetRole) || r === norm(selectedRole) || r === 'super admin';
  };
  let exact = (candidates || []).filter((p) => norm(p.username) === lookup || norm(p.email) === lookup);

  // Staff onboarded by the earlier version log in with the username issued on their joining form
  // (joining_submissions.onboarded_username), which was not always copied to profiles.username.
  if (exact.length === 0) {
    const { data: subs } = await supabaseAdmin
      .from('joining_submissions')
      .select('email, onboarded_username, onboarded_at')
      .ilike('onboarded_username', quoted.slice(1, -1))
      .not('onboarded_at', 'is', null)
      .limit(5);
    const emails = [...new Set((subs || [])
      .filter((s) => norm(s.onboarded_username) === lookup && s.email)
      .map((s) => norm(s.email)))];
    if (emails.length === 1) {
      const { data: byEmail } = await supabaseAdmin.from('profiles').select('*').ilike('email', emails[0]).limit(2);
      exact = (byEmail || []).filter((p) => norm(p.email) === emails[0]);
    }
  }

  const profile = exact.find(roleMatches) || null;

  if (!profile) {
    if (exact.length > 0) {
      return fail(`This account is registered as "${exact[0].role}". Please select "${exact[0].role}" from the role options.`);
    }
    return fail(`Invalid username or password for ${selectedRole}.`);
  }

  // Verify the password with Supabase Auth (bcrypt) using an isolated anon client.
  const anon = createAnonClient();
  const { data: signIn, error: signInErr } = await anon.auth.signInWithPassword({
    email: profile.email,
    password,
  });
  if (signInErr || !signIn?.session) {
    return fail(`Invalid username or password for ${selectedRole}.`);
  }

  if (profile.is_active === false) {
    await anon.auth.signOut().catch(() => {});
    return fail('Your account has been deactivated. Please contact the administrator.', 403);
  }
  if (profile.is_suspended) {
    await anon.auth.signOut().catch(() => {});
    return fail('Your account has been suspended. Please contact the administrator.', 403);
  }

  await clearAttempts(identifier);

  return {
    status: 200,
    json: {
      success: true,
      session: {
        access_token: signIn.session.access_token,
        refresh_token: signIn.session.refresh_token,
        expires_at: signIn.session.expires_at,
      },
      profile: publicProfile(profile),
      last_sign_in_at: signIn.user?.last_sign_in_at || null,
    },
  };
}

/** GET /api/auth/me — profile of the bearer-token owner. */
export async function meHandler(headers = {}) {
  const caller = await resolveRequestUser(headers);
  if (!caller) return { status: 401, json: { success: false, message: 'Not authenticated.' } };
  return { status: 200, json: { success: true, profile: publicProfile(caller.profile) } };
}

/**
 * POST /api/auth/change-password { currentPassword, newPassword }
 * Legacy `change_my_password.php`: verify the current password, require >= 6 chars, then update.
 */
export async function changePasswordHandler(headers = {}, body = {}) {
  const caller = await resolveRequestUser(headers);
  if (!caller) return { status: 401, json: { success: false, message: 'Not authenticated.' } };

  const currentPassword = String(body.currentPassword || '');
  const newPassword = String(body.newPassword || '');
  if (!currentPassword) {
    return { status: 400, json: { success: false, message: 'Please enter your current password.' } };
  }
  if (newPassword.length < 6) {
    return { status: 400, json: { success: false, message: 'New password must be at least 6 characters long.' } };
  }
  if (newPassword === currentPassword) {
    return { status: 400, json: { success: false, message: 'New password must be different from the current password.' } };
  }

  const anon = createAnonClient();
  const { error: verifyErr } = await anon.auth.signInWithPassword({
    email: caller.user.email,
    password: currentPassword,
  });
  if (verifyErr) {
    return { status: 400, json: { success: false, message: 'Current password is incorrect.' } };
  }
  await anon.auth.signOut().catch(() => {});

  const { error: updErr } = await supabaseAdmin.auth.admin.updateUserById(caller.user.id, {
    password: newPassword,
  });
  if (updErr) {
    return { status: 500, json: { success: false, message: updErr.message } };
  }
  // The IT-issued initial password is no longer valid; stop retaining it.
  await supabaseAdmin.from('profile_credentials').delete().eq('user_id', caller.user.id);
  clearTokenCache();
  return { status: 200, json: { success: true, message: 'Password updated successfully.' } };
}

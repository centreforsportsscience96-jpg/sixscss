/**
 * Request authentication helpers shared by every server entry point
 * (Express `server.js`, the Vite dev middleware and the Vercel functions).
 *
 * Legacy parity: the PHP app authorised every page from the server-side session
 * (`includes/rbac.php`). Here the session is a Supabase Auth JWT sent as
 * `Authorization: Bearer <token>`; it is verified with the service-role client
 * and the caller's profile (role / active / suspended) is loaded from `profiles`.
 */
import { createClient } from '@supabase/supabase-js';
import { supabaseAdmin, isSupabaseConfigured } from './supabase.js';

const supabaseUrl = process.env.SUPABASE_URL || process.env.VITE_SUPABASE_URL || '';
const supabaseAnonKey = process.env.SUPABASE_ANON_KEY || process.env.VITE_SUPABASE_ANON_KEY || '';

/** Roles that may use the IT console (legacy `rbac_session_has_it_console_access`). */
export const IT_CONSOLE_ROLES = ['IT Support', 'Super Admin'];
/** Roles that may create / edit staff accounts. */
export const USER_MANAGER_ROLES = ['IT Support', 'Super Admin', 'Director'];

export function hasServiceRole() {
  return Boolean(process.env.SUPABASE_SERVICE_ROLE_KEY);
}

export function getBearerToken(headers = {}) {
  const raw = headers.authorization || headers.Authorization || '';
  const match = /^Bearer\s+(.+)$/i.exec(String(raw));
  return match ? match[1].trim() : '';
}

/**
 * Supabase client that runs queries *as the caller*: anon key + caller JWT.
 * Row Level Security therefore applies exactly as it does for the browser client.
 */
export function createRequestClient(token) {
  if (!isSupabaseConfigured()) return null;
  return createClient(supabaseUrl, supabaseAnonKey, {
    auth: { persistSession: false, autoRefreshToken: false },
    global: token ? { headers: { Authorization: `Bearer ${token}` } } : {},
  });
}

/** Fresh anon client (used for password verification without touching shared state). */
export function createAnonClient() {
  if (!isSupabaseConfigured()) return null;
  return createClient(supabaseUrl, supabaseAnonKey, {
    auth: { persistSession: false, autoRefreshToken: false },
  });
}

const tokenCache = new Map(); // token -> { value, expiresAt }
const TOKEN_CACHE_MS = 30_000;

/**
 * Resolve the authenticated caller. Returns `null` for anonymous / invalid tokens.
 * @returns {Promise<null | { token: string, user: any, profile: any, role: string }>}
 */
export async function resolveRequestUser(headers = {}) {
  const token = getBearerToken(headers);
  if (!token || !isSupabaseConfigured() || !supabaseAdmin) return null;

  const cached = tokenCache.get(token);
  if (cached && cached.expiresAt > Date.now()) return cached.value;

  const { data, error } = await supabaseAdmin.auth.getUser(token);
  if (error || !data?.user) return null;

  const { data: profile } = await supabaseAdmin
    .from('profiles')
    .select('id, email, full_name, role, username, is_active, is_suspended, branch_id, branch_name, centre_head_permission, registration_id')
    .eq('id', data.user.id)
    .maybeSingle();

  const value = {
    token,
    user: data.user,
    profile: profile || null,
    role: String(profile?.role || ''),
  };
  // Deactivated / suspended accounts lose API access immediately (legacy login checks).
  const usable = profile && profile.is_active !== false && !profile.is_suspended;
  const result = usable ? value : null;
  tokenCache.set(token, { value: result, expiresAt: Date.now() + TOKEN_CACHE_MS });
  if (tokenCache.size > 500) {
    for (const [key, entry] of tokenCache) {
      if (entry.expiresAt <= Date.now()) tokenCache.delete(key);
    }
  }
  return result;
}

export function clearTokenCache() {
  tokenCache.clear();
}

export function getClientIp(req) {
  const fwd = req?.headers?.['x-forwarded-for'];
  if (fwd) return String(fwd).split(',')[0].trim();
  return String(req?.socket?.remoteAddress || req?.connection?.remoteAddress || 'unknown');
}

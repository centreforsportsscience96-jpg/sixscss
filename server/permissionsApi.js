/**
 * Per-user permissions (legacy permissions + user_permissions tables, managed from the IT console).
 *   GET /api/permissions           staff: { map: { [userId]: string[] } }
 *   PUT /api/permissions/:userId   IT Support / Super Admin: { permissions: string[] } replaces the user's set
 *
 * public.user_permissions keeps profiles.centre_head_permission in step through triggers.
 */
import { supabaseAdmin } from './supabase.js';
import { IT_CONSOLE_ROLES } from './authGuard.js';

/** Permission names offered by the IT console (legacy permissions table rows). */
export const KNOWN_PERMISSIONS = [
  'appointment_requests',
  'centre_head',
  'counsellor',
  'custom_package',
  'internship_coordinator',
  'mentor',
  'people_allocated_to_department',
];

const EXTERNAL_ROLES = ['Athlete', 'Visitor', 'Interns', 'Intern', 'Coach', 'College Coordinator'];
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const res = (status, json) => ({ status, json });

export async function listPermissionsHandler(caller) {
  if (!supabaseAdmin) return res(503, { success: false, message: 'Server is missing SUPABASE_SERVICE_ROLE_KEY.' });
  if (EXTERNAL_ROLES.includes(caller.role)) {
    const { data } = await supabaseAdmin.from('user_permissions').select('permission').eq('user_id', caller.user.id);
    return res(200, { success: true, map: { [caller.user.id]: (data || []).map((r) => r.permission).filter((p) => KNOWN_PERMISSIONS.includes(p)) }, known: KNOWN_PERMISSIONS });
  }
  const { data, error } = await supabaseAdmin.from('user_permissions').select('user_id, permission');
  if (error) return res(500, { success: false, message: error.message });
  const map = {};
  for (const r of data || []) if (KNOWN_PERMISSIONS.includes(r.permission)) (map[r.user_id] ||= []).push(r.permission);
  return res(200, { success: true, map, known: KNOWN_PERMISSIONS });
}

export async function setPermissionsHandler(caller, userId, body = {}) {
  if (!supabaseAdmin) return res(503, { success: false, message: 'Server is missing SUPABASE_SERVICE_ROLE_KEY.' });
  if (!IT_CONSOLE_ROLES.includes(caller.role)) return res(403, { success: false, message: 'Only IT Support or Super Admin can change permissions.' });
  if (!UUID.test(String(userId))) return res(400, { success: false, message: 'Invalid user.' });
  const wanted = [...new Set((Array.isArray(body.permissions) ? body.permissions : []).map((p) => String(p).trim()))];
  const unknown = wanted.filter((p) => !KNOWN_PERMISSIONS.includes(p));
  if (unknown.length) return res(400, { success: false, message: `Unknown permission: ${unknown.join(', ')}` });
  const { data: profile } = await supabaseAdmin.from('profiles').select('id, role').eq('id', userId).maybeSingle();
  if (!profile) return res(404, { success: false, message: 'User not found.' });
  if (EXTERNAL_ROLES.includes(profile.role) && wanted.length) {
    return res(400, { success: false, message: `${profile.role} logins cannot hold staff permissions.` });
  }
  if (wanted.includes('mentor') && profile.role !== 'Specialist') {
    return res(400, { success: false, message: 'The mentor permission is for Specialist accounts (legacy mentor rotation).' });
  }
  const { data: current, error } = await supabaseAdmin.from('user_permissions').select('permission').eq('user_id', userId);
  if (error) return res(500, { success: false, message: error.message });
  const have = (current || []).map((r) => r.permission);
  const remove = have.filter((p) => !wanted.includes(p));
  const add = wanted.filter((p) => !have.includes(p));
  if (remove.length) {
    const { error: e } = await supabaseAdmin.from('user_permissions').delete().eq('user_id', userId).in('permission', remove);
    if (e) return res(500, { success: false, message: e.message });
  }
  if (add.length) {
    const { error: e } = await supabaseAdmin.from('user_permissions').insert(add.map((permission) => ({ user_id: userId, permission, granted_by: caller.user.id })));
    if (e) return res(500, { success: false, message: e.message });
  }
  return res(200, { success: true, message: 'Permissions saved.', permissions: wanted });
}

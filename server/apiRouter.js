/**
 * Single API router shared by Express (`server.js`), the Vite dev middleware
 * (`vite.config.ts`) and the Vercel functions (`api/**`), so authorisation is
 * enforced identically in every environment.
 *
 *   /api/auth/login            POST  public (lockout-protected)
 *   /api/auth/me               GET   bearer
 *   /api/auth/change-password  POST  bearer
 *   /api/users[/:id]           GET bearer · POST/PUT/DELETE IT Support / Super Admin / Director
 *   /api/db/status             GET   IT Support / Super Admin
 *   /api/db/:table[/:id]       CRUD executed as the caller (RLS applies; anon for public forms)
 *   /api/clinical/open         POST  staff; checks and logs access to one patient's clinical file (403 if refused)
 *   /api/onboard               POST  IT Support / Super Admin / Admin-Front Desk (portal logins)
 *   /api/portal/summary        GET   Athlete / Visitor (own registration only)
 *   /api/portal/slots          GET   Athlete / Visitor (legacy get_appointment_slots.php)
 *   /api/portal/appointment-request  POST  Athlete / Visitor
 *   /api/portal/extension-response   POST  Athlete / Visitor
 *   /api/portal/cancel               POST  Athlete / Visitor (own allotted session)
 *   /api/coach-registration    POST  public (legacy coach_registration_form.php)
 *   /api/pincode/:pin          GET   public
 *   /api/register              POST  public registration form, all categories (legacy submit_data.php)
 *   /api/intern/:action        GET/POST  internship programme (guards per action in server/internApi.js)
 *   /api/permissions[/:userId] GET staff · PUT IT Support / Super Admin (per-user permissions)
 */
import {
  getTablesStatus,
  getTableRecords,
  insertTableRecord,
  updateTableRecord,
  deleteTableRecord,
} from './dbApi.js';
import {
  getUsersFromSupabase,
  createUserInSupabase,
  updateUserInSupabase,
  deleteUserFromSupabase,
} from './userApi.js';
import { lookupIndianPincode } from './pincodeApi.js';
import { loginHandler, meHandler, changePasswordHandler } from './authApi.js';
import { onboardHandler } from './onboardApi.js';
import { submitCoachRegistrationHandler } from './coachApi.js';
import { internApiHandler, publicRegistrationHandler } from './internApi.js';
import { listPermissionsHandler, setPermissionsHandler } from './permissionsApi.js';
import {
  PORTAL_ROLES,
  portalSummaryHandler,
  submitAppointmentRequestHandler,
  respondSessionExtensionHandler,
  cancelPortalSessionHandler,
  portalSlotsHandler,
} from './portalApi.js';
import {
  resolveRequestUser,
  createRequestClient,
  getBearerToken,
  IT_CONSOLE_ROLES,
  USER_MANAGER_ROLES,
  clearTokenCache,
} from './authGuard.js';

/** Legacy: it_athlete_visitors.php (IT console) and process_payment.php (Admin / Front Desk). */
const ONBOARDING_ROLES = [...IT_CONSOLE_ROLES, 'Admin', 'Admin/Frontdesk', 'Admin / Front Desk', 'Frontdesk', 'Front Desk'];

const TABLE_NAME = /^[a-z_][a-z0-9_]{0,62}$/;
/** Never reachable through the generic table API, whatever the caller's role. */
const BLOCKED_TABLES = new Set(['login_attempts', 'profile_credentials']);

/** Tables holding one patient's data, with the column that names the patient. */
const PATIENT_COLUMN = {
  registrations: 'id',
  session_allocations: 'registration_id',
  physio_cases: 'athlete_id',
  physio_session_reports: null,
  snc_session_reports: 'athlete_id',
  biomech_cases: 'athlete_id',
  psychology_session_reports: 'athlete_id',
  nutrition_session_reports: 'athlete_id',
  nutrition_dietary_recalls: 'registration_id',
  counselling_notes: 'registration_id',
  programmes: 'athlete_id',
  patient_packages: 'registration_id',
};
const NO_ACCESS = 'You do not have access to this record.';

/**
 * Row security hides records instead of refusing them. When a specialist asks for one named patient or
 * record and may not see it, answer 403 rather than an empty success.
 */
async function isRefusedLookup(db, caller, table, eq, rowCount) {
  if (rowCount > 0 || !caller || !/specialist/i.test(caller.role) || !(table in PATIENT_COLUMN)) return false;
  if (eq?.id !== undefined) return true;
  const patientId = Number(eq?.[PATIENT_COLUMN[table]]);
  if (!(patientId > 0)) return false;
  const { data, error } = await db.rpc('app_can_access_patient', { p_registration_id: patientId });
  return !error && data === false;
}

const json = (status, body) => ({ status, json: body });
const denied = (message = 'Not authorised.') => json(403, { success: false, message });
const unauthenticated = () => json(401, { success: false, message: 'Authentication required. Please sign in again.' });

function parseDbQuery(queryString) {
  const params = new URLSearchParams(queryString || '');
  const options = {};
  if (params.get('select')) options.select = params.get('select');
  if (params.get('orderBy')) options.orderBy = params.get('orderBy');
  if (params.get('ascending')) options.ascending = params.get('ascending') === 'true';
  if (params.get('limit')) options.limit = parseInt(params.get('limit') || '100', 10);
  const eq = {};
  params.forEach((val, key) => {
    if (key.startsWith('eq_')) eq[key.slice(3)] = val;
  });
  if (Object.keys(eq).length > 0) options.eq = eq;
  return { options, onConflict: params.get('onConflict') || '' };
}

/**
 * @param {{ method: string, url: string, headers: Record<string,string>, body?: any, ip?: string }} req
 * @returns {Promise<null | { status: number, json: any }>} null when the path is not an API route
 */
export async function handleApiRequest(req) {
  const method = String(req.method || 'GET').toUpperCase();
  const [path, queryString] = String(req.url || '').split('?');
  const parts = path.split('/').filter(Boolean); // ['api', area, ...]
  if (parts[0] !== 'api') return null;
  const area = parts[1];
  const headers = req.headers || {};

  try {
    // ---------------------------------------------------------------- auth
    if (area === 'auth') {
      const action = parts[2];
      if (action === 'login' && method === 'POST') return await loginHandler(req.body || {}, req.ip || 'unknown');
      if (action === 'me' && method === 'GET') return await meHandler(headers);
      if (action === 'change-password' && method === 'POST') return await changePasswordHandler(headers, req.body || {});
      return json(404, { success: false, message: 'Unknown auth endpoint.' });
    }

    // --------------------------------------------------------------- users
    if (area === 'users') {
      const caller = await resolveRequestUser(headers);
      if (!caller) return unauthenticated();
      const userId = parts[2];
      const isManager = USER_MANAGER_ROLES.includes(caller.role);

      if (method === 'GET') {
        // Staff directory is needed by every signed-in role; credentials only for the IT console.
        const result = await getUsersFromSupabase({ includeCredentials: IT_CONSOLE_ROLES.includes(caller.role) });
        return json(result.success ? 200 : 500, result);
      }
      if (method === 'POST') {
        if (!isManager) return denied('Only IT Support, Super Admin or Director can create user accounts.');
        const body = req.body || {};
        if (['Super Admin', 'IT Support'].includes(String(body.role || '')) && !IT_CONSOLE_ROLES.includes(caller.role)) {
          return denied('Only IT Support or Super Admin can create IT Support / Super Admin accounts.');
        }
        const result = await createUserInSupabase(body);
        return json(result.success ? 201 : 400, result);
      }
      if (method === 'PUT') {
        if (!userId) return json(400, { success: false, message: 'User ID is required' });
        const body = { ...(req.body || {}) };
        if (!isManager) {
          // Self-service may only touch harmless profile fields; passwords go through change-password.
          if (userId !== caller.user.id) return denied();
          const allowed = {};
          for (const key of ['full_name', 'phone', 'last_login']) if (key in body) allowed[key] = body[key];
          const result = await updateUserInSupabase(userId, allowed);
          return json(result.success ? 200 : 400, result);
        }
        if (body.role && ['Super Admin', 'IT Support'].includes(String(body.role)) && !IT_CONSOLE_ROLES.includes(caller.role)) {
          return denied('Only IT Support or Super Admin can grant IT Support / Super Admin roles.');
        }
        const result = await updateUserInSupabase(userId, body);
        clearTokenCache();
        return json(result.success ? 200 : 400, result);
      }
      if (method === 'DELETE') {
        if (!IT_CONSOLE_ROLES.includes(caller.role)) return denied('Only IT Support or Super Admin can delete user accounts.');
        if (!userId) return json(400, { success: false, message: 'User ID is required' });
        if (userId === caller.user.id) return denied('You cannot delete your own account.');
        const result = await deleteUserFromSupabase(userId);
        clearTokenCache();
        return json(result.success ? 200 : 400, result);
      }
      return json(405, { success: false, message: `Method ${method} Not Allowed` });
    }

    // ------------------------------------------------------------------ db
    if (area === 'db') {
      if (parts[2] === 'status' && parts.length === 3) {
        const caller = await resolveRequestUser(headers);
        if (!caller) return unauthenticated();
        if (!IT_CONSOLE_ROLES.includes(caller.role)) return denied();
        return json(200, await getTablesStatus());
      }

      const table = parts[2];
      const id = parts[3];
      if (!table || !TABLE_NAME.test(table)) return json(400, { success: false, message: 'Valid table name is required' });
      if (BLOCKED_TABLES.has(table)) return denied();

      const token = getBearerToken(headers);
      let caller = null;
      if (token) {
        // Reject expired/forged tokens explicitly instead of silently downgrading to anon.
        caller = await resolveRequestUser(headers);
        if (!caller) return unauthenticated();
      }
      // Queries run as the caller (or anon) so Row Level Security decides access.
      const db = createRequestClient(token);
      const { options, onConflict } = parseDbQuery(queryString);

      if (method === 'GET') {
        const result = await getTableRecords(table, options, db);
        if (result.denied) return denied(NO_ACCESS);
        if (result.success && (await isRefusedLookup(db, caller, table, options.eq, result.data.length))) return denied(NO_ACCESS);
        return json(result.success ? 200 : 500, result);
      }
      if (method === 'POST') {
        const result = await insertTableRecord(table, req.body, token ? onConflict : '', db, { returnRows: Boolean(token) });
        if (result.denied) return json(403, result);
        return json(result.success ? 201 : 400, result);
      }
      if (method === 'PUT') {
        if (!id) return json(400, { success: false, message: 'ID is required for update' });
        const result = await updateTableRecord(table, id, req.body || {}, db);
        if (result.denied) return json(403, result);
        if (result.success && (await isRefusedLookup(db, caller, table, { id }, result.updatedCount))) return denied(NO_ACCESS);
        return json(result.success ? 200 : 400, result);
      }
      if (method === 'DELETE') {
        if (!id) return json(400, { success: false, message: 'ID is required for delete' });
        const result = await deleteTableRecord(table, id, db);
        if (result.denied) return json(403, result);
        return json(result.success ? 200 : 400, result);
      }
      return json(405, { success: false, message: `Method ${method} Not Allowed` });
    }

    // ------------------------------------------------------------ clinical
    if (area === 'clinical' && parts[2] === 'open') {
      if (method !== 'POST') return json(405, { success: false, message: `Method ${method} Not Allowed` });
      const caller = await resolveRequestUser(headers);
      if (!caller) return unauthenticated();
      const patientId = Number(req.body?.registration_id);
      if (!Number.isInteger(patientId) || patientId <= 0) return json(400, { success: false, message: 'A patient is required.' });
      // The database decides from the caller's own login; nothing else sent by the browser is trusted.
      const { data, error } = await createRequestClient(getBearerToken(headers)).rpc('app_open_patient_record', {
        p_registration_id: patientId,
        p_kind: String(req.body?.kind || ''),
      });
      if (error) return json(503, { success: false, message: 'The access check is not available.' });
      return data === true ? json(200, { success: true }) : denied(NO_ACCESS);
    }

    // ------------------------------------------------------------- onboard
    if (area === 'onboard' && parts.length === 2) {
      if (method !== 'POST') return json(405, { success: false, message: `Method ${method} Not Allowed` });
      const caller = await resolveRequestUser(headers);
      if (!caller) return unauthenticated();
      if (!ONBOARDING_ROLES.includes(caller.role)) return denied('Only IT Support, Super Admin or Front Desk can manage portal access.');
      const result = await onboardHandler(req.body || {});
      clearTokenCache();
      return result;
    }

    // -------------------------------------------------------------- portal
    if (area === 'portal') {
      const caller = await resolveRequestUser(headers);
      if (!caller) return unauthenticated();
      if (!PORTAL_ROLES.includes(caller.role)) return denied('The athlete portal is only available to athlete and visitor logins.');
      const action = parts[2];
      if (action === 'summary' && method === 'GET') return await portalSummaryHandler(caller);
      if (action === 'slots' && method === 'GET') return await portalSlotsHandler(queryString);
      if (action === 'appointment-request' && method === 'POST') return await submitAppointmentRequestHandler(caller, req.body || {});
      if (action === 'extension-response' && method === 'POST') return await respondSessionExtensionHandler(caller, req.body || {});
      if (action === 'cancel' && method === 'POST') return await cancelPortalSessionHandler(caller, req.body || {});
      return json(404, { success: false, message: 'Unknown portal endpoint.' });
    }

    // -------------------------------------------------- coach registration
    if (area === 'coach-registration' && parts.length === 2) {
      if (method !== 'POST') return json(405, { success: false, message: `Method ${method} Not Allowed` });
      return await submitCoachRegistrationHandler(req.body || {});
    }

    // ------------------------------------------------------------ register
    if (area === 'register' && parts.length === 2) {
      if (method !== 'POST') return json(405, { success: false, message: `Method ${method} Not Allowed` });
      return await publicRegistrationHandler(req.body || {});
    }

    // -------------------------------------------------------------- intern
    if (area === 'intern' && parts.length === 3) {
      const caller = await resolveRequestUser(headers);
      return await internApiHandler({
        action: parts[2],
        method,
        caller,
        body: req.body || {},
        query: Object.fromEntries(new URLSearchParams(queryString || '')),
      });
    }

    // --------------------------------------------------------- permissions
    if (area === 'permissions') {
      const caller = await resolveRequestUser(headers);
      if (!caller) return unauthenticated();
      if (method === 'GET' && parts.length === 2) return await listPermissionsHandler(caller);
      if (method === 'PUT' && parts.length === 3) return await setPermissionsHandler(caller, parts[2], req.body || {});
      return json(404, { success: false, message: 'Unknown permissions endpoint.' });
    }

    // ------------------------------------------------------------- pincode
    if (area === 'pincode' && method === 'GET') {
      const result = await lookupIndianPincode(parts[2] || '');
      return json(result.success ? 200 : 404, result);
    }

    return null;
  } catch (err) {
    console.error(`API ${method} ${path} error:`, err);
    return json(500, { success: false, message: err?.message || 'Server error' });
  }
}

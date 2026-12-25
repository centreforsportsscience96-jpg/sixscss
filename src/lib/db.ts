import { supabase, isSupabaseConfigured } from './supabase';

/**
 * Universal Database Client for Centre for Sports Science
 * Backed by Supabase PostgreSQL (via backend service-role API or direct Supabase client)
 */

export interface QueryOptions {
  select?: string;
  orderBy?: string;
  ascending?: boolean;
  limit?: number;
  eq?: Record<string, string | number | boolean>;
}

export interface TableQueryResult<T = any> {
  success: boolean;
  data: T[];
  error?: string;
}

export interface DbStatusResponse {
  success: boolean;
  configured: boolean;
  total: number;
  liveCount: number;
  missingCount: number;
  tables: Array<{
    name: string;
    status: 'live' | 'missing' | 'error' | 'unconfigured';
    count: number;
    error: string | null;
  }>;
}

/**
 * Headers carrying the signed-in user's Supabase access token. The server runs every
 * /api/db query as this user, so Row Level Security applies (legacy rbac.php parity).
 */
export async function getAuthHeaders(): Promise<Record<string, string>> {
  if (!isSupabaseConfigured) return {};
  try {
    const { data } = await supabase.auth.getSession();
    const token = data?.session?.access_token;
    return token ? { Authorization: `Bearer ${token}` } : {};
  } catch {
    return {};
  }
}

/** fetch() for the app's own /api routes with the caller's credentials attached. */
export async function authFetch(input: string, init: RequestInit = {}): Promise<Response> {
  const auth = await getAuthHeaders();
  const headers = { ...(init.headers as Record<string, string> | undefined), ...auth };
  return fetch(input, { ...init, headers });
}

function buildQueryParams(options: QueryOptions = {}): string {
  const params = new URLSearchParams();
  if (options.select) params.append('select', options.select);
  if (options.orderBy) params.append('orderBy', options.orderBy);
  if (options.ascending !== undefined) params.append('ascending', String(options.ascending));
  if (options.limit) params.append('limit', String(options.limit));
  if (options.eq) {
    Object.entries(options.eq).forEach(([col, val]) => {
      if (val !== undefined) params.append(`eq_${col}`, String(val));
    });
  }
  const str = params.toString();
  return str ? `?${str}` : '';
}

/**
 * Get all records from a table WITH explicit success flag
 * (so callers can tell 0-row DB responses apart from failed/offline responses)
 */
export async function apiGetTableResult<T = any>(
  table: string,
  options: QueryOptions = {}
): Promise<TableQueryResult<T>> {
  let apiError: string | undefined;

  // 1. Try server backend API
  try {
    const qs = buildQueryParams(options);
    const res = await authFetch(`/api/db/${table}${qs}`);
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success && Array.isArray(data.data)) {
      return { success: true, data: data.data as T[] };
    }
    // A refusal is final: asking Supabase directly would only hide it
    if (res.status === 403) return { success: false, data: [], error: data?.message };
    if (data?.message) {
      apiError = data.message;
    }
  } catch (err: any) {
    apiError = err?.message;
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      let query = supabase.from(table).select(options.select || '*');
      if (options.eq) {
        Object.entries(options.eq).forEach(([col, val]) => {
          if (val !== undefined) query = query.eq(col, val);
        });
      }
      if (options.orderBy) {
        query = query.order(options.orderBy, { ascending: options.ascending ?? false });
      }
      if (options.limit) {
        query = query.limit(options.limit);
      }
      const { data, error } = await query;
      if (!error && data) {
        return { success: true, data: data as T[] };
      }
      if (error) {
        console.warn(`Supabase read error on ${table}:`, error.message);
        return { success: false, data: [], error: error.message };
      }
    } catch (err: any) {
      console.warn(`Supabase read error on ${table}:`, err);
      return { success: false, data: [], error: err?.message || apiError };
    }
  }

  return { success: false, data: [], error: apiError || 'Database unavailable' };
}

/**
 * Get all records from a table
 */
export async function apiGetTable<T = any>(table: string, options: QueryOptions = {}): Promise<T[]> {
  const res = await apiGetTableResult<T>(table, options);
  return res.data;
}

function extractMissingColumn(error: any): string | null {
  const msg = error?.message || '';
  const m = msg.match(/Could not find the '([^']+)' column/i);
  return m ? m[1] : null;
}

function sanitizeRecordForDb<T extends Record<string, any>>(record: T): T {
  if (!record || typeof record !== 'object') return record;
  const sanitized: Record<string, any> = { ...record };

  const nullableFields = [
    'joining_date', 'dob', 'onboarded_at', 'created_at', 'updated_at',
    'user_id', 'holiday_date', 'clock_in', 'clock_out', 'session_date',
    'start_date', 'end_date', 'reg_date', 'expense_date', 'payment_date',
    'initial_password', 'onboarded_role', 'onboarded_branch', 'onboarded_username',
  ];

  for (const field of nullableFields) {
    if (field in sanitized && (sanitized[field] === '' || sanitized[field] === undefined)) {
      sanitized[field] = null;
    }
  }

  const numericFields = [
    'branch_id', 'department_id', 'total_sessions', 'consumed_sessions',
    'price', 'latitude', 'longitude',
  ];
  for (const field of numericFields) {
    if (field in sanitized && (sanitized[field] === '' || sanitized[field] === undefined)) {
      sanitized[field] = null;
    }
  }

  return sanitized as T;
}

/**
 * Insert or upsert record(s) into a table
 */
export async function apiInsertRecord<T = any>(
  table: string,
  record: any,
  insertOptions: { onConflict?: string } = {}
): Promise<{ success: boolean; data?: T; error?: string }> {
  let apiError: string | undefined;

  // 1. Try server backend API
  try {
    const qs = insertOptions.onConflict
      ? `?onConflict=${encodeURIComponent(insertOptions.onConflict)}`
      : '';
    const res = await authFetch(`/api/db/${table}${qs}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(record),
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success) {
      return { success: true, data: Array.isArray(data.data) ? data.data[0] : data.data };
    }
    // A refusal is final: asking Supabase directly would only hide it
    if (res.status === 403) return { success: false, error: data?.message || 'You do not have access to this record.' };
    if (data?.message) {
      apiError = data.message;
      console.error(`[DB] POST /api/db/${table} failed:`, apiError);
    }
  } catch (err: any) {
    apiError = err?.message;
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      const rawPayload = Array.isArray(record) ? record : [record];
      let payload = rawPayload.map(sanitizeRecordForDb);
      const hasExplicitId = payload.every((r) => r && r.id !== undefined && r.id !== null);
      const conflictTarget = insertOptions.onConflict || (hasExplicitId ? 'id' : '');

      const runBuilder = async (rows: any[]) => {
        const builder = conflictTarget
          ? supabase.from(table).upsert(rows, { onConflict: conflictTarget }).select()
          : supabase.from(table).insert(rows).select();
        return await builder;
      };

      let { data, error } = await runBuilder(payload);
      for (let attempt = 0; error && attempt < 5; attempt++) {
        const badCol = extractMissingColumn(error);
        if (!badCol) break;
        payload = payload.map((row) => {
          if (!row || typeof row !== 'object' || !(badCol in row)) return row;
          const copy = { ...row };
          delete copy[badCol];
          return copy;
        });
        const retry = await runBuilder(payload);
        data = retry.data;
        error = retry.error;
      }

      if (error) {
        console.error(`[DB] Supabase insert on ${table} failed:`, error.message);
        return { success: false, error: error.message };
      }
      return { success: true, data: data?.[0] as T };
    } catch (err: any) {
      return { success: false, error: err?.message || apiError || 'Insert failed' };
    }
  }

  return { success: false, error: apiError || 'Database unavailable' };
}

/**
 * Update a record in a table by ID
 */
export async function apiUpdateRecord<T = any>(
  table: string,
  id: string | number,
  updates: any
): Promise<{ success: boolean; data?: T; updatedCount?: number; error?: string }> {
  let apiError: string | undefined;

  // 1. Try server backend API
  try {
    const res = await authFetch(`/api/db/${table}/${encodeURIComponent(String(id))}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(updates),
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success) {
      const updatedCount =
        typeof data.updatedCount === 'number'
          ? data.updatedCount
          : Array.isArray(data.data)
            ? data.data.length
            : data.data
              ? 1
              : 0;
      return {
        success: true,
        data: Array.isArray(data.data) ? data.data[0] : data.data,
        updatedCount,
      };
    }
    // A refusal is final: asking Supabase directly would only hide it
    if (res.status === 403) return { success: false, error: data?.message || 'You do not have access to this record.' };
    if (data?.message) {
      apiError = data.message;
      console.error(`[DB] PUT /api/db/${table}/${id} failed:`, apiError);
    }
  } catch (err: any) {
    apiError = err?.message;
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      let safeUpdates = sanitizeRecordForDb(updates);
      let { data, error } = await supabase.from(table).update(safeUpdates).eq('id', id).select();

      for (let attempt = 0; error && attempt < 5; attempt++) {
        const badCol = extractMissingColumn(error);
        if (!badCol || !(badCol in safeUpdates)) break;
        const copy = { ...safeUpdates };
        delete copy[badCol];
        safeUpdates = copy;
        if (Object.keys(safeUpdates).length === 0) break;
        const retry = await supabase.from(table).update(safeUpdates).eq('id', id).select();
        data = retry.data;
        error = retry.error;
      }

      if (error) {
        console.error(`[DB] Supabase update on ${table}/${id} failed:`, error.message);
        return { success: false, error: error.message };
      }
      const updatedCount = Array.isArray(data) ? data.length : 0;
      return { success: true, data: data?.[0] as T, updatedCount };
    } catch (err: any) {
      return { success: false, error: err?.message || apiError || 'Update failed' };
    }
  }

  return { success: false, error: apiError || 'Database unavailable' };
}

/**
 * Delete a record from a table by ID
 */
export async function apiDeleteRecord(
  table: string,
  id: string | number
): Promise<{ success: boolean; error?: string }> {
  let apiError: string | undefined;

  // 1. Try server backend API
  try {
    const res = await authFetch(`/api/db/${table}/${encodeURIComponent(String(id))}`, {
      method: 'DELETE',
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success) {
      return { success: true };
    }
    // A refusal is final: asking Supabase directly would only hide it
    if (res.status === 403) return { success: false, error: data?.message || 'You do not have access to this record.' };
    if (data?.message) {
      apiError = data.message;
      console.error(`[DB] DELETE /api/db/${table}/${id} failed:`, apiError);
    }
  } catch (err: any) {
    apiError = err?.message;
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      const { error } = await supabase.from(table).delete().eq('id', id);
      if (error) {
        console.error(`[DB] Supabase delete on ${table}/${id} failed:`, error.message);
        return { success: false, error: error.message };
      }
      return { success: true };
    } catch (err: any) {
      return { success: false, error: err?.message || apiError || 'Delete failed' };
    }
  }

  return { success: false, error: apiError || 'Database unavailable' };
}

/**
 * Load a named JSON setting from public.app_settings in Supabase
 */
export async function apiLoadAppSetting<T = any>(
  settingKey: string
): Promise<{ success: boolean; found: boolean; value: T | null }> {
  const res = await apiGetTableResult<{ setting_key: string; setting_value: T }>('app_settings', {
    eq: { setting_key: settingKey },
    limit: 1,
  });
  if (!res.success) {
    return { success: false, found: false, value: null };
  }
  const row = res.data[0];
  if (!row) {
    return { success: true, found: false, value: null };
  }
  return { success: true, found: true, value: row.setting_value };
}

/**
 * Save (upsert) a named JSON setting into public.app_settings in Supabase
 */
export async function apiSaveAppSetting<T = any>(
  settingKey: string,
  settingValue: T
): Promise<{ success: boolean; error?: string }> {
  const res = await apiInsertRecord(
    'app_settings',
    {
      setting_key: settingKey,
      setting_value: settingValue,
      updated_at: new Date().toISOString(),
    },
    { onConflict: 'setting_key' }
  );
  return { success: res.success, error: res.error };
}

/**
 * Get live database tables status and row counts
 */
export async function apiGetDbStatus(): Promise<DbStatusResponse> {
  try {
    const res = await authFetch('/api/db/status');
    if (res.ok) {
      return await res.json();
    }
  } catch {
    // Fallback if backend API is not responding
  }

  return {
    success: false,
    configured: isSupabaseConfigured,
    total: 55,
    liveCount: 0,
    missingCount: 55,
    tables: [],
  };
}

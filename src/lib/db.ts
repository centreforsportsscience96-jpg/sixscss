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
    const res = await fetch(`/api/db/${table}${qs}`);
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success && Array.isArray(data.data)) {
      return { success: true, data: data.data as T[] };
    }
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
    const res = await fetch(`/api/db/${table}${qs}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(record),
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success) {
      return { success: true, data: Array.isArray(data.data) ? data.data[0] : data.data };
    }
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
      const payload = Array.isArray(record) ? record : [record];
      const hasExplicitId = payload.every((r) => r && r.id !== undefined && r.id !== null);
      const conflictTarget = insertOptions.onConflict || (hasExplicitId ? 'id' : '');
      const builder = conflictTarget
        ? supabase.from(table).upsert(payload, { onConflict: conflictTarget }).select()
        : supabase.from(table).insert(payload).select();
      const { data, error } = await builder;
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
): Promise<{ success: boolean; data?: T; error?: string }> {
  let apiError: string | undefined;

  // 1. Try server backend API
  try {
    const res = await fetch(`/api/db/${table}/${encodeURIComponent(String(id))}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(updates),
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success) {
      return { success: true, data: Array.isArray(data.data) ? data.data[0] : data.data };
    }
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
      const { data, error } = await supabase.from(table).update(updates).eq('id', id).select();
      if (error) {
        console.error(`[DB] Supabase update on ${table}/${id} failed:`, error.message);
        return { success: false, error: error.message };
      }
      return { success: true, data: data?.[0] as T };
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
    const res = await fetch(`/api/db/${table}/${encodeURIComponent(String(id))}`, {
      method: 'DELETE',
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success) {
      return { success: true };
    }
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
    const res = await fetch('/api/db/status');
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

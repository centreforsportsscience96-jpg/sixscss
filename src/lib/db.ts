import { supabase, isSupabaseConfigured } from './supabase';

/**
 * Universal Database Client for Centre for Sports Science
 * Backed by Supabase PostgreSQL (via backend service-role API or direct Supabase client)
 */

interface QueryOptions {
  select?: string;
  orderBy?: string;
  ascending?: boolean;
  limit?: number;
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
 * Get all records from a table
 */
export async function apiGetTable<T = any>(table: string, options: QueryOptions = {}): Promise<T[]> {
  // 1. Try server backend API
  try {
    const params = new URLSearchParams();
    if (options.select) params.append('select', options.select);
    if (options.orderBy) params.append('orderBy', options.orderBy);
    if (options.ascending !== undefined) params.append('ascending', String(options.ascending));
    if (options.limit) params.append('limit', String(options.limit));

    const qs = params.toString() ? `?${params.toString()}` : '';
    const res = await fetch(`/api/db/${table}${qs}`);
    if (res.ok) {
      const data = await res.json();
      if (data.success && Array.isArray(data.data)) {
        return data.data;
      }
    }
  } catch {
    // Backend API unavailable, fall back to direct Supabase client
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      let query = supabase.from(table).select(options.select || '*');
      if (options.orderBy) {
        query = query.order(options.orderBy, { ascending: options.ascending ?? false });
      }
      if (options.limit) {
        query = query.limit(options.limit);
      }
      const { data, error } = await query;
      if (!error && data) {
        return data as T[];
      }
    } catch (err) {
      console.warn(`Supabase read error on ${table}:`, err);
    }
  }

  return [];
}

/**
 * Insert a record into a table
 */
export async function apiInsertRecord<T = any>(
  table: string,
  record: any
): Promise<{ success: boolean; data?: T; error?: string }> {
  // 1. Try server backend API
  try {
    const res = await fetch(`/api/db/${table}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(record)
    });
    if (res.ok) {
      const data = await res.json();
      if (data.success) {
        return { success: true, data: Array.isArray(data.data) ? data.data[0] : data.data };
      }
    }
  } catch {
    // Fall back to direct Supabase client
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      const { data, error } = await supabase.from(table).upsert([record], { onConflict: 'id' }).select();
      if (error) {
        return { success: false, error: error.message };
      }
      return { success: true, data: data?.[0] as T };
    } catch (err: any) {
      return { success: false, error: err?.message || 'Insert failed' };
    }
  }

  return { success: true, data: record };
}

/**
 * Update a record in a table by ID
 */
export async function apiUpdateRecord<T = any>(
  table: string,
  id: string | number,
  updates: any
): Promise<{ success: boolean; data?: T; error?: string }> {
  // 1. Try server backend API
  try {
    const res = await fetch(`/api/db/${table}/${encodeURIComponent(String(id))}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(updates)
    });
    if (res.ok) {
      const data = await res.json();
      if (data.success) {
        return { success: true, data: Array.isArray(data.data) ? data.data[0] : data.data };
      }
    }
  } catch {
    // Fall back to direct Supabase client
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      const { data, error } = await supabase.from(table).update(updates).eq('id', id).select();
      if (error) {
        return { success: false, error: error.message };
      }
      return { success: true, data: data?.[0] as T };
    } catch (err: any) {
      return { success: false, error: err?.message || 'Update failed' };
    }
  }

  return { success: true, data: updates };
}

/**
 * Delete a record from a table by ID
 */
export async function apiDeleteRecord(
  table: string,
  id: string | number
): Promise<{ success: boolean; error?: string }> {
  // 1. Try server backend API
  try {
    const res = await fetch(`/api/db/${table}/${encodeURIComponent(String(id))}`, {
      method: 'DELETE'
    });
    if (res.ok) {
      const data = await res.json();
      if (data.success) {
        return { success: true };
      }
    }
  } catch {
    // Fall back to direct Supabase client
  }

  // 2. Direct Supabase client fallback
  if (isSupabaseConfigured) {
    try {
      const { error } = await supabase.from(table).delete().eq('id', id);
      if (error) {
        return { success: false, error: error.message };
      }
      return { success: true };
    } catch (err: any) {
      return { success: false, error: err?.message || 'Delete failed' };
    }
  }

  return { success: true };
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
    total: 27,
    liveCount: 0,
    missingCount: 27,
    tables: []
  };
}


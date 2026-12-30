import { supabaseAdmin, isSupabaseConfigured } from './supabase.js';

export const ALL_SCHEMA_TABLES = [
  'departments',
  'branches',
  'app_roles',
  'profiles',
  'staff',
  'user_department_mapping',
  'registrations',
  'packages',
  'patient_packages',
  'session_allocations',
  'treatment_prices',
  'invoices',
  'invoice_lines',
  'expenditures',
  'group_sessions',
  'office_locations',
  'app_settings',
  'frontdesk_inventory_items',
  'physio_cases',
  'physio_session_reports',
  'snc_session_reports',
  'biomech_cases',
  'leave_requests',
  'staff_attendance',
  'staff_holidays',
  'booking_open_days',
  'cross_department_meetings',
  'it_tickets',
  'inventory_items',
  'joining_submissions',
  'messages',
  'promotions',
  'transfers',
  'appointment_requests',
  'appointment_reassignments',
  'assessment_reports',
  'audit_logs',
  'programmes',
  'report_access_grants',
  'report_unlock_requests',
  'specialist_departments',
  'system_notifications',
  'session_extensions',
  'reschedule_queue',
  'scheduler_activities',
  'counselling_notes',
  'biomech_test_catalog',
  'biomech_session_data',
  'biomech_case_analysis',
  'biomech_reports',
  'biomech_benchmarks',
  'biomech_followup_flags',
  'psychology_session_reports',
  'nutrition_session_reports',
  'nutrition_dietary_recalls',
  'report_edit_requests'
];

/**
 * Check if error indicates missing table in Supabase schema cache
 */
function isMissingTableError(error) {
  if (!error) return false;
  const msg = (error.message || '').toLowerCase();
  return (
    msg.includes('schema cache') ||
    msg.includes('relation') ||
    msg.includes('does not exist') ||
    msg.includes('not found') ||
    error.code === '42P01' ||
    error.code === 'PGRST204' ||
    error.code === 'PGRST205'
  );
}

/** Row Level Security (or one of the access triggers) refused the request. */
function isAccessDenied(error) {
  return error?.code === '42501' || /row-level security/i.test(error?.message || '');
}

/**
 * Get all records from a table
 */
export async function getTableRecords(table, options = {}, db = null) {
  if (!isSupabaseConfigured() || !db) {
    return { success: false, configured: false, message: 'Supabase is not configured' };
  }

  try {
    let query = db.from(table).select(options.select || '*');
    if (options.eq && typeof options.eq === 'object') {
      for (const [col, val] of Object.entries(options.eq)) {
        if (val !== undefined) query = query.eq(col, val);
      }
    }
    if (options.orderBy) {
      query = query.order(options.orderBy, { ascending: options.ascending ?? false });
    }
    if (options.limit) {
      query = query.limit(options.limit);
    }

    const { data, error } = await query;
    if (error) {
      return {
        success: false,
        missingTable: isMissingTableError(error),
        denied: isAccessDenied(error),
        message: error.message,
        data: []
      };
    }
    return { success: true, data: data || [] };
  } catch (err) {
    return { success: false, message: err.message, data: [] };
  }
}

/**
 * Extract unknown column name from PostgREST PGRST204 error message
 */
function extractMissingColumn(error) {
  const msg = error?.message || '';
  const m = msg.match(/Could not find the '([^']+)' column/i);
  return m ? m[1] : null;
}

/**
 * Sanitize empty strings to null for date, uuid, and numeric fields
 */
function sanitizeRecordForDb(record) {
  if (!record || typeof record !== 'object') return record;
  const sanitized = { ...record };

  const nullableFields = [
    'joining_date', 'dob', 'onboarded_at', 'created_at', 'updated_at',
    'user_id', 'holiday_date', 'clock_in', 'clock_out', 'session_date',
    'start_date', 'end_date', 'reg_date', 'expense_date', 'payment_date',
    'initial_password', 'onboarded_role', 'onboarded_branch', 'onboarded_username'
  ];

  for (const field of nullableFields) {
    if (field in sanitized && (sanitized[field] === '' || sanitized[field] === undefined)) {
      sanitized[field] = null;
    }
  }

  const numericFields = ['branch_id', 'department_id', 'total_sessions', 'consumed_sessions', 'price', 'latitude', 'longitude'];
  for (const field of numericFields) {
    if (field in sanitized && (sanitized[field] === '' || sanitized[field] === undefined)) {
      sanitized[field] = null;
    }
  }

  return sanitized;
}

/**
 * Insert or upsert record(s) into a table
 */
export async function insertTableRecord(table, recordData, onConflict = '', db = null, { returnRows = true } = {}) {
  if (!isSupabaseConfigured() || !db) {
    return { success: false, configured: false, message: 'Supabase is not configured' };
  }

  try {
    const rawPayload = Array.isArray(recordData) ? recordData : [recordData];
    let payload = rawPayload.map(sanitizeRecordForDb);
    const hasExplicitId = payload.every((row) => row && row.id !== undefined && row.id !== null);
    const conflictTarget = (onConflict || '').trim() || (hasExplicitId ? 'id' : '');

    const runBuilder = async (rows) => {
      if (!returnRows) {
        // Anonymous submissions (public forms) may insert but not read rows back under RLS.
        const res = await db.from(table).insert(rows);
        return { data: res.error ? null : rows, error: res.error };
      }
      const builder = conflictTarget
        ? db.from(table).upsert(rows, { onConflict: conflictTarget }).select()
        : db.from(table).insert(rows).select();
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
      return {
        success: false,
        missingTable: isMissingTableError(error),
        denied: isAccessDenied(error),
        message: error.message
      };
    }
    return { success: true, data };
  } catch (err) {
    return { success: false, message: err.message };
  }
}

/**
 * Update record by ID
 */
export async function updateTableRecord(table, id, updates, db = null) {
  if (!isSupabaseConfigured() || !db) {
    return { success: false, configured: false, message: 'Supabase is not configured' };
  }

  try {
    let safeUpdates = sanitizeRecordForDb(updates);
    let { data, error } = await db.from(table).update(safeUpdates).eq('id', id).select();

    for (let attempt = 0; error && attempt < 5; attempt++) {
      const badCol = extractMissingColumn(error);
      if (!badCol || !(badCol in safeUpdates)) break;
      const copy = { ...safeUpdates };
      delete copy[badCol];
      safeUpdates = copy;
      if (Object.keys(safeUpdates).length === 0) break;
      const retry = await db.from(table).update(safeUpdates).eq('id', id).select();
      data = retry.data;
      error = retry.error;
    }

    if (error) {
      return {
        success: false,
        missingTable: isMissingTableError(error),
        denied: isAccessDenied(error),
        message: error.message
      };
    }
    return { success: true, data, updatedCount: Array.isArray(data) ? data.length : 0 };
  } catch (err) {
    return { success: false, message: err.message };
  }
}

/**
 * Delete record by ID
 */
export async function deleteTableRecord(table, id, db = null) {
  if (!isSupabaseConfigured() || !db) {
    return { success: false, configured: false, message: 'Supabase is not configured' };
  }

  try {
    const { data, error } = await db.from(table).delete().eq('id', id).select('id');
    if (error) {
      return {
        success: false,
        missingTable: isMissingTableError(error),
        denied: isAccessDenied(error),
        message: error.message
      };
    }
    const deletedCount = Array.isArray(data) ? data.length : 0;
    if (deletedCount === 0) {
      return { success: false, deletedCount, message: 'Record not found or you do not have permission to delete it.' };
    }
    return { success: true, deletedCount };
  } catch (err) {
    return { success: false, message: err.message };
  }
}

/**
 * Inspect health and live status of all tables
 */
export async function getTablesStatus() {
  if (!isSupabaseConfigured() || !supabaseAdmin) {
    return {
      success: false,
      configured: false,
      total: ALL_SCHEMA_TABLES.length,
      liveCount: 0,
      missingCount: ALL_SCHEMA_TABLES.length,
      tables: ALL_SCHEMA_TABLES.map(name => ({
        name,
        status: 'unconfigured',
        count: 0,
        error: 'Supabase credentials missing'
      }))
    };
  }

  const results = await Promise.all(
    ALL_SCHEMA_TABLES.map(async (name) => {
      try {
        const { data, count, error } = await supabaseAdmin
          .from(name)
          .select('*', { count: 'exact' })
          .limit(1);

        if (error) {
          const isMissing = isMissingTableError(error);
          return {
            name,
            status: isMissing ? 'missing' : 'error',
            count: 0,
            error: error.message
          };
        }
        return {
          name,
          status: 'live',
          count: count ?? (data?.length || 0),
          error: null
        };
      } catch (err) {
        return {
          name,
          status: 'error',
          count: 0,
          error: err.message
        };
      }
    })
  );

  const liveCount = results.filter(r => r.status === 'live').length;
  const missingCount = results.filter(r => r.status === 'missing').length;

  return {
    success: true,
    configured: true,
    total: ALL_SCHEMA_TABLES.length,
    liveCount,
    missingCount,
    tables: results
  };
}

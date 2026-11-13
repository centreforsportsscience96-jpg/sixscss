import { SystemAuditLog } from '../types';
import { readLocalRecords, STORAGE_KEYS, writeLocalRecords } from './departmentHelpers';
import { isSupabaseConfigured, supabase } from './supabase';

export async function logAuditEvent(params: {
  actor_id?: string | number | null;
  actor_name: string;
  actor_role: string;
  action_type: SystemAuditLog['action_type'];
  affected_record_type: string;
  affected_record_id: string | number;
  previous_value?: any;
  new_value?: any;
  reason?: string;
}): Promise<SystemAuditLog> {
  const log: SystemAuditLog = {
    id: Date.now() + Math.floor(Math.random() * 1000),
    actor_id: params.actor_id ?? null,
    actor_name: params.actor_name,
    actor_role: params.actor_role,
    action_type: params.action_type,
    affected_record_type: params.affected_record_type,
    affected_record_id: String(params.affected_record_id),
    previous_value: params.previous_value ?? null,
    new_value: params.new_value ?? null,
    reason: params.reason || undefined,
    created_at: new Date().toISOString()
  };

  // Local Storage append
  const existing = readLocalRecords<SystemAuditLog>(STORAGE_KEYS.AUDIT_LOGS, []);
  writeLocalRecords(STORAGE_KEYS.AUDIT_LOGS, [log, ...existing].slice(0, 500));

  // Supabase PostgreSQL write
  if (isSupabaseConfigured) {
    try {
      await supabase.from('audit_logs').insert([
        {
          actor_id: typeof log.actor_id === 'string' && log.actor_id.length > 20 ? log.actor_id : null,
          actor_name: log.actor_name,
          actor_role: log.actor_role,
          action_type: log.action_type,
          affected_record_type: log.affected_record_type,
          affected_record_id: String(log.affected_record_id),
          previous_value: log.previous_value,
          new_value: log.new_value,
          reason: log.reason,
          created_at: log.created_at
        }
      ]);
    } catch (e) {
      console.warn('audit_logs Supabase write fallback:', e);
    }
  }

  return log;
}

export async function loadAuditLogs(limitCount = 100): Promise<SystemAuditLog[]> {
  const local = readLocalRecords<SystemAuditLog>(STORAGE_KEYS.AUDIT_LOGS, []);
  if (!isSupabaseConfigured) return local.slice(0, limitCount);

  try {
    const { data, error } = await supabase
      .from('audit_logs')
      .select('*')
      .order('created_at', { ascending: false })
      .limit(limitCount);

    if (!error && Array.isArray(data) && data.length > 0) {
      return data as SystemAuditLog[];
    }
  } catch {
    // Fallback below
  }
  return local.slice(0, limitCount);
}


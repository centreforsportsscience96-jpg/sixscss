/**
 * Supabase persistence for record collections the specialist workspace keeps in
 * localStorage (feature-parity audit C7).
 *
 * localStorage stays as a fast synchronous cache (existing components read it
 * synchronously); Supabase is the system of record:
 *   - every write to a synced collection is upserted to its table by `client_key`
 *     (the record's own id) with the full record in `record_payload`; a database
 *     trigger fills the relational columns (see migration 20261219000200);
 *   - after sign-in the cache is hydrated from Supabase, and records that only
 *     existed in this browser are uploaded once (protects pre-existing data);
 *   - deletions are explicit (`deleteSyncedRecord`) so a stale component list can
 *     never remove another user's records.
 */
import { supabase, isSupabaseConfigured } from './supabase';

/** localStorage key -> Supabase table. Keys mirror STORAGE_KEYS in departmentHelpers. */
export const SYNCED_COLLECTIONS: Record<string, string> = {
  sixs_physio_cases_v1: 'physio_cases',
  sixs_physio_reports_v1: 'physio_session_reports',
  sixs_snc_reports_v1: 'snc_session_reports',
  sixs_biomech_cases_v1: 'biomech_cases',
  sixs_biomech_metrics_v1: 'biomech_session_data',
  sixs_biomech_analysis_v1: 'biomech_case_analysis',
  sixs_biomech_reports_v1: 'biomech_reports',
  sixs_biomech_flags_v1: 'biomech_followup_flags',
  sixs_counselling_notes_v1: 'counselling_notes',
  sixs_appointment_requests_v1: 'appointment_requests',
  sixs_session_extensions_v1: 'session_extensions',
  sixs_scheduler_activities_v1: 'scheduler_activities',
  sixs_appointment_reassignments_v1: 'appointment_reassignments',
};

/** Parents before children so foreign keys resolve on first upload. */
const SYNC_ORDER = Object.keys(SYNCED_COLLECTIONS);

const SYNC_KEY_FIELD = '_sync_key';
const PAGE_SIZE = 1000;
const MAX_ROWS = 20000;

export function isSyncedCollection(storageKey: string): boolean {
  return Object.prototype.hasOwnProperty.call(SYNCED_COLLECTIONS, storageKey);
}

export function recordSyncKey(record: any): string | null {
  if (!record || typeof record !== 'object') return null;
  if (record.id !== undefined && record.id !== null && record.id !== '') return String(record.id);
  if (record[SYNC_KEY_FIELD]) return String(record[SYNC_KEY_FIELD]);
  return null;
}

/** Records without an id get a stable generated key the first time they are stored. */
export function ensureSyncKeys<T>(records: T[]): T[] {
  return records.map((rec: any) => {
    if (!rec || typeof rec !== 'object' || recordSyncKey(rec)) return rec;
    return {
      ...rec,
      [SYNC_KEY_FIELD]: `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`,
    };
  });
}

// ---------------------------------------------------------------- raw cache I/O
function readRaw(storageKey: string): any[] {
  try {
    const raw = localStorage.getItem(storageKey);
    const parsed = raw ? JSON.parse(raw) : [];
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

function writeRaw(storageKey: string, records: any[]): void {
  try {
    localStorage.setItem(storageKey, JSON.stringify(records));
  } catch {
    // Quota exceeded: Supabase remains the source of truth.
  }
}

// ---------------------------------------------------------------- upload queue
const pending = new Map<string, Map<string, any>>(); // storageKey -> clientKey -> record
let flushTimer: ReturnType<typeof setTimeout> | null = null;
let flushAttempts = 0;

function scheduleFlush(delayMs = 400) {
  if (flushTimer) clearTimeout(flushTimer);
  flushTimer = setTimeout(() => {
    flushTimer = null;
    void flushPending();
  }, delayMs);
}

/** Queue every new or changed record (compared with the previous cache) for upload. */
export function queueRecordUpserts(storageKey: string, previous: any[], next: any[]): void {
  if (!isSupabaseConfigured || !isSyncedCollection(storageKey)) return;
  const before = new Map<string, string>();
  for (const rec of previous) {
    const key = recordSyncKey(rec);
    if (key) before.set(key, JSON.stringify(rec));
  }
  let queued = false;
  for (const rec of next) {
    const key = recordSyncKey(rec);
    if (!key) continue;
    if (before.get(key) === JSON.stringify(rec)) continue;
    if (!pending.has(storageKey)) pending.set(storageKey, new Map());
    pending.get(storageKey)!.set(key, rec);
    queued = true;
  }
  if (queued) scheduleFlush();
}

export async function flushPending(): Promise<void> {
  if (!isSupabaseConfigured || pending.size === 0) return;
  const { data: sessionData } = await supabase.auth.getSession();
  if (!sessionData?.session) {
    scheduleFlush(5000); // keep queued until a session exists
    return;
  }
  let failed = false;
  for (const storageKey of SYNC_ORDER) {
    const batch = pending.get(storageKey);
    if (!batch || batch.size === 0) continue;
    const entries = Array.from(batch.entries());
    const rows = entries.map(([clientKey, record]) => ({ client_key: clientKey, record_payload: record }));
    const { error } = await supabase
      .from(SYNCED_COLLECTIONS[storageKey])
      .upsert(rows, { onConflict: 'client_key' });
    if (error) {
      failed = true;
      console.warn(`[recordSync] upload to ${SYNCED_COLLECTIONS[storageKey]} failed:`, error.message);
      continue;
    }
    // Only drop entries that were not modified again while the request was in flight.
    for (const [clientKey, record] of entries) {
      if (batch.get(clientKey) === record) batch.delete(clientKey);
    }
  }
  if (failed && flushAttempts < 5) {
    flushAttempts += 1;
    scheduleFlush(3000 * flushAttempts);
  } else {
    flushAttempts = 0;
  }
}

export async function deleteSyncedRecord(storageKey: string, record: any): Promise<void> {
  const key = recordSyncKey(record);
  pending.get(storageKey)?.delete(key || '');
  if (!isSupabaseConfigured || !key || !isSyncedCollection(storageKey)) return;
  const { error } = await supabase.from(SYNCED_COLLECTIONS[storageKey]).delete().eq('client_key', key);
  if (error) console.warn(`[recordSync] delete from ${SYNCED_COLLECTIONS[storageKey]} failed:`, error.message);
}

// ---------------------------------------------------------------- hydration
async function fetchCollection(table: string): Promise<{ key: string; record: any }[] | null> {
  const out: { key: string; record: any }[] = [];
  for (let from = 0; from < MAX_ROWS; from += PAGE_SIZE) {
    const { data, error } = await supabase
      .from(table)
      .select('client_key, record_payload')
      .not('client_key', 'is', null)
      .not('record_payload', 'is', null)
      .order('id', { ascending: true })
      .range(from, from + PAGE_SIZE - 1);
    if (error) {
      console.warn(`[recordSync] hydrate ${table} failed:`, error.message);
      return null;
    }
    for (const row of data || []) out.push({ key: String(row.client_key), record: row.record_payload });
    if (!data || data.length < PAGE_SIZE) break;
  }
  return out;
}

let hydrating: Promise<void> | null = null;

/**
 * Refresh every synced collection from Supabase. Records present only in this browser
 * (created before persistence existed, or while offline) are uploaded.
 */
export function hydrateSyncedCollections(): Promise<void> {
  if (!isSupabaseConfigured) return Promise.resolve();
  if (hydrating) return hydrating;
  hydrating = (async () => {
    const { data: sessionData } = await supabase.auth.getSession();
    if (!sessionData?.session) return;
    await Promise.all(
      SYNC_ORDER.map(async (storageKey) => {
        const remote = await fetchCollection(SYNCED_COLLECTIONS[storageKey]);
        if (!remote) return; // keep the cache untouched when the table cannot be read
        const local = ensureSyncKeys(readRaw(storageKey));
        const queued = pending.get(storageKey);
        const remoteKeys = new Set(remote.map((r) => r.key));
        const merged: any[] = [];
        const toUpload: any[] = [];
        for (const { key, record } of remote) {
          // An edit made here but not uploaded yet wins over the server copy.
          merged.push(queued?.get(key) ?? record);
        }
        for (const rec of local) {
          const key = recordSyncKey(rec);
          if (key && !remoteKeys.has(key)) {
            merged.push(rec);
            toUpload.push(rec);
          }
        }
        writeRaw(storageKey, merged);
        if (toUpload.length > 0) queueRecordUpserts(storageKey, [], toUpload);
      })
    );
    await flushPending();
    if (typeof window !== 'undefined') window.dispatchEvent(new CustomEvent('sixs-records-hydrated'));
  })().finally(() => {
    hydrating = null;
  });
  return hydrating;
}

/**
 * Called on sign-out: upload anything still queued, then remove cached clinical
 * records from this browser. If something could not be uploaded, the cache is kept
 * so nothing is lost (it is retried at the next sign-in).
 */
export async function prepareSignOut(): Promise<void> {
  try {
    await flushPending();
  } catch {
    // fall through: unsent records keep the cache
  }
  const unsent = Array.from(pending.values()).some((batch) => batch.size > 0);
  if (unsent) return;
  for (const storageKey of SYNC_ORDER) {
    try {
      localStorage.removeItem(storageKey);
    } catch {
      // ignore
    }
  }
}

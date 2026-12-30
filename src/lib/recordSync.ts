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

/** Store records the caller has already saved to (or read from) the database, without uploading them again. */
export const cacheRecords = writeRaw;

// ---------------------------------------------------------------- upload queue
const pending = new Map<string, Map<string, any>>(); // storageKey -> clientKey -> record
/** Copies found only in this browser: dropped if the database refuses them. Fresh edits are kept and reported. */
const leftovers = new Set<string>(); // `${storageKey}|${clientKey}`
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
    leftovers.delete(`${storageKey}|${key}`);
    queued = true;
  }
  if (queued) scheduleFlush();
}

/** Row security said no: this account may not save this record, so retrying can never succeed. */
export function isAccessDenied(error: any): boolean {
  return error?.code === '42501' || /row-level security/i.test(error?.message || '');
}

export type UploadResult = { saved: string[]; refused: string[]; failed: string | null };

/** Upload a batch; when the database refuses it, go record by record so one refusal cannot block the others. */
export async function uploadRecords(client: any, table: string, entries: [string, any][]): Promise<UploadResult> {
  const send = async (part: [string, any][]) =>
    (
      await client
        .from(table)
        .upsert(part.map(([clientKey, record]) => ({ client_key: clientKey, record_payload: record })), {
          onConflict: 'client_key',
        })
    ).error;

  const error = await send(entries);
  if (!error) return { saved: entries.map(([key]) => key), refused: [], failed: null };
  if (!isAccessDenied(error)) return { saved: [], refused: [], failed: error.message };

  const result: UploadResult = { saved: [], refused: [], failed: null };
  for (const entry of entries) {
    const single = entries.length === 1 ? error : await send([entry]);
    if (!single) result.saved.push(entry[0]);
    else if (isAccessDenied(single)) result.refused.push(entry[0]);
    else result.failed = single.message;
  }
  return result;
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
    const result = await uploadRecords(supabase, SYNCED_COLLECTIONS[storageKey], entries);
    if (result.failed) {
      failed = true;
      console.warn(`[recordSync] upload to ${SYNCED_COLLECTIONS[storageKey]} failed:`, result.failed);
    }
    // Only drop entries that were not modified again while the request was in flight.
    const settled = new Set([...result.saved, ...result.refused]);
    for (const [clientKey, record] of entries) {
      if (settled.has(clientKey) && batch.get(clientKey) === record) batch.delete(clientKey);
    }
    if (result.refused.length > 0) {
      const old = new Set(result.refused.filter((key) => leftovers.delete(`${storageKey}|${key}`)));
      if (old.size > 0) {
        writeRaw(storageKey, readRaw(storageKey).filter((rec) => !old.has(recordSyncKey(rec) || '')));
      }
      if (old.size < result.refused.length && typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('sixs-record-refused', { detail: { storageKey } }));
      }
    }
  }
  if (failed && flushAttempts < 5) {
    flushAttempts += 1;
    scheduleFlush(3000 * flushAttempts);
  } else {
    flushAttempts = 0;
  }
}

/**
 * Save one report now and wait for the answer: the database may refuse it (locked report, someone else's report).
 * Returns why it was not saved, or null. The browser copy changes only after the database accepted it.
 */
export async function saveReportRecord(storageKey: string, record: { id?: number }): Promise<string | null> {
  if (isSupabaseConfigured) {
    await flushPending(); // the treatment case a report belongs to goes first
    const { error } = await supabase
      .from(SYNCED_COLLECTIONS[storageKey])
      .upsert({ client_key: String(record.id), record_payload: record }, { onConflict: 'client_key' });
    if (error) {
      return /row-level security/i.test(error.message) ? 'You may not write a report for this patient.' : error.message;
    }
    pending.get(storageKey)?.delete(String(record.id));
  }
  const rows = readRaw(storageKey);
  const known = rows.some((r) => Number(r.id) === Number(record.id));
  writeRaw(storageKey, known ? rows.map((r) => (Number(r.id) === Number(record.id) ? record : r)) : [record, ...rows]);
  return null;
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

/** Collections their own modules save directly; the cache only mirrors what the database lets this user read. */
const MIRRORED_COLLECTIONS: Record<string, string> = {
  sixs_psych_reports_v1: 'psychology_session_reports',
  sixs_nutrition_reports_v1: 'nutrition_session_reports',
  sixs_nutrition_recalls_v1: 'nutrition_dietary_recalls',
};
const MAX_DATABASE_ID = 2147483647;

/** Server rows, plus records that never reached the database (their temporary id is a timestamp). */
export function mirrorRows<T extends { id?: any }>(serverRows: T[], cachedRows: T[]): T[] {
  return [...serverRows, ...cachedRows.filter((r) => Number(r?.id) > MAX_DATABASE_ID)];
}

async function refreshReportCaches(): Promise<void> {
  await Promise.all(
    Object.entries(MIRRORED_COLLECTIONS).map(async ([storageKey, table]) => {
      const { data, error } = await supabase.from(table).select('*').order('created_at', { ascending: false });
      if (!error && Array.isArray(data)) writeRaw(storageKey, mirrorRows(data, readRaw(storageKey)));
    })
  );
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
        const stillQueued = new Set(queued?.keys() || []);
        if (toUpload.length > 0) queueRecordUpserts(storageKey, [], toUpload);
        for (const rec of toUpload) {
          const key = recordSyncKey(rec);
          if (key && !stillQueued.has(key)) leftovers.add(`${storageKey}|${key}`);
        }
      })
    );
    await refreshReportCaches();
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
  try {
    for (const storageKey of [...SYNC_ORDER, 'sixs_registrations_v1']) localStorage.removeItem(storageKey);
    for (const storageKey of Object.keys(MIRRORED_COLLECTIONS)) writeRaw(storageKey, mirrorRows([], readRaw(storageKey)));
  } catch {
    // ignore
  }
}

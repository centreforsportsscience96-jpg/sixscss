import assert from 'node:assert/strict';
import test from 'node:test';
import { ensureSyncKeys, isSyncedCollection, mirrorRows, recordSyncKey, SYNCED_COLLECTIONS, uploadRecords } from '../src/lib/recordSync';
import { STORAGE_KEYS } from '../src/lib/departmentHelpers';

test('every synced collection key is a real STORAGE_KEYS value', () => {
  const known = new Set(Object.values(STORAGE_KEYS));
  for (const key of Object.keys(SYNCED_COLLECTIONS)) {
    assert.ok(known.has(key as any), `${key} is not defined in STORAGE_KEYS`);
  }
});

test('collections already persisted by their own modules are not double-synced', () => {
  for (const key of [
    STORAGE_KEYS.NUTRITION_REPORTS,
    STORAGE_KEYS.PSYCH_REPORTS,
    STORAGE_KEYS.PROGRAMMES,
    STORAGE_KEYS.SPECIALIST_DEPARTMENTS,
    STORAGE_KEYS.AUDIT_LOGS,
    STORAGE_KEYS.REPORT_ACCESS_GRANTS,
    STORAGE_KEYS.REPORT_EDIT_REQUESTS,
    STORAGE_KEYS.REGISTRATIONS,
    STORAGE_KEYS.RESCHEDULE_QUEUE,
  ]) {
    assert.equal(isSyncedCollection(key), false, key);
  }
  assert.equal(isSyncedCollection(STORAGE_KEYS.PHYSIO_REPORTS), true);
  assert.equal(isSyncedCollection(STORAGE_KEYS.SNC_REPORTS), true);
});

test('recordSyncKey prefers the record id and falls back to a generated key', () => {
  assert.equal(recordSyncKey({ id: 1734000000001 }), '1734000000001');
  assert.equal(recordSyncKey({ id: 'abc' }), 'abc');
  assert.equal(recordSyncKey({ _sync_key: 'k1' }), 'k1');
  assert.equal(recordSyncKey({ case_id: 4 }), null);
  assert.equal(recordSyncKey(null), null);
});

test('ensureSyncKeys only adds keys to records without one and keeps them stable', () => {
  const withId = { id: 7, a: 1 };
  const [kept, keyed] = ensureSyncKeys([withId, { case_id: 3, fields: {} }]) as any[];
  assert.equal(kept, withId, 'records with an id are returned untouched');
  assert.ok(typeof keyed._sync_key === 'string' && keyed._sync_key.length > 4);
  const [again] = ensureSyncKeys([keyed]) as any[];
  assert.equal(again._sync_key, keyed._sync_key, 'an existing key is never regenerated');
});

const fakeTable = (refusedKeys: string[], brokenKeys: string[] = []) => ({
  from: () => ({
    upsert: async (rows: any[]) => {
      if (rows.some((r) => brokenKeys.includes(r.client_key))) return { error: { code: '08006', message: 'network' } };
      if (rows.some((r) => refusedKeys.includes(r.client_key))) return { error: { code: '42501', message: 'row-level security' } };
      return { error: null };
    },
  }),
});
const batchOf = (...keys: string[]) => keys.map((k) => [k, { id: k }] as [string, any]);

test('one refused record does not stop the others from being saved', async () => {
  const result = await uploadRecords(fakeTable(['b']), 'physio_session_reports', batchOf('a', 'b', 'c'));
  assert.deepEqual(result, { saved: ['a', 'c'], refused: ['b'], failed: null });
});

test('a connection problem is retried later, never treated as a refusal', async () => {
  const result = await uploadRecords(fakeTable([], ['a']), 'physio_session_reports', batchOf('a', 'b'));
  assert.deepEqual(result, { saved: [], refused: [], failed: 'network' });
});

test('cached reports the server no longer returns are forgotten, unsaved ones are kept', () => {
  const cached = [{ id: 5 }, { id: 9 }, { id: 1734000000001 }];
  assert.deepEqual(mirrorRows([{ id: 9 }], cached), [{ id: 9 }, { id: 1734000000001 }]);
});

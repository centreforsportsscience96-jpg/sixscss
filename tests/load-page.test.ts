import test from 'node:test';
import assert from 'node:assert/strict';
import { isMissingPageFile, loadPage } from '../src/lib/loadPage';

const missing = () => Promise.reject(new TypeError('Failed to fetch dynamically imported module: https://x/assets/A-1.js'));

function browser(online = true) {
  const store = new Map<string, string>();
  const calls: string[] = [];
  let now = 1_000_000;
  return {
    calls,
    wait: (ms: number) => (now += ms),
    tools: () => ({
      storage: { getItem: (k: string) => store.get(k) ?? null, setItem: (k: string, v: string) => void store.set(k, v) },
      online,
      now,
      beforeReload: async () => void calls.push('save'),
      reload: () => void calls.push('reload'),
    }),
  };
}
const settle = () => new Promise((r) => setTimeout(r, 5));

test('a page file removed by a new release reloads once, after saving, and never loops', async () => {
  const b = browser();
  void loadPage(missing, b.tools);
  await settle();
  assert.deepEqual(b.calls, ['save', 'reload']);

  await assert.rejects(loadPage(missing, b.tools), /dynamically imported/);
  assert.equal(b.calls.length, 2);

  b.wait(31_000); // a later release
  void loadPage(missing, b.tools);
  await settle();
  assert.equal(b.calls.length, 4);
});

test('no reload when offline, for other errors, or when the page loads', async () => {
  const off = browser(false);
  await assert.rejects(loadPage(missing, off.tools));
  const b = browser();
  await assert.rejects(loadPage(() => Promise.reject(new Error('x is undefined')), b.tools), /undefined/);
  assert.equal(await loadPage(async () => 7, b.tools), 7);
  assert.deepEqual([...off.calls, ...b.calls], []);
  assert.ok(isMissingPageFile(new Error('Importing a module script failed.')));
  assert.ok(isMissingPageFile(new Error('error loading dynamically imported module: x')));
});

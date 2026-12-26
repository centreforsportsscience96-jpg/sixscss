import assert from 'node:assert/strict';
import { readdirSync } from 'node:fs';
import path from 'node:path';
import { describe, it } from 'node:test';
import { pathToFileURL } from 'node:url';

const apiDir = path.resolve('api');
const files = (readdirSync(apiDir, { recursive: true }) as string[])
  .map((f) => f.replace(/\\/g, '/'))
  .filter((f) => f.endsWith('.js'));

/** The file Vercel runs for a path: an exact name first, then a [param] file in the same folder. */
function fileFor(url: string): string | undefined {
  const parts = url.replace('/api/', '').split('/');
  const folder = parts.slice(0, -1).join('/');
  const inFolder = files.filter((f) => (path.posix.dirname(f) === '.' ? '' : path.posix.dirname(f)) === folder);
  return inFolder.find((f) => path.posix.basename(f, '.js') === parts[parts.length - 1]) ?? inFolder.find((f) => path.posix.basename(f).startsWith('['));
}

describe('Vercel functions', () => {
  it('stays within the 12 functions of the free plan', () => {
    assert.ok(files.length <= 12, `${files.length} files in api/: ${files.join(', ')}`);
  });

  it('loads every function', async () => {
    for (const f of files) {
      const mod = await import(pathToFileURL(path.join(apiDir, f)).href);
      assert.equal(typeof mod.default, 'function', f);
    }
  });

  it('has a function for every endpoint', () => {
    for (const url of ['register', 'onboard', 'coach-registration', 'users', 'users/1', 'permissions', 'permissions/1',
      'auth/login', 'clinical/open', 'portal/summary', 'intern/list', 'pincode/600001', 'db/staff']) {
      assert.ok(fileFor(`/api/${url}`), url);
    }
  });
});

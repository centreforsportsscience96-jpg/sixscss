/**
 * Runs tests/*.test.ts with node:test. The sources use extension-less TS imports, so each
 * test file is bundled with esbuild (shipped with Vite) first. Output goes under node_modules/.cache so
 * npm packages stay external and resolve from the project's own node_modules.
 */
import { build } from 'esbuild';
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readdirSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const testsDir = path.join(root, 'tests');
const cacheDir = path.join(root, 'node_modules', '.cache');
mkdirSync(cacheDir, { recursive: true });
const outDir = mkdtempSync(path.join(cacheDir, 'sse-tests-'));
const files = readdirSync(testsDir).filter((f) => f.endsWith('.test.ts'));

try {
  await build({
    entryPoints: files.map((f) => path.join(testsDir, f)),
    bundle: true,
    platform: 'node',
    packages: 'external',
    format: 'esm',
    outdir: outDir,
    outExtension: { '.js': '.mjs' },
    define: { 'import.meta.env': '{}' },
    logLevel: 'error',
  });
  const outputs = readdirSync(outDir).filter((f) => f.endsWith('.mjs')).map((f) => path.join(outDir, f));
  const res = spawnSync(process.execPath, ['--test', ...outputs], { stdio: 'inherit' });
  process.exitCode = res.status ?? 1;
} finally {
  rmSync(outDir, { recursive: true, force: true });
}

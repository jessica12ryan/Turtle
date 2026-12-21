import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';

const root = process.cwd();
const script = path.join(root, 'e2e/dashboard/build-dashboard.mjs');

function run(args, cwd = root) {
  return spawnSync(process.execPath, [script, ...args], {
    cwd,
    encoding: 'utf8',
  });
}

function writeJson(p, value) {
  fs.mkdirSync(path.dirname(p), { recursive: true });
  fs.writeFileSync(p, JSON.stringify(value));
}

test('rejects unknown arguments', () => {
  const r = run(['--nope', 'x']);
  assert.notEqual(r.status, 0);
  assert.match(r.stderr, /Unknown argument/);
});

test('fails loudly when playwright report is missing', () => {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'turtle-dashboard-'));
  const manifest = path.join(tmp, 'manifest.json');
  const out = path.join(tmp, 'out');
  writeJson(manifest, { title: 't', areas: [], personas: [], notifications: { inApp: [], email: [] }, permissions: {} });
  const r = run(['--manifest', manifest, '--playwright', path.join(tmp, 'missing.json'), '--out', out], root);
  assert.notEqual(r.status, 0);
  assert.match(r.stderr, /Required JSON file missing/);
});

test('builds dashboard for minimal valid inputs', () => {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'turtle-dashboard-'));
  const manifest = path.join(tmp, 'manifest.json');
  const playwright = path.join(tmp, 'results.json');
  const out = path.join(tmp, 'out');
  writeJson(manifest, { title: 't', areas: [], personas: [], notifications: { inApp: [], email: [] }, permissions: {} });
  writeJson(playwright, { suites: [], stats: { expected: 0, unexpected: 0, skipped: 0, duration: 0 } });
  const r = run(['--manifest', manifest, '--playwright', playwright, '--out', out, '--allow-missing-playwright', '0'], root);
  assert.equal(r.status, 0, r.stderr + r.stdout);
  assert.ok(fs.existsSync(path.join(out, 'index.html')));
  assert.ok(fs.existsSync(path.join(out, 'latest.json')));
  assert.ok(fs.existsSync(path.join(out, 'history.json')));
  assert.ok(fs.existsSync(path.join(out, '.nojekyll')));
});

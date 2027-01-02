#!/usr/bin/env node
import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const args = process.argv.slice(2);

const ALLOWED_ARGS = new Map([
  ['--manifest', 'e2e/dashboard/scope.manifest.json'],
  ['--playwright', 'e2e/test-results/results.json'],
  ['--a11y', 'e2e/test-results/a11y-warnings.json'],
  ['--out', 'docs/test-dashboard'],
  ['--phpunit-junit', 'test-results/phpunit-junit.xml'],
  ['--php-coverage', 'coverage/coverage-summary.json'],
  ['--php-clover', 'coverage/clover.xml'],
  ['--permissions-default', 'e2e/test-results/permissions-default.json'],
  ['--permissions-custom', 'e2e/test-results/permissions-custom.json'],
  ['--playwright-report-dir', 'e2e/playwright-report'],
  ['--coverage-html-dir', 'coverage/html'],
  ['--max-history', '30'],
  ['--allow-missing-playwright', '0'],
]);

function fail(msg) {
  console.error(`[dashboard] ${msg}`);
  process.exit(1);
}

function getArg(name) {
  if (!ALLOWED_ARGS.has(name)) fail(`Unknown argument: ${name}`);
  const i = args.indexOf(name);
  if (i < 0) return ALLOWED_ARGS.get(name);
  const value = args[i + 1];
  if (value == null || value.startsWith('--')) fail(`Missing value for ${name}`);
  return value;
}

for (let i = 0; i < args.length; i++) {
  const arg = args[i];
  if (!arg.startsWith('--')) fail(`Unexpected positional argument: ${arg}`);
  if (!ALLOWED_ARGS.has(arg)) fail(`Unknown argument: ${arg}`);
  i++; // consume value
  if (i >= args.length || args[i].startsWith('--')) fail(`Missing value for ${arg}`);
}

function resolvePath(relOrAbs, label, { mustBeInRoot = false } = {}) {
  const resolved = path.resolve(root, relOrAbs);
  if (mustBeInRoot && !path.isAbsolute(relOrAbs)) {
    const rel = path.relative(root, resolved);
    const inRoot = rel === '' || (!rel.startsWith('..' + path.sep) && rel !== '..');
    if (!inRoot) fail(`${label} resolves outside repository: ${relOrAbs}`);
  }
  if (mustBeInRoot && path.isAbsolute(relOrAbs)) {
    // allow explicit absolute paths (used by CI/tests) but block obvious traversal tokens
    const normalized = path.normalize(relOrAbs);
    if (normalized.includes(`..${path.sep}`)) fail(`${label} contains path traversal: ${relOrAbs}`);
  }
  return resolved;
}

const maxHistoryRaw = getArg('--max-history');
const maxHistory = Number(maxHistoryRaw);
if (!Number.isInteger(maxHistory) || maxHistory < 1 || maxHistory > 200) {
  fail(`--max-history must be an integer between 1 and 200`);
}
const allowMissingPlaywright = getArg('--allow-missing-playwright') === '1';

const manifestPath = resolvePath(getArg('--manifest'), 'manifest');
const outDir = resolvePath(getArg('--out'), 'out', { mustBeInRoot: true });
const playwrightPath = resolvePath(getArg('--playwright'), 'playwright');
const a11yPath = resolvePath(getArg('--a11y'), 'a11y');
const historyPath = path.resolve(outDir, 'history.json');
const phpunitJunitPath = resolvePath(getArg('--phpunit-junit'), 'phpunit-junit');
const phpCoveragePath = resolvePath(getArg('--php-coverage'), 'php-coverage');
const phpCloverPath = resolvePath(getArg('--php-clover'), 'php-clover');
const permissionsDefaultPath = resolvePath(getArg('--permissions-default'), 'permissions-default');
const permissionsCustomPath = resolvePath(getArg('--permissions-custom'), 'permissions-custom');
const permissionsStatusPath = path.resolve(outDir, 'permissions-status.json');
const playwrightReportDir = resolvePath(getArg('--playwright-report-dir'), 'playwright-report-dir');
const coverageHtmlDir = resolvePath(getArg('--coverage-html-dir'), 'coverage-html-dir');
const MAX_JSON_BYTES = 5 * 1024 * 1024;
const MAX_TEXT_BYTES = 10 * 1024 * 1024;

function readJson(p, { required = false, maxBytes = MAX_JSON_BYTES, label = p } = {}) {
  if (!fs.existsSync(p)) {
    if (required) fail(`Required JSON file missing: ${label}`);
    return null;
  }
  const stat = fs.statSync(p);
  if (stat.size > maxBytes) fail(`JSON file too large (${stat.size} bytes): ${label}`);
  const data = JSON.parse(fs.readFileSync(p, 'utf8'));
  return data;
}

function readText(p, { maxBytes = MAX_TEXT_BYTES } = {}) {
  if (!fs.existsSync(p)) return null;
  const stat = fs.statSync(p);
  if (stat.size > maxBytes) fail(`Text file too large (${stat.size} bytes): ${p}`);
  return fs.readFileSync(p, 'utf8');
}

function writeJsonAtomic(p, value) {
  const tmp = `${p}.tmp-${process.pid}-${Date.now()}`;
  fs.writeFileSync(tmp, JSON.stringify(value, null, 2));
  fs.renameSync(tmp, p);
}

function writeTextAtomic(p, value) {
  const tmp = `${p}.tmp-${process.pid}-${Date.now()}`;
  fs.writeFileSync(tmp, value);
  fs.renameSync(tmp, p);
}

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function asString(v, fallback = '') {
  return typeof v === 'string' ? v : fallback;
}

function asArray(v) {
  return Array.isArray(v) ? v : [];
}

function walkSuite(suite, out = []) {
  for (const spec of suite.specs || []) out.push(spec);
  for (const child of suite.suites || []) walkSuite(child, out);
  return out;
}

function specFile(spec) {
  // Playwright json spec.file is absolute or relative; normalize to basename/relative.
  const f = spec.file || '';
  return f.replace(/\\/g, '/').split('/e2e/tests/').pop() || path.basename(f);
}

function collectPlaywright(report) {
  if (!report || typeof report !== 'object') return { stats: { passed:0, failed:0, skipped:0, flaky:0, total:0, durationMs:0 }, specs: [], byFile: new Map(), tests: [], rawStats: {} };
  const specs = [];
  for (const suite of report.suites || []) walkSuite(suite, specs);
  const byFile = new Map();
  const tests = [];
  for (const spec of specs) {
    const file = specFile(spec);
    const entry = byFile.get(file) || { file, passed: 0, failed: 0, skipped: 0, flaky: 0, total: 0, durationMs: 0, tests: [] };
    for (const test of spec.tests || []) {
      const results = test.results || [];
      const last = results[results.length - 1] || {};
      const status = test.status === 'expected' ? (last.status === 'skipped' ? 'skipped' : 'passed')
        : test.status === 'flaky' ? 'flaky'
        : test.status === 'skipped' ? 'skipped' : 'failed';
      const dur = results.reduce((a, r) => a + (r.duration || 0), 0);
      entry.total++;
      entry.durationMs += dur;
      if (status === 'passed') entry.passed++;
      else if (status === 'skipped') entry.skipped++;
      else if (status === 'flaky') { entry.flaky++; entry.passed++; }
      else entry.failed++;
      const err = (last.error && (last.error.message || last.error.stack)) || (last.errors && last.errors[0] && (last.errors[0].message || last.errors[0].stack)) || '';
      const row = {
        file,
        title: spec.title,
        fullTitle: `${file} :: ${spec.title}`,
        status,
        durationMs: dur,
        projectName: test.projectName || '',
        error: String(err).split('\n').slice(0, 6).join('\n')
      };
      entry.tests.push(row);
      tests.push(row);
    }
    byFile.set(file, entry);
  }
  const stats = report.stats || {};
  const totals = { passed: 0, failed: 0, skipped: 0, flaky: 0, total: 0, durationMs: 0 };
  for (const f of byFile.values()) { totals.passed += f.passed; totals.failed += f.failed; totals.skipped += f.skipped; totals.flaky += f.flaky; totals.total += f.total; totals.durationMs += f.durationMs; }
  if (stats.duration != null) totals.durationMs = stats.duration;
  return { stats: totals, specs, byFile, tests, rawStats: stats };
}

function parsePhpunitJunit(xml) {
  if (!xml) return null;
  const suiteMatch = xml.match(/<testsuites?[^>]*\btests="(\d+)"[^>]*\bassertions="(\d+)"[^>]*\bfailures="(\d+)"[^>]*\berrors="(\d+)"[^>]*\bskipped="(\d+)"/);
  let total = null;
  if (suiteMatch) {
    total = { tests: +suiteMatch[1], assertions: +suiteMatch[2], failures: +suiteMatch[3], errors: +suiteMatch[4], skipped: +suiteMatch[5] };
  } else {
    const tests = (xml.match(/<testcase\b/g) || []).length;
    const failures = (xml.match(/<failure\b/g) || []).length;
    const errors = (xml.match(/<error\b/g) || []).length;
    const skipped = (xml.match(/<skipped\b/g) || []).length;
    if (!tests && !failures && !errors) return null;
    total = { tests, assertions: null, failures, errors, skipped };
  }
  // suite breakdown (Unit/Integration)
  const suites = [];
  const suiteRe = /<testsuite\b([^>]*)>/g;
  let sm;
  while ((sm = suiteRe.exec(xml))) {
    const attrs = sm[1];
    const get = (k) => { const m = attrs.match(new RegExp(`\\b${k}="([^"]*)"`)); return m ? m[1] : null; };
    const name = get('name');
    const tests = get('tests');
    if (!name || tests == null) continue;
    if (!['Unit','Integration'].includes(name)) continue;
    suites.push({ name, tests:+tests, assertions: +(get('assertions')||0), failures:+(get('failures')||0), errors:+(get('errors')||0), skipped:+(get('skipped')||0) });
  }
  total.suites = suites;
  total.cases = parsePhpunitTestcases(xml);
  return total;
}

function parsePhpunitTestcases(xml) {
  if (!xml) return [];
  const cases = [];
  const caseRe = /<testcase\b([^>]*?)(?:\/>|>([\s\S]*?)<\/testcase>)/g;
  let m;
  while ((m = caseRe.exec(xml))) {
    const attrs = m[1] || '';
    const body = m[2] || '';
    const get = (k) => { const mm = attrs.match(new RegExp(`\\b${k}="([^"]*)"`, 'i')); return mm ? mm[1] : ''; };
    const name = get('name');
    const classname = get('classname') || get('class');
    const classAttr = get('class');
    if (!name) continue;
    const status = /\b<failure\b/.test(body) ? 'failed'
      : /\b<error\b/.test(body) ? 'failed'
      : /\b<skipped\b/.test(body) ? 'skipped'
      : 'passed';
    cases.push({ name, classname, classAttr, status });
  }
  return cases;
}

function normClass(v) {
  return String(v || '').replace(/[.\\\/]+/g, '\\').replace(/^\\+|\\+$/g, '').toLowerCase();
}

function verificationStatus(v, phpunit, playwright) {
  if (!v || typeof v !== 'object') return { status: 'not_verified', detail: 'No verification mapped.' };
  if (v.type === 'phpunit') {
    const cases = (phpunit && phpunit.cases) || [];
    const testName = v.name || v.test || '';
    if (!testName || !v.class) {
      return { status: 'not_run', detail: `PHPUnit mapping incomplete (class + name required): ${v.class ? v.class + '::' : ''}${testName || v.test || v.name || '(missing name)'}` };
    }
    const want = normClass(v.class);
    const match = cases.find(c => {
      if (c.name !== testName) return false;
      const gotA = normClass(c.classname);
      const gotB = normClass(c.classAttr);
      return [gotA, gotB].some(got => got && (got === want || got.endsWith('\\' + want) || want.endsWith('\\' + got)));
    });
    if (!match) return { status: 'not_run', detail: `PHPUnit: ${v.class}::${testName}` };
    return { status: match.status === 'passed' ? 'passed' : match.status === 'skipped' ? 'skipped' : 'failed', detail: `PHPUnit: ${(match.classname || match.classAttr || '').replace(/\./g, '\\')}::${match.name}` };
  }
  if (v.type === 'playwright') {
    const tests = (playwright && playwright.tests) || [];
    const match = tests.find(t => (!v.file || t.file === v.file) && (!v.title || t.title === v.title));
    if (!match) return { status: 'not_run', detail: `Playwright: ${v.file || ''}${v.title ? ' :: ' + v.title : ''}`.trim() };
    return { status: match.status === 'passed' ? 'passed' : match.status === 'skipped' ? 'skipped' : 'failed', detail: `Playwright: ${match.file} :: ${match.title}` };
  }
  return { status: 'not_run', detail: 'Unknown verification type.' };
}

function rowVerification(row, phpunit, playwright) {
  const checks = Array.isArray(row.verifications) ? row.verifications : [];
  if (checks.length === 0) return { status: 'not_verified', checks: [] };
  const results = checks.map(v => verificationStatus(v, phpunit, playwright));
  const hasFail = results.some(r => r.status === 'failed');
  const hasPass = results.some(r => r.status === 'passed');
  const hasNotRun = results.some(r => r.status === 'not_run' || r.status === 'skipped');
  const status = hasFail ? 'failed' : (hasPass && !hasNotRun ? 'passed' : (hasPass ? 'mixed' : 'not_run'));
  return { status, checks: results };
}

function notificationStats(rows, phpunit, playwright) {
  const list = Array.isArray(rows) ? rows : [];
  let pass = 0, fail = 0, mixed = 0, notRun = 0, notVerified = 0;
  for (const r of list) {
    const v = rowVerification(r, phpunit, playwright);
    if (v.status === 'passed') pass++;
    else if (v.status === 'failed') fail++;
    else if (v.status === 'mixed') mixed++;
    else if (v.status === 'not_verified') notVerified++;
    else notRun++;
  }
  return { total: list.length, pass, fail, mixed, notRun, notVerified };
}

function collectManifestWarnings(manifest) {
  const warnings = [];
  const push = (msg) => { if (msg) warnings.push(String(msg)); };
  if (!manifest || typeof manifest !== 'object') {
    push('Manifest is missing or invalid; dashboard coverage mappings may be incomplete.');
    return warnings;
  }

  const checkRows = (rows, label, opts = {}) => {
    if (!Array.isArray(rows)) {
      push(`${label}: expected an array.`);
      return;
    }
    const seen = new Set();
    for (const row of rows) {
      const key = row?.event || row?.id || row?.label || row?.area || JSON.stringify(row);
      if (seen.has(key)) push(`${label}: duplicate entry "${key}".`);
      seen.add(key);
      const checks = Array.isArray(row?.verifications) ? row.verifications : [];
      if (checks.length === 0) push(`${label}: "${row?.label || key}" has no automated verification mapping.`);
      for (const v of checks) {
        if (!v || (v.type !== 'phpunit' && v.type !== 'playwright')) {
          push(`${label}: "${row?.label || key}" has an unknown verification type.`);
        }
        if (v?.type === 'phpunit' && (!(v.test || v.name) || !v.class)) {
          push(`${label}: "${row?.label || key}" has an incomplete PHPUnit verification mapping (class and name required).`);
        }
        if (v?.type === 'playwright' && (!v.file || !v.title)) {
          push(`${label}: "${row?.label || key}" has an incomplete Playwright verification mapping.`);
        }
      }
      if (opts.requireEvent && !row?.event) {
        push(`${label}: "${row?.label || key}" is missing an event key.`);
      }
    }
  };

  checkRows((manifest.notifications && manifest.notifications.inApp) || [], 'In-app notifications');
  checkRows((manifest.notifications && manifest.notifications.email) || [], 'Email notifications');

  const inAppEvents = new Set(((manifest.notifications && manifest.notifications.inApp) || []).map(r => r?.event).filter(Boolean));
  const emailEvents = new Set(((manifest.notifications && manifest.notifications.email) || []).map(r => r?.event).filter(Boolean));
  for (const ev of inAppEvents) {
    // scope/control rows are intentionally not email notification events.
    const inAppRow = ((manifest.notifications && manifest.notifications.inApp) || []).find(r => r?.event === ev);
    const isScopeControl = /scope/i.test(String(inAppRow?.label || '')) || /scope/i.test(String(inAppRow?.note || ''));
    if (!isScopeControl && !emailEvents.has(ev)) {
      push(`Notifications: in-app event "${ev}" has no matching email mapping (may be intentional).`);
    }
  }

  const perms = (manifest.permissions && typeof manifest.permissions === 'object') ? manifest.permissions : null;
  if (perms) {
    for (const [role, rows] of Object.entries(perms)) {
      checkRows(Array.isArray(rows) ? rows : [], `Permissions (${role})`);
    }
  }

  return warnings;
}

function renderNotificationTable(rows, phpunit, playwright) {
  if (!Array.isArray(rows) || rows.length === 0) return '<p class="muted">No notification rows defined.</p>';
  return `<div class="table-scroll"><table>
    <thead><tr><th>Event</th><th>Trigger</th><th>Receiver(s)</th><th>Scope</th><th>Verification</th><th>Status</th></tr></thead>
    <tbody>
      ${rows.map(r => {
        const v = rowVerification(r, phpunit, playwright);
        const details = v.checks.length
          ? `<ul class="verify-list">${v.checks.map(c => `<li><span class="verify-${esc(c.status)}">${esc(c.status.toUpperCase())}</span> <code>${esc(c.detail)}</code></li>`).join('')}</ul>`
          : '<span class="muted">No automated check mapped.</span>';
        return `<tr>
          <td><strong>${esc(r.label || r.event || '')}</strong>${r.event ? `<div><code>${esc(r.event)}</code></div>` : ''}</td>
          <td>${esc(r.trigger || '')}</td>
          <td>${esc(r.receivers || '')}</td>
          <td>${esc(r.scope || '')}</td>
          <td>${details}</td>
          <td>${badge(v.status)}</td>
        </tr>`;
      }).join('')}
    </tbody>
  </table></div>`;
}

function renderVisibilityTable(rows, phpunit, playwright) {
  if (!Array.isArray(rows) || rows.length === 0) return '<p class="muted">No permission rows defined.</p>';
  return `<div class="table-scroll"><table>
    <thead><tr><th>Area / capability</th><th>Can access / do</th><th>Cannot access (outside scope)</th><th>Verification</th><th>Status</th></tr></thead>
    <tbody>
      ${rows.map(r => {
        const v = rowVerification(r, phpunit, playwright);
        const details = v.checks.length
          ? `<ul class="verify-list">${v.checks.map(c => `<li><span class="verify-${esc(c.status)}">${esc(c.status.toUpperCase())}</span> <code>${esc(c.detail)}</code></li>`).join('')}</ul>`
          : '<span class="muted">No automated check mapped.</span>';
        return `<tr>
          <td><strong>${esc(r.label || r.area || '')}</strong>${r.area ? `<div><code>${esc(r.area)}</code></div>` : ''}</td>
          <td>${esc(r.canAccess || '')}</td>
          <td>${esc(r.cannotAccess || '')}</td>
          <td>${details}</td>
          <td>${badge(v.status)}</td>
        </tr>`;
      }).join('')}
    </tbody>
  </table></div>`;
}

function readPhpCoverage(summary) {
  if (!summary) return null;
  // support PHPUnit coverage-summary.json (clover-like summary) or simple format
  if (summary.total && summary.total.lines) {
    const l = summary.total.lines;
    const f = summary.total.functions || summary.total.methods;
    return {
      linesPct: l.pct ?? (l.total ? (l.covered / l.total * 100) : null),
      linesCovered: l.covered, linesTotal: l.total,
      functionsPct: f ? (f.pct ?? (f.total ? (f.covered / f.total * 100) : null)) : null,
      functionsCovered: f?.covered, functionsTotal: f?.total,
    };
  }
  // support our own simplified format
  if (summary.linesPct != null) return summary;
  return null;
}

function parseClover(xml) {
  if (!xml) return null;
  // Attribute order varies (PHPUnit 11 puts methods before statements), so parse by name.
  const attr = (attrs, name) => { const m = attrs.match(new RegExp(`\\b${name}="(\\d+)"`)); return m ? +m[1] : null; };
  let total = null;
  const metricsTags = [...xml.matchAll(/<metrics([^>]*)\/>/g)].map(x => x[1]);
  // Prefer project-level metrics (has files="..." or is last with statements/coveredstatements).
  let best = null;
  for (const attrs of metricsTags) {
    const statements = attr(attrs, 'statements') ?? attr(attrs, 'lines-valid');
    const covered = attr(attrs, 'coveredstatements') ?? attr(attrs, 'lines-covered');
    if (statements == null || covered == null) continue;
    const candidate = {
      linesPct: statements ? (covered / statements * 100) : null,
      linesCovered: covered,
      linesTotal: statements,
      functionsPct: attr(attrs, 'methods') != null ? ((attr(attrs, 'methods') ? (attr(attrs, 'coveredmethods') || 0) / attr(attrs, 'methods') * 100 : null)) : null,
      functionsCovered: attr(attrs, 'coveredmethods'),
      functionsTotal: attr(attrs, 'methods'),
      hasFiles: attr(attrs, 'files') != null,
    };
    // Project-level metrics usually includes files=; otherwise keep last matching.
    if (candidate.hasFiles || !best) best = candidate;
    if (candidate.hasFiles) { best = candidate; break; }
  }
  if (!best) return null;
  total = { linesPct: best.linesPct, linesCovered: best.linesCovered, linesTotal: best.linesTotal, functionsPct: best.functionsPct, functionsCovered: best.functionsCovered, functionsTotal: best.functionsTotal };

  // collect top uncovered files
  const files = [];
  const fileRe = /<file[^>]*name="([^"]+)"[^>]*>[\s\S]*?<metrics([^>]*)\/>/g;
  let fm;
  while ((fm = fileRe.exec(xml))) {
    const name = fm[1].replace(/\\/g,'/');
    const attrs = fm[2];
    const get = (k) => { const mm = attrs.match(new RegExp(`\\b${k}="(\\d+)"`)); return mm ? +mm[1] : null; };
    const statements = get('statements') ?? get('lines-valid');
    const covered = get('coveredstatements') ?? get('lines-covered');
    const methods = get('methods');
    const coveredmethods = get('coveredmethods');
    if (statements == null || covered == null) continue;
    const uncovered = Math.max(0, statements - covered);
    const pct = statements ? (covered / statements * 100) : 100;
    files.push({ name: name.split('/www/').pop() ? 'www/' + name.split('/www/').pop() : path.basename(name), uncovered, statements, covered, pct, methods, coveredmethods });
  }
  files.sort((a,b)=> b.uncovered - a.uncovered || a.pct - b.pct);
  total.topUncovered = files.filter(f=>f.uncovered>0).slice(0,15);
  const byDir = new Map();
  for (const f of files) {
    const dir = f.name.includes('/') ? f.name.split('/').slice(0,2).join('/') : '(root)';
    const d = byDir.get(dir) || { dir, statements:0, covered:0, uncovered:0, methods:0, coveredmethods:0 };
    d.statements += f.statements; d.covered += f.covered; d.uncovered += f.uncovered;
    d.methods += (f.methods||0); d.coveredmethods += (f.coveredmethods||0);
    byDir.set(dir,d);
  }
  total.directories = [...byDir.values()].map(d => ({ ...d, pct: d.statements ? d.covered/d.statements*100 : 100 })).sort((a,b)=> b.uncovered - a.uncovered);
  return total;
}

function fmtPct(v) { return v == null || Number.isNaN(v) ? '—' : `${Number(v).toFixed(1)}%`; }
function fmtDur(ms) {
  if (ms == null) return '—';
  const s = Math.round(ms / 1000);
  if (s < 60) return `${s}s`;
  const m = Math.floor(s / 60); const rs = s % 60;
  return `${m}m ${rs}s`;
}

function badge(status) {
  const map = { passed: ['PASS','b-pass'], failed: ['FAIL','b-fail'], skipped: ['SKIP','b-skip'], mixed: ['PARTIAL','b-warn'], not_run: ['NOT RUN','b-skip'], not_verified: ['NOT VERIFIED','b-skip'] };
  const [label, cls] = map[status] || ['UNKNOWN','b-skip'];
  return `<span class="badge ${cls}">${label}</span>`;
}

function statusForFiles(files, byFile) {
  let saw = false, failed = false, passed = false, skippedOnly = true;
  for (const f of files) {
    const e = byFile.get(f);
    if (!e) continue;
    saw = true;
    if (e.failed > 0) failed = true;
    if (e.passed > 0) { passed = true; skippedOnly = false; }
    if (e.skipped > 0 && e.passed === 0 && e.failed === 0) { /* skipped only */ }
    if (e.total > e.skipped) skippedOnly = false;
  }
  if (!saw) return 'not_run';
  if (failed) return 'failed';
  if (passed) return 'passed';
  if (skippedOnly) return 'skipped';
  return 'mixed';
}

function aggregateFiles(files, byFile) {
  const agg = { passed:0, failed:0, skipped:0, total:0, durationMs:0 };
  for (const f of files) { const e = byFile.get(f); if (!e) continue; agg.passed+=e.passed; agg.failed+=e.failed; agg.skipped+=e.skipped; agg.total+=e.total; agg.durationMs+=e.durationMs; }
  return agg;
}

const manifest = readJson(manifestPath, { required: true, label: 'manifest' });
if (!manifest || typeof manifest !== 'object' || Array.isArray(manifest)) fail('Manifest must be a JSON object.');
if (!Array.isArray(manifest.areas) || !Array.isArray(manifest.personas)) fail('Manifest must contain areas[] and personas[].');
if (!manifest.notifications || typeof manifest.notifications !== 'object') fail('Manifest must contain notifications object.');

const playwrightReport = readJson(playwrightPath, { required: !allowMissingPlaywright, label: 'playwright report' });
let playwright;
if (!playwrightReport) {
  playwright = collectPlaywright(null);
} else {
  if (typeof playwrightReport !== 'object' || Array.isArray(playwrightReport) || !Array.isArray(playwrightReport.suites)) {
    fail('Playwright report must be a JSON object containing suites[].');
  }
  playwright = collectPlaywright(playwrightReport);
}
const a11yWarningsRaw = readJson(a11yPath);
const a11yWarnings = Array.isArray(a11yWarningsRaw) ? a11yWarningsRaw.slice(0, 500) : [];
const phpunit = parsePhpunitJunit(readText(phpunitJunitPath));
const phpCoverage = readPhpCoverage(readJson(phpCoveragePath)) || parseClover(readText(phpCloverPath));

function collectPlaywrightReport(p) {
  if (!p || !fs.existsSync(p)) return null;
  try {
    const raw = readJson(p, { label: p });
    if (!raw || typeof raw !== 'object' || Array.isArray(raw) || !Array.isArray(raw.suites)) return null;
    const report = collectPlaywright(raw);
    if (!report || !report.stats || report.stats.total === 0) return null;
    return report;
  } catch { return null; }
}

function summarizeCollectedPlaywright(report) {
  if (!report || !report.stats || report.stats.total === 0) return null;
  return {
    status: report.stats.failed > 0 ? 'failed' : 'passed',
    passed: report.stats.passed || 0,
    failed: report.stats.failed || 0,
    skipped: report.stats.skipped || 0,
    total: report.stats.total || 0,
    durationMs: report.stats.durationMs || 0,
    generatedAt: new Date().toISOString(),
  };
}

const defaultPermReport = collectPlaywrightReport(permissionsDefaultPath);
const customPermReport = collectPlaywrightReport(permissionsCustomPath);
const defaultPermRun = summarizeCollectedPlaywright(defaultPermReport);
const customPermRun = summarizeCollectedPlaywright(customPermReport);
const permissionsRuns = {
  default: defaultPermRun || { status: 'not_run', passed: 0, failed: 0, skipped: 0, total: 0, durationMs: 0, generatedAt: null },
  custom: customPermRun || { status: 'not_run', passed: 0, failed: 0, skipped: 0, total: 0, durationMs: 0, generatedAt: null },
};

// Merge permission-suite results into a verification pool so permission/notification
// rows can match tests that run in the separate manual permissions suites.
const verificationPlaywright = {
  ...playwright,
  tests: [
    ...playwright.tests,
    ...((defaultPermReport && defaultPermReport.tests) || []),
    ...((customPermReport && customPermReport.tests) || []),
  ],
};


const now = new Date();
const isCi = process.env.GITHUB_ACTIONS === 'true' || !!process.env.CI;
const runId = process.env.GITHUB_RUN_ID || null;
const runNumber = process.env.GITHUB_RUN_NUMBER || null;
const sha = process.env.GITHUB_SHA ? process.env.GITHUB_SHA.slice(0, 12) : (process.env.GIT_SHA || null);
const ref = process.env.GITHUB_REF_NAME || process.env.GIT_BRANCH || null;
const commitMessage = process.env.GITHUB_COMMIT_MESSAGE || process.env.COMMIT_MESSAGE || null;
const repo = process.env.GITHUB_REPOSITORY ? `https://github.com/${process.env.GITHUB_REPOSITORY}` : (manifest.repo || '');

const baseOverallStatus = playwright.stats.total === 0 ? 'not_run'
  : (playwright.stats.failed > 0 ? 'failed'
  : (playwright.stats.passed === 0 && playwright.stats.skipped > 0 ? 'skipped' : 'passed'));
const permissionsFailed = permissionsRuns.default.status === 'failed' || permissionsRuns.custom.status === 'failed';
const overallStatus = permissionsFailed ? 'failed' : baseOverallStatus;

const summary = {
  schemaVersion: 1,
  generatedBy: 'e2e/dashboard/build-dashboard.mjs',
  runSource: isCi ? 'ci' : 'local',
  generatedAt: now.toISOString(),
  runId, runNumber, sha, ref, commitMessage,
  overallStatus,
  playwright: playwright.stats,
  phpunit,
  phpCoverage: phpCoverage ? { linesPct: phpCoverage.linesPct, linesCovered: phpCoverage.linesCovered, linesTotal: phpCoverage.linesTotal, functionsPct: phpCoverage.functionsPct, functionsCovered: phpCoverage.functionsCovered, functionsTotal: phpCoverage.functionsTotal } : null,
  a11yWarnings: Array.isArray(a11yWarnings) ? a11yWarnings.length : 0,
  permissions: permissionsRuns,
};

function copyDirIfExists(src, dest) {
  if (!fs.existsSync(src) || !fs.statSync(src).isDirectory()) return false;
  fs.rmSync(dest, { recursive: true, force: true });
  fs.cpSync(src, dest, { recursive: true });
  return true;
}

fs.mkdirSync(outDir, { recursive: true });
writeJsonAtomic(permissionsStatusPath, permissionsRuns);
// Copy logo for static dashboard
for (const logo of ['logo-icon.svg', 'logo.svg']) {
  const src = path.resolve(root, 'www/assets', logo);
  if (fs.existsSync(src)) fs.copyFileSync(src, path.resolve(outDir, logo));
}
// Bundle embedded reports so the dashboard's iframes work when served statically.
copyDirIfExists(playwrightReportDir, path.join(outDir, 'playwright'));
copyDirIfExists(coverageHtmlDir, path.join(outDir, 'coverage-report'));

// history
let history = readJson(historyPath);
if (!Array.isArray(history)) history = [];
const keepLocalHistory = process.env.DASHBOARD_KEEP_LOCAL_HISTORY === '1';
if (isCi || keepLocalHistory) {
  const historyEntry = { ...summary };
  const last = history[history.length - 1];
  if (!last || last.runId !== historyEntry.runId || last.generatedAt !== historyEntry.generatedAt || last.playwright.total !== historyEntry.playwright.total) {
    history.push(historyEntry);
    if (history.length > maxHistory) history = history.slice(-maxHistory);
    writeJsonAtomic(historyPath, history);
  }
}
const lastGreen = [...history].reverse().find(r => r.overallStatus === 'passed');
const passFailHistory = history.filter(r => r.overallStatus === 'passed' || r.overallStatus === 'failed');
const recent = passFailHistory.slice(-maxHistory);
const stability = {
  recentRuns: recent.length,
  passedRuns: recent.filter(r => r.overallStatus === 'passed').length,
  failedRuns: recent.filter(r => r.overallStatus === 'failed').length,
};
summary.lastGreenAt = lastGreen?.generatedAt || null;
summary.stability = stability;
writeJsonAtomic(path.join(outDir, 'latest.json'), summary);

const areaRows = (manifest.areas || []).map(area => {
  const st = statusForFiles(area.specs || [], playwright.byFile);
  const agg = aggregateFiles(area.specs || [], playwright.byFile);
  return { ...area, status: st, ...agg };
});
const coveredAreas = areaRows.filter(a => a.status === 'passed').length;
const totalAreas = areaRows.length;
const functionalPct = totalAreas ? (coveredAreas / totalAreas * 100) : 0;

const inAppNotifStats = notificationStats((manifest.notifications && manifest.notifications.inApp) || [], phpunit, verificationPlaywright);
const emailNotifStats = notificationStats((manifest.notifications && manifest.notifications.email) || [], phpunit, verificationPlaywright);
const permissionRoles = [
  { key: 'admin', label: 'Admin' },
  { key: 'landlord', label: 'Landlord' },
  { key: 'property_manager', label: 'Property Manager' },
  { key: 'maintenance', label: 'Maintenance' },
  { key: 'tenant', label: 'Tenant' },
  { key: 'guest', label: 'Guest' },
];
const permissions = (manifest.permissions && typeof manifest.permissions === 'object')
  ? manifest.permissions
  : ((manifest.visibility && typeof manifest.visibility === 'object') ? manifest.visibility : {});
const permissionStats = Object.fromEntries(permissionRoles.map(r => [r.key, notificationStats(permissions[r.key] || [], phpunit, verificationPlaywright)]));
const permissionsTotal = notificationStats(permissionRoles.flatMap(r => permissions[r.key] || []), phpunit, verificationPlaywright);
const manifestWarnings = collectManifestWarnings(manifest).slice(0, 100);

const personaCards = (manifest.personas || []).map(p => {
  const st = statusForFiles(p.specs || [], playwright.byFile);
  const agg = aggregateFiles(p.specs || [], playwright.byFile);
  return { ...p, status: st, ...agg };
});

function renderHistoryChart(history) {
  const rows = history.slice(-maxHistory);
  if (!rows.length) return '<p class="muted">No history yet.</p>';
  const max = Math.max(1, ...rows.map(r => r.playwright?.total || 0));
  const bars = rows.map(r => {
    const p = r.playwright || {passed:0,failed:0,skipped:0,total:0};
    const total = p.total || 0;
    const h = (v) => Math.round((v / max) * 120);
    const label = (r.sha || r.runNumber || '?').toString().slice(0,7);
    const title = `${r.generatedAt} — ${p.passed}/${p.total} passed`;
    return `<div class="hbar-wrap" title="${esc(title)}">
      <div class="hbar-stack" style="height:120px">
        <div class="hbar-seg fail" style="height:${h(p.failed)}px"></div>
        <div class="hbar-seg skip" style="height:${h(p.skipped)}px"></div>
        <div class="hbar-seg pass" style="height:${h(p.passed)}px"></div>
      </div>
      <div class="hbar-label">${esc(label)}</div>
    </div>`;
  }).join('');
  return `<div class="hchart">${bars}</div>
  <div class="legend"><span><i class="dot pass"></i>Passed</span><span><i class="dot fail"></i>Failed</span><span><i class="dot skip"></i>Skipped</span></div>`;
}

function renderCoverageChart(history) {
  const rows = history.slice(-20).filter(r => r.phpCoverage && r.phpCoverage.linesPct != null);
  if (!rows.length) return '<p class="muted">No coverage history yet.</p>';
  const bars = rows.map(r => {
    const pct = Number(r.phpCoverage.linesPct || 0);
    const h = Math.round((pct / 100) * 120);
    const label = (r.sha || r.runNumber || '?').toString().slice(0,7);
    return `<div class="hbar-wrap" title="${esc(r.generatedAt + ' — ' + pct.toFixed(1) + '% lines')}">
      <div class="hbar-stack" style="height:120px">
        <div class="hbar-seg pass" style="height:${h}px"></div>
      </div>
      <div class="hbar-label">${esc(label)}</div>
    </div>`;
  }).join('');
  return `<div class="hchart">${bars}</div><div class="legend"><span><i class="dot pass"></i>Line coverage %</span></div>`;
}

const html = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title>${esc(manifest.title || 'Turtle - Test Dashboard')}</title>
<style>
  :root { --bg:#f6f8fb; --card:#fff; --ink:#1f2937; --muted:#6b7280; --line:#e5e7eb; --pass:#1a9a5c; --fail:#d83a3a; --skip:#8b93a1; --warn:#d59e0b; --accent:#2f7d4f; --link:#2563eb; --code-bg:#f3f4f6; --th-bg:#fafbfc; --note-bg:#fbfcfd; --bar-bg:#eef1f4; --badge-pass-bg:#e8f7ef; --badge-pass-fg:#167a4a; --badge-fail-bg:#fdebec; --badge-fail-fg:#c22f2f; --badge-skip-bg:#f1f3f5; --badge-skip-fg:#6b7280; --badge-warn-bg:#fff8e6; --badge-warn-fg:#a16207; }
  @media (prefers-color-scheme: dark) {
    :root:not([data-theme="light"]) { --bg:#0f1720; --card:#17212b; --ink:#e5edf5; --muted:#9aa8b5; --line:#2a3642; --pass:#34c77b; --fail:#f06a6a; --skip:#9aa8b5; --warn:#f0c36a; --accent:#5fd08a; --link:#7db7ff; --code-bg:#1f2b36; --th-bg:#1a2530; --note-bg:#15202a; --bar-bg:#243240; --badge-pass-bg:#153226; --badge-pass-fg:#7ee2ad; --badge-fail-bg:#3a1d22; --badge-fail-fg:#ff9b9b; --badge-skip-bg:#24303a; --badge-skip-fg:#c0cad4; --badge-warn-bg:#3a2f14; --badge-warn-fg:#ffd37a; }
  }
  :root[data-theme="dark"] { --bg:#0f1720; --card:#17212b; --ink:#e5edf5; --muted:#9aa8b5; --line:#2a3642; --pass:#34c77b; --fail:#f06a6a; --skip:#9aa8b5; --warn:#f0c36a; --accent:#5fd08a; --link:#7db7ff; --code-bg:#1f2b36; --th-bg:#1a2530; --note-bg:#15202a; --bar-bg:#243240; --badge-pass-bg:#153226; --badge-pass-fg:#7ee2ad; --badge-fail-bg:#3a1d22; --badge-fail-fg:#ff9b9b; --badge-skip-bg:#24303a; --badge-skip-fg:#c0cad4; --badge-warn-bg:#3a2f14; --badge-warn-fg:#ffd37a; }
  * { box-sizing:border-box; }
  body { margin:0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background:var(--bg); color:var(--ink); line-height:1.4; }
  .wrap { max-width:1280px; margin:0 auto; padding:24px; }
  .header { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; margin-bottom:8px; flex-wrap:wrap; }
  .brand { display:flex; align-items:center; gap:14px; }
  .brand-link { color:inherit; text-decoration:none; border-radius:10px; }
  .brand-link:hover .brand-title { color:var(--accent); text-decoration:underline; }
  .brand-link:focus-visible, .tab:focus-visible, .subtab:focus-visible, .btn:focus-visible, .theme-toggle:focus-visible { outline:2px solid var(--accent); outline-offset:2px; }
  .brand-logo { width:44px; height:44px; flex:0 0 auto; }
  h1 { margin:0 0 6px; font-size:28px; }
  h2 { margin:28px 0 12px; font-size:20px; }
  .sub { color:var(--muted); margin:0 0 18px; }
  .meta { color:var(--muted); font-size:14px; margin-bottom:10px; display:flex; flex-wrap:wrap; gap:10px 18px; }
  .meta a { color:var(--link); text-decoration:none; }
  .meta a:hover { text-decoration:underline; }
  .actions { display:flex; flex-wrap:wrap; gap:10px; margin:0 0 20px; }
  .btn { display:inline-flex; align-items:center; gap:8px; padding:9px 14px; border-radius:8px; border:1px solid var(--line); background:var(--card); color:var(--ink); text-decoration:none; font-size:14px; font-weight:600; cursor:pointer; }
  .btn:hover { border-color:var(--accent); color:var(--accent); }
  .theme-toggle { border:1px solid var(--line); background:var(--card); color:var(--ink); border-radius:8px; padding:8px 10px; font-size:13px; cursor:pointer; }
  .tabs { display:flex; flex-wrap:wrap; gap:0; margin:0 0 20px; border-bottom:1px solid var(--line); }
  .tab { appearance:none; border:0; border-bottom:3px solid transparent; background:transparent; color:var(--muted); border-radius:0; padding:12px 16px; margin-bottom:-1px; font-size:14px; font-weight:600; cursor:pointer; }
  .tab:hover { color:var(--ink); background:transparent; }
  .tab[aria-selected="true"] { color:var(--accent); border-bottom-color:var(--accent); background:transparent; }
  .tab-panel[hidden] { display:none !important; }
  .subtabs { display:flex; flex-wrap:wrap; gap:0; margin:0 0 14px; border-bottom:1px solid var(--line); }
  .subtab { appearance:none; border:0; border-bottom:2px solid transparent; background:transparent; color:var(--muted); border-radius:0; padding:10px 14px; margin-bottom:-1px; font-size:13px; font-weight:600; cursor:pointer; }
  .subtab:hover { color:var(--ink); }
  .subtab[aria-selected="true"] { color:var(--accent); border-bottom-color:var(--accent); }
  .subtab-panel[hidden] { display:none !important; }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(220px, 100%),1fr)); gap:14px; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:16px; box-shadow:0 1px 2px rgba(0,0,0,.04); min-width:0; }
  .card h3 { margin:0 0 10px; font-size:15px; color:var(--muted); font-weight:600; }
  .big { font-size:28px; font-weight:700; margin:4px 0; }
  .small { color:var(--muted); font-size:13px; }
  .badge { display:inline-block; padding:3px 9px; border-radius:999px; font-size:12px; font-weight:700; letter-spacing:.02em; white-space:nowrap; }
  .b-pass { background:var(--badge-pass-bg); color:var(--badge-pass-fg); }
  .b-fail { background:var(--badge-fail-bg); color:var(--badge-fail-fg); }
  .b-skip { background:var(--badge-skip-bg); color:var(--badge-skip-fg); }
  .b-warn { background:var(--badge-warn-bg); color:var(--badge-warn-fg); }
  .kpi-pass { color:var(--pass); }
  .kpi-fail { color:var(--fail); }
  .kpi-warn { color:var(--warn); }
  .persona-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(320px, 100%),1fr)); gap:14px; }
  .persona .head { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:8px; }
  .persona .name { font-size:17px; font-weight:700; margin:0; }
  .persona .summary { color:var(--muted); font-size:13px; margin:4px 0 10px; }
  .persona ul { margin:0; padding-left:18px; font-size:14px; }
  .persona li { margin:5px 0; }
  .persona .counts { margin-top:10px; font-size:13px; color:var(--muted); }
  table { width:100%; border-collapse:collapse; background:var(--card); border:1px solid var(--line); border-radius:12px; overflow:hidden; }
  th, td { padding:10px 12px; border-bottom:1px solid var(--line); text-align:left; font-size:14px; vertical-align:top; overflow-wrap:break-word; }
  th { background:var(--th-bg); color:var(--muted); font-weight:600; }
  tr:last-child td { border-bottom:none; }
  .muted { color:var(--muted); }
  .hchart { display:flex; align-items:flex-end; gap:8px; min-height:140px; padding:10px 0; overflow-x:auto; }
  .hbar-wrap { width:34px; flex:0 0 34px; text-align:center; }
  .hbar-stack { display:flex; flex-direction:column; justify-content:flex-end; width:100%; border-radius:4px 4px 0 0; overflow:hidden; background:var(--bar-bg); }
  .hbar-seg { width:100%; }
  .hbar-seg.pass { background:var(--pass); }
  .hbar-seg.fail { background:var(--fail); }
  .hbar-seg.skip { background:var(--skip); }
  .hbar-label { font-size:10px; color:var(--muted); margin-top:6px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .legend { display:flex; gap:16px; font-size:13px; color:var(--muted); margin-top:6px; }
  .dot { display:inline-block; width:10px; height:10px; border-radius:2px; margin-right:6px; vertical-align:middle; }
  .dot.pass{background:var(--pass)} .dot.fail{background:var(--fail)} .dot.skip{background:var(--skip)}
  .note { font-size:13px; color:var(--muted); background:var(--note-bg); border:1px solid var(--line); border-radius:10px; padding:12px 14px; }
  .warning-box { font-size:13px; color:var(--warn); background:var(--badge-warn-bg); border:1px solid var(--warn); border-radius:10px; padding:12px 14px; margin:0 0 20px; }
  .warning-box strong { display:block; margin-bottom:6px; }
  .warning-box ul { margin:0; padding-left:18px; color:var(--ink); }
  .section-lead { color:var(--muted); margin:-4px 0 12px; font-size:14px; }
  code { background:var(--code-bg); padding:1px 5px; border-radius:4px; font-size:0.92em; }
  pre { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
  .table-scroll { overflow-x:auto; -webkit-overflow-scrolling:touch; border:1px solid var(--line); border-radius:12px; background:var(--card); }
  .table-scroll table { border:0; border-radius:0; }
  .matrix td, .matrix th { text-align:center; font-size:12px; padding:8px 6px; white-space:nowrap; }
  .matrix td:first-child, .matrix th:first-child { text-align:left; font-size:13px; min-width:180px; white-space:normal; }
  .matrix th { font-size:12px; }
  .verify-list { margin:0; padding-left:18px; }
  .verify-list li { margin:4px 0; }
  .verify-passed { color:var(--pass); font-weight:700; font-size:12px; }
  .verify-failed { color:var(--fail); font-weight:700; font-size:12px; }
  .verify-not_run, .verify-skipped { color:var(--muted); font-weight:700; font-size:12px; }
  .report-frame-wrap { background:var(--card); border:1px solid var(--line); border-radius:8px; overflow:hidden; }
  .report-frame { width:100%; min-height:600px; height:900px; border:0; display:block; background:var(--card); overflow:hidden; }
  @media (max-width:700px){ .wrap{padding:14px;} h1{font-size:24px;} .report-frame{min-height:500px;} .tab{padding:10px 12px;} }
</style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <a class="brand brand-link" href="./index.html" data-tab-target="overview" aria-label="Return to dashboard home">
      <img src="./logo-icon.svg" alt="Turtle logo" class="brand-logo">
      <div>
        <h1 class="brand-title">${esc(manifest.title || 'Turtle - Test Dashboard')}</h1>
        <p class="sub">${esc(manifest.subtitle || '')}</p>
      </div>
    </a>
    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Toggle theme">Theme: System</button>
  </div>
  <div class="meta">
    <span>Last run: <strong><time data-iso="${esc(summary.generatedAt)}">${esc(summary.generatedAt)}</time></strong>${summary.runSource === 'local' ? ' <span class="pill neutral" title="Generated locally (not CI)">local</span>' : ''}</span>
    ${summary.ref ? `<span>Branch: <strong>${esc(summary.ref)}</strong></span>` : ''}
    ${summary.sha ? `<span>Commit: <code>${esc(summary.sha)}</code></span>` : ''}
    ${summary.commitMessage ? `<span>Message: <strong>${esc(summary.commitMessage)}</strong></span>` : ''}
  </div>
  <div class="actions">
    ${summary.runId && repo ? `<a class="btn" target="_blank" rel="noopener noreferrer" href="${esc(repo)}/actions/runs/${esc(summary.runId)}">Run log</a>` : ''}
    ${repo ? `<a class="btn" target="_blank" rel="noopener noreferrer" href="${esc(repo)}">Repository</a>` : ''}
  </div>

  <div class="tabs" role="tablist" aria-label="Dashboard sections">
    <button type="button" class="tab" role="tab" aria-selected="true" aria-controls="tab-overview" id="tabbtn-overview" data-tab="overview">Overview</button>
    <button type="button" class="tab" role="tab" aria-selected="false" aria-controls="tab-permissions" id="tabbtn-permissions" data-tab="permissions" tabindex="-1">Permissions</button>
    <button type="button" class="tab" role="tab" aria-selected="false" aria-controls="tab-notifications" id="tabbtn-notifications" data-tab="notifications" tabindex="-1">Notifications</button>
    <button type="button" class="tab" role="tab" aria-selected="false" aria-controls="tab-coverage" id="tabbtn-coverage" data-tab="coverage" tabindex="-1">PHP coverage</button>
    <button type="button" class="tab" role="tab" aria-selected="false" aria-controls="tab-playwright" id="tabbtn-playwright" data-tab="playwright" tabindex="-1">Playwright report</button>
  </div>

  <section class="tab-panel" role="tabpanel" id="tab-overview" aria-labelledby="tabbtn-overview" data-tab-panel="overview">
  ${manifestWarnings.length ? `
  <div class="warning-box" role="status" aria-label="Manifest warnings">
    <strong>⚠️ Manifest warnings (non-blocking)</strong>
    <ul>${manifestWarnings.map(w => `<li>${esc(w)}</li>`).join('')}</ul>
  </div>` : ''}
  <div class="grid">
    <div class="card">
      <h3>Overall status</h3>
      <div class="big">${badge(overallStatus)}</div>
      <div class="small">Latest automated run</div>
    </div>
    <div class="card">
      <h3>Playwright E2E</h3>
      <div class="big"><span class="kpi-pass">${playwright.stats.passed}</span> / ${playwright.stats.total} passed</div>
      <div class="small">${playwright.stats.failed} failed · ${playwright.stats.skipped} skipped · ${playwright.stats.flaky || 0} flaky · ${fmtDur(playwright.stats.durationMs)}</div>
    </div>
    <div class="card">
      <h3>PHPUnit</h3>
      ${phpunit ? `<div class="big"><span class="kpi-pass">${phpunit.tests - phpunit.failures - phpunit.errors - phpunit.skipped}</span> / ${phpunit.tests} passed</div>
      <div class="small">${phpunit.failures} failures · ${phpunit.errors} errors · ${phpunit.skipped} skipped${phpunit.assertions != null ? ` · ${phpunit.assertions} assertions` : ''}</div>`
      : `<div class="big muted">—</div><div class="small">No PHPUnit report loaded for this run.</div>`}
    </div>
    <div class="card">
      <h3>PHP code coverage</h3>
      ${phpCoverage ? `<div class="big">${fmtPct(phpCoverage.linesPct)}</div>
      <div class="small">Lines: ${phpCoverage.linesCovered ?? '—'} / ${phpCoverage.linesTotal ?? '—'}${phpCoverage.functionsPct != null ? ` · Functions: ${fmtPct(phpCoverage.functionsPct)}` : ''}</div>`
      : `<div class="big muted">—</div><div class="small">No PHP coverage report loaded for this run. (Expected <code>coverage/clover.xml</code> or <code>coverage/coverage-summary.json</code>.)</div>`}
    </div>
    <div class="card">
      <h3>Functional coverage (app areas)</h3>
      <div class="big"><span class="kpi-pass">${coveredAreas}</span> / ${totalAreas}</div>
      <div class="small">${fmtPct(functionalPct)} of listed app areas verified by passing E2E checks</div>
    </div>
    <div class="card">
      <h3>Stability (last ${stability.recentRuns} runs)</h3>
      <div class="big"><span class="kpi-pass">${stability.passedRuns}</span> / ${stability.recentRuns}</div>
      <div class="small">${stability.failedRuns} failed runs · Last green: ${esc(summary.lastGreenAt || '—')}</div>
    </div>
    <div class="card">
      <h3>A11y warnings</h3>
      ${(() => { const n = Array.isArray(a11yWarnings) ? a11yWarnings.length : 0; return `<div class="big"><span class="${n > 0 ? 'kpi-warn' : 'kpi-pass'}">${n}</span></div>`; })()}
      <div class="small">Non-blocking serious/moderate findings (critical issues fail)</div>
    </div>
    <div class="card">
      <h3>Permissions</h3>
      <div class="big"><span class="kpi-pass">${permissionsTotal.pass}</span> / ${permissionsTotal.total}</div>
      <div class="small">${permissionsTotal.fail} failed · ${permissionsTotal.mixed} partial · ${permissionsTotal.notRun} not run · ${permissionsTotal.notVerified} not verified</div>
    </div>
    <div class="card">
      <h3>Default permissions</h3>
      <div class="big">${permissionsRuns.default.status === 'not_run' ? '<span class="muted">NOT RUN</span>' : `<span class="kpi-pass">${permissionsRuns.default.passed}</span> / ${permissionsRuns.default.total} passed`}</div>
      <div class="small">${permissionsRuns.default.status === 'not_run' ? 'Manual run only (never automatic).' : `${permissionsRuns.default.failed} failed · ${permissionsRuns.default.skipped} skipped · ${fmtDur(permissionsRuns.default.durationMs)}`}</div>
    </div>
    <div class="card">
      <h3>Custom permissions</h3>
      <div class="big">${permissionsRuns.custom.status === 'not_run' ? '<span class="muted">NOT RUN</span>' : `<span class="kpi-pass">${permissionsRuns.custom.passed}</span> / ${permissionsRuns.custom.total} passed`}</div>
      <div class="small">${permissionsRuns.custom.status === 'not_run' ? 'Manual run only (never automatic).' : `${permissionsRuns.custom.failed} failed · ${permissionsRuns.custom.skipped} skipped · ${fmtDur(permissionsRuns.custom.durationMs)}`}</div>
    </div>
    <div class="card">
      <h3>In-app notifications</h3>
      <div class="big"><span class="kpi-pass">${inAppNotifStats.pass}</span> / ${inAppNotifStats.total}</div>
      <div class="small">${inAppNotifStats.fail} failed · ${inAppNotifStats.mixed} partial · ${inAppNotifStats.notRun} not run · ${inAppNotifStats.notVerified} not verified</div>
    </div>
    <div class="card">
      <h3>Email notifications</h3>
      <div class="big"><span class="kpi-pass">${emailNotifStats.pass}</span> / ${emailNotifStats.total}</div>
      <div class="small">${emailNotifStats.fail} failed · ${emailNotifStats.mixed} partial · ${emailNotifStats.notRun} not run · ${emailNotifStats.notVerified} not verified</div>
    </div>
  </div>

  <h2>Verified user scope (plain language)</h2>
  <p class="section-lead">This section explains what was checked for each kind of person who uses Turtle. It is written in plain language on purpose.</p>
  <div class="persona-grid">
    ${personaCards.map(p => `
    <div class="card persona">
      <div class="head">
        <div>
          <p class="name">${esc(p.label)}</p>
          <div class="summary">${esc(p.summary)}</div>
        </div>
        ${badge(p.status)}
      </div>
      <ul>
        ${p.checks.map(c => `<li>${esc(c)}</li>`).join('')}
      </ul>
      <div class="counts">${p.total ? `${p.passed}/${p.total} checks passed · ${p.failed} failed · ${p.skipped} skipped` : 'No automated checks mapped yet for this person.'}</div>
    </div>`).join('')}
  </div>

  <h2>PHPUnit breakdown</h2>
  <p class="section-lead">Unit vs Integration suite results (from JUnit).</p>
  <div class="table-scroll">
  <table>
    <thead><tr><th>Suite</th><th>Tests</th><th>Failures</th><th>Errors</th><th>Skipped</th><th>Assertions</th></tr></thead>
    <tbody>
      ${(phpunit && phpunit.suites && phpunit.suites.length) ? phpunit.suites.map(su => `<tr>
        <td>${esc(su.name)}</td><td>${su.tests}</td><td>${su.failures}</td><td>${su.errors}</td><td>${su.skipped}</td><td>${su.assertions || '—'}</td>
      </tr>`).join('') : `<tr><td colspan="6" class="muted">No PHPUnit suite breakdown available.</td></tr>`}
    </tbody>
  </table>
  </div>

  <h2>PHP coverage by directory</h2>
  <p class="section-lead">Where PHP code coverage is strongest/weakest (from clover).</p>
  <div class="table-scroll">
  <table>
    <thead><tr><th>Directory</th><th>Line coverage</th><th>Lines covered</th><th>Uncovered lines</th></tr></thead>
    <tbody>
      ${(phpCoverage && phpCoverage.directories && phpCoverage.directories.length) ? phpCoverage.directories.map(d => `<tr>
        <td><code>${esc(d.dir)}</code></td><td>${fmtPct(d.pct)}</td><td>${d.covered} / ${d.statements}</td><td>${d.uncovered}</td>
      </tr>`).join('') : `<tr><td colspan="4" class="muted">No coverage report loaded.</td></tr>`}
    </tbody>
  </table>
  </div>

  <h2>App area coverage</h2>
  <p class="section-lead">Each area of the app we intend to cover, and whether the latest run verified it.</p>
  <div class="table-scroll">
  <table>
    <thead><tr><th>App area</th><th>Status</th><th>Passed</th><th>Failed</th><th>Skipped</th><th>Duration</th></tr></thead>
    <tbody>
      ${areaRows.map(a => `<tr>
        <td>${esc(a.label)}</td>
        <td>${badge(a.status)}</td>
        <td>${a.total ? a.passed : '—'}</td>
        <td>${a.total ? a.failed : '—'}</td>
        <td>${a.total ? a.skipped : '—'}</td>
        <td>${a.total ? fmtDur(a.durationMs) : '—'}</td>
      </tr>`).join('')}
    </tbody>
  </table>
  </div>

  <h2>Playwright suites (by file)</h2>
  <div class="table-scroll">
  <table>
    <thead><tr><th>Suite / file</th><th>Passed</th><th>Failed</th><th>Skipped</th><th>Total</th><th>Duration</th></tr></thead>
    <tbody>
      ${[...playwright.byFile.values()].map(f => `<tr>
        <td><code>${esc(f.file)}</code></td>
        <td>${f.passed}</td>
        <td>${f.failed}</td>
        <td>${f.skipped}</td>
        <td>${f.total}</td>
        <td>${fmtDur(f.durationMs)}</td>
      </tr>`).join('') || `<tr><td colspan="6" class="muted">No Playwright results loaded. Run the E2E tests to generate <code>e2e/test-results/results.json</code>.</td></tr>`}
    </tbody>
  </table>
  </div>

  <h2>Persona × area matrix</h2>
  <p class="section-lead">A quick view of which app area was covered for each user type by passing checks (rows = areas, columns = user types).</p>
  <div class="table-scroll">
  <table class="matrix">
    <thead><tr><th>App area</th>${(manifest.personas||[]).map(p=>`<th title="${esc(p.label)}">${esc(p.short || p.label)}</th>`).join('')}</tr></thead>
    <tbody>
      ${(manifest.areas||[]).map(a => {
        const cells = (manifest.personas||[]).map(p => {
          const files = (a.specs||[]).filter(f => (p.specs||[]).includes(f));
          if (!files.length) return '<td class="muted">—</td>';
          const st = statusForFiles(files, playwright.byFile);
          const icon = st === 'passed' ? '✅' : st === 'failed' ? '❌' : st === 'skipped' ? '⏭️' : '⬜';
          return `<td title="${esc(p.label + ': ' + st)}">${icon}</td>`;
        }).join('');
        return `<tr><td><strong>${esc(a.label)}</strong></td>${cells}</tr>`;
      }).join('')}
    </tbody>
  </table>
  </div>

  <h2>Test details (failures first)</h2>
  <p class="section-lead">Individual Playwright checks from the latest run. Failure details are shown when available.</p>
  <div class="table-scroll">
  <table>
    <thead><tr><th>Status</th><th>Test</th><th>Duration</th><th>Details</th></tr></thead>
    <tbody>
      ${playwright.tests.slice().sort((a,b)=> (a.status==='failed'?0:1)-(b.status==='failed'?0:1)).map(t => `<tr>
        <td>${badge(t.status === 'passed' ? 'passed' : t.status === 'skipped' ? 'skipped' : 'failed')}</td>
        <td><code>${esc(t.file)}</code><div>${esc(t.title)}</div></td>
        <td>${fmtDur(t.durationMs)}</td>
        <td>${t.error ? `<pre style="white-space:pre-wrap;margin:0;font-size:12px;color:#b91c1c">${esc(t.error)}</pre>` : '<span class="muted">—</span>'}</td>
      </tr>`).join('') || `<tr><td colspan="4" class="muted">No Playwright test details loaded.</td></tr>`}
    </tbody>
  </table>
  </div>

  <h2>Top uncovered PHP files (from coverage)</h2>
  <p class="section-lead">Highest-value files to cover next (from PHPUnit/clover coverage when available).</p>
  <div class="table-scroll">
  <table>
    <thead><tr><th>File</th><th>Line coverage</th><th>Lines covered</th><th>Uncovered lines</th></tr></thead>
    <tbody>
      ${(phpCoverage && phpCoverage.topUncovered && phpCoverage.topUncovered.length) ? phpCoverage.topUncovered.map(f => `<tr>
        <td><code>${esc(f.name)}</code></td>
        <td>${fmtPct(f.pct)}</td>
        <td>${f.covered} / ${f.statements}</td>
        <td>${f.uncovered}</td>
      </tr>`).join('') : `<tr><td colspan="4" class="muted">No coverage report loaded (run PHPUnit with coverage to populate this table).</td></tr>`}
    </tbody>
  </table>
  </div>

  <h2>Coverage trend</h2>
  <p class="section-lead">PHP line coverage % over recent runs (when coverage data is recorded).</p>
  ${renderCoverageChart(history)}

  <h2>A11y warnings (non-blocking)</h2>
  <p class="section-lead">Serious/moderate accessibility findings detected by axe smoke checks. These are reported but do not fail the run; critical issues do fail.</p>
  <div class="table-scroll">
  <table class="report-table">
    <thead><tr><th>Page</th><th>Impact</th><th>Rule</th><th>Nodes</th><th>Help</th></tr></thead>
    <tbody>
      ${(Array.isArray(a11yWarnings) && a11yWarnings.length) ? a11yWarnings.slice(0,80).map(w => `<tr>
        <td><code>${esc(w.page)}</code></td>
        <td>${esc(w.impact)}</td>
        <td><code>${esc(w.id)}</code></td>
        <td>${esc(String(w.nodes ?? ''))}</td>
        <td>${esc(w.help || '')}</td>
      </tr>`).join('') : '<tr><td colspan="5" class="muted">No non-blocking a11y warnings recorded.</td></tr>'}
    </tbody>
  </table>
  </div>

  <h2>Slowest tests</h2>
  <p class="section-lead">Top slowest Playwright tests in this run (useful for spotting regressions/timeouts).</p>
  <div class="table-scroll">
  <table class="report-table">
    <thead><tr><th>Time</th><th>Status</th><th>Suite</th><th>Test</th></tr></thead>
    <tbody>
    ${[...playwright.tests].sort((a,b)=> (b.durationMs||0)-(a.durationMs||0)).slice(0,10).map(r => `<tr>
      <td>${fmtDur(r.durationMs)}</td>
      <td><span class="status ${r.status}">${esc(r.status)}</span></td>
      <td>${esc(r.suite || r.file || '')}</td>
      <td>${esc(r.title)}</td>
    </tr>`).join('') || '<tr><td colspan="4">No test results.</td></tr>'}
    </tbody>
  </table>
  </div>

  <h2>Known gaps / safe test doubles</h2>
  <div class="note">
    <ul style="margin:0; padding-left:18px;">
      <li><strong>Real Google OAuth:</strong> connect/callback/disconnect are not run against real Google (safe UI/state checks only).</li>
      <li><strong>Real self-update:</strong> update apply is never executed; only safe progress/check UI behavior is verified.</li>
      <li><strong>Real AI provider calls:</strong> AI assistant is checked for UI/config flow; provider responses are not depended on from real external APIs.</li>
      <li><strong>Email delivery:</strong> verified via local Mailpit, not a real external SMTP provider.</li>
      <li><strong>Browser coverage:</strong> primarily Chromium desktop; includes a mobile viewport smoke check.</li>
    </ul>
  </div>

  <h2>Recent runs</h2>
  <p class="section-lead">History is kept by the dashboard generator (last ${maxHistory} runs). Only pass/fail runs are shown.</p>
  ${renderHistoryChart(passFailHistory)}
  <div class="table-scroll" style="margin-top:14px;">
  <table>
    <thead><tr><th>When (local time)</th><th>Commit</th><th>Playwright</th><th>PHPUnit</th><th>PHP coverage</th><th>Default perms</th><th>Custom perms</th><th>Status</th></tr></thead>
    <tbody>
      ${passFailHistory.slice().reverse().map(r => {
        const pr = r.playwright || {};
        const u = r.phpunit;
        const c = r.phpCoverage;
        const pText = pr.total != null ? `${pr.passed}/${pr.total} passed${pr.failed ? `, ${pr.failed} failed` : ''}` : '—';
        const uText = u ? `${u.tests - u.failures - u.errors - u.skipped}/${u.tests} passed` : '—';
        const cText = c ? fmtPct(c.linesPct) : '—';
        const fmtRun = (text, hasData, hasFailures) => {
          if (!hasData) return '<span class="muted">—</span>';
          return `<span class="${hasFailures ? 'kpi-fail' : 'kpi-pass'}">${esc(text)}</span>`;
        };
        const fmtPerm = (p) => {
          if (!p || p.status === 'not_run' || !p.total) return '<span class="muted">—</span>';
          const text = `${p.passed}/${p.total} passed${p.failed ? `, ${p.failed} failed` : ''}`;
          const cls = p.failed > 0 ? 'kpi-fail' : 'kpi-pass';
          return `<span class="${cls}">${esc(text)}</span>`;
        };
        return `<tr>
          <td><time data-iso="${esc(r.generatedAt || '')}">${esc(r.generatedAt || '')}</time></td>
          <td><code>${esc((r.sha || r.runNumber || '—').toString())}</code></td>
          <td>${fmtRun(pText, pr.total != null, (pr.failed || 0) > 0)}</td>
          <td>${fmtRun(uText, !!u, !!u && ((u.failures || 0) + (u.errors || 0) > 0))}</td>
          <td>${esc(cText)}</td>
          <td>${fmtPerm(r.permissions && r.permissions.default)}</td>
          <td>${fmtPerm(r.permissions && r.permissions.custom)}</td>
          <td>${badge(r.overallStatus || 'not_run')}</td>
        </tr>`;
      }).join('') || `<tr><td colspan="8" class="muted">No runs recorded yet.</td></tr>`}
    </tbody>
  </table>
  </div>

  <h2>Notes</h2>
  <div class="note">
    <ul style="margin:0; padding-left:18px;">
      <li><strong>What “verified” means:</strong> an automated check ran and passed for that area/person in the latest run. It does not mean every possible situation was tested.</li>
      <li><strong>Safe test doubles:</strong> Google sign-in (OAuth) and real self-updates are checked with safe test doubles/UI checks, not against real external services or real upgrades.</li>
      <li><strong>Coverage:</strong> “Functional coverage” counts app areas with passing E2E checks. “PHP code coverage” comes from PHPUnit/E2E instrumented runs when those reports are provided to the generator.</li>
      <li><strong>How to reproduce:</strong> run <code>./scripts/test.sh</code> for the full suite, or <code>./scripts/test.sh e2e</code> for Playwright only.</li>
    </ul>
  </div>
  </section>

  <section class="tab-panel" role="tabpanel" id="tab-notifications" aria-labelledby="tabbtn-notifications" data-tab-panel="notifications" hidden>
    <h2>Notifications</h2>
    <p class="section-lead">Every in-app and email notification the app can send, with its trigger, receiver(s), scope, and the automated verification status for that trigger/scope.</p>
    <div class="note" style="margin-bottom:14px;">
      <strong>Status key:</strong> PASS = all mapped automated checks passed. FAIL = a mapped check failed. NOT RUN = mapped checks were not found in loaded results. NOT VERIFIED = no automated check is mapped yet.
    </div>
    <div class="subtabs" role="tablist" aria-label="Notification channels" data-subtab-group="notifications">
      <button type="button" class="subtab" role="tab" aria-selected="true" aria-controls="subtab-inapp" id="subtabbtn-inapp" data-subtab="inapp" data-subtab-group="notifications">In-app</button>
      <button type="button" class="subtab" role="tab" aria-selected="false" aria-controls="subtab-email" id="subtabbtn-email" data-subtab="email" data-subtab-group="notifications" tabindex="-1">Email</button>
    </div>
    <div class="subtab-panel" role="tabpanel" id="subtab-inapp" aria-labelledby="subtabbtn-inapp" data-subtab-panel="inapp" data-subtab-group="notifications">
      <h3>In-app notifications</h3>
      <p class="section-lead">Notifications written to the in-app notification center (bell/notifications list).</p>
      ${renderNotificationTable((manifest.notifications && manifest.notifications.inApp) || [], phpunit, verificationPlaywright)}
    </div>
    <div class="subtab-panel" role="tabpanel" id="subtab-email" aria-labelledby="subtabbtn-email" data-subtab-panel="email" data-subtab-group="notifications" hidden>
      <h3>Email notifications</h3>
      <p class="section-lead">Emails sent by the app (transactional and notification emails). Delivery in tests is verified via local Mailpit unless noted.</p>
      ${renderNotificationTable((manifest.notifications && manifest.notifications.email) || [], phpunit, verificationPlaywright)}
    </div>
  </section>

  <section class="tab-panel" role="tabpanel" id="tab-permissions" aria-labelledby="tabbtn-permissions" data-tab-panel="permissions" hidden>
    <h2>Permissions</h2>
    <p class="section-lead">What each role can and cannot do based on permissions (including outside-scope boundaries). Rows are backed by automated PHPUnit and/or Playwright checks when mapped.</p>
    <div class="note" style="margin-bottom:14px;">
      <strong>Status key:</strong> PASS = all mapped automated checks passed. FAIL = a mapped check failed. NOT RUN = mapped checks were not found in loaded results. NOT VERIFIED = no automated check is mapped yet.
    </div>
    <div class="subtabs" role="tablist" aria-label="Permission roles" data-subtab-group="permissions">
      ${permissionRoles.map((r, i) => `<button type="button" class="subtab" role="tab" aria-selected="${i===0?'true':'false'}" aria-controls="subtab-permissions-${esc(r.key)}" id="subtabbtn-permissions-${esc(r.key)}" data-subtab="${esc(r.key)}" data-subtab-group="permissions"${i===0?'':' tabindex="-1"'}>${esc(r.label)}</button>`).join('')}
    </div>
    ${permissionRoles.map((r, i) => `<div class="subtab-panel" role="tabpanel" id="subtab-permissions-${esc(r.key)}" aria-labelledby="subtabbtn-permissions-${esc(r.key)}" data-subtab-panel="${esc(r.key)}" data-subtab-group="permissions"${i===0?'':' hidden'}>
      <h3>${esc(r.label)}</h3>
      <p class="section-lead">Verified permission and outside-scope boundaries for the ${esc(r.label.toLowerCase())} role.</p>
      ${renderVisibilityTable(permissions[r.key] || [], phpunit, verificationPlaywright)}
    </div>`).join('')}
  </section>

  <section class="tab-panel" role="tabpanel" id="tab-playwright" aria-labelledby="tabbtn-playwright" data-tab-panel="playwright" hidden>
    <div class="report-frame-wrap">
      <iframe class="report-frame" data-report="playwright" data-frame-src="./playwright/index.html" title="Playwright report" loading="lazy" scrolling="no"></iframe>
    </div>
  </section>

  <section class="tab-panel" role="tabpanel" id="tab-coverage" aria-labelledby="tabbtn-coverage" data-tab-panel="coverage" hidden>
    <div class="report-frame-wrap">
      <iframe class="report-frame" data-report="coverage" data-frame-src="./coverage-report/index.html" title="PHP coverage report" loading="lazy" scrolling="no"></iframe>
    </div>
  </section>
</div>
<script>
(function(){
  const root = document.documentElement;
  const btn = document.getElementById('theme-toggle');
  const key = 'turtle-dashboard-theme';

  function systemTheme(){
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  function resolvedTheme(mode){
    return (mode === 'light' || mode === 'dark') ? mode : systemTheme();
  }

  function measureFrameHeight(frame){
    const doc = frame.contentDocument;
    if(!doc || !doc.documentElement || !doc.body) return null;
    const html = doc.documentElement;
    const body = doc.body;
    // Measure without collapsing to 0px (collapsing causes parent scroll jump).
    const h = Math.max(
      body.scrollHeight, body.offsetHeight,
      html.scrollHeight, html.offsetHeight, html.clientHeight
    );
    const minH = window.innerWidth <= 700 ? 500 : 700;
    return Math.max(minH, h + 12);
  }

  function resizeFrame(frame, opts){
    if(frame.__turtleResizing) return;
    frame.__turtleResizing = true;
    const preserveScroll = !!(opts && opts.preserveScroll);
    const allowShrink = !!(opts && opts.allowShrink);
    const parentY = window.scrollY;
    try {
      const minH = window.innerWidth <= 700 ? 500 : 700;
      let next = null;
      if (allowShrink) {
        // Full remeasure for real navigations: temporarily relax height, measure, restore.
        // Keep scroll position stable by restoring after both shrink and final height.
        const prevHeight = frame.style.height;
        frame.style.height = minH + 'px';
        if (preserveScroll) window.scrollTo(0, parentY);
        next = measureFrameHeight(frame);
        if (next == null) { frame.style.height = prevHeight; if (preserveScroll) window.scrollTo(0, parentY); return; }
      } else {
        next = measureFrameHeight(frame);
        if (next == null) return;
        const prev = parseInt(frame.style.height, 10) || 0;
        // Only grow during observer/mutation updates to avoid scroll jump.
        if (prev && next < prev) next = prev;
      }
      const prev = parseInt(frame.style.height, 10) || 0;
      if (Math.abs(prev - next) > 2 || !frame.style.height) {
        frame.style.height = next + 'px';
      }
      frame.setAttribute('scrolling', 'no');
      frame.style.overflow = 'hidden';
    } catch (e) {
      // Cross-origin or inaccessible frame; ignore.
    } finally {
      if (preserveScroll) window.scrollTo(0, parentY);
      frame.__turtleIgnoreResizeUntil = Date.now() + 400;
      frame.__turtleResizing = false;
    }
  }

  function scheduleResize(frame, opts){
    if (frame.__turtleResizing) return;
    if (frame.__turtleIgnoreResizeUntil && Date.now() < frame.__turtleIgnoreResizeUntil) return;
    try {
      if(frame.__turtleResizePending) cancelAnimationFrame(frame.__turtleResizePending);
      frame.__turtleResizePending = requestAnimationFrame(() => {
        frame.__turtleResizePending = null;
        if (frame.__turtleResizing || (frame.__turtleIgnoreResizeUntil && Date.now() < frame.__turtleIgnoreResizeUntil)) return;
        resizeFrame(frame, opts || { preserveScroll: true, allowShrink: false });
      });
    } catch(e) { resizeFrame(frame, opts || { preserveScroll: true, allowShrink: false }); }
  }

  function observeFrameResize(frame){
    try {
      const doc = frame.contentDocument;
      if(!doc || !doc.body) return;
      if(frame.__turtleResizeObserver) frame.__turtleResizeObserver.disconnect();
      if(frame.__turtleMutationObserver) frame.__turtleMutationObserver.disconnect();
      const onResizeSignal = () => {
        if (frame.__turtleResizing || (frame.__turtleIgnoreResizeUntil && Date.now() < frame.__turtleIgnoreResizeUntil)) return;
        scheduleResize(frame, { preserveScroll: true, allowShrink: false });
      };
      if(window.ResizeObserver){
        const ro = new ResizeObserver(onResizeSignal);
        ro.observe(doc.documentElement || doc.body);
        ro.observe(doc.body);
        frame.__turtleResizeObserver = ro;
      }
      if(window.MutationObserver){
        const mo = new MutationObserver(onResizeSignal);
        mo.observe(doc.body, {childList:true, subtree:true, attributes:true, characterData:true});
        frame.__turtleMutationObserver = mo;
      }
    } catch (e) {
      // ignore
    }
  }

  function syncFrameTheme(frame, opts){
    try {
      const doc = frame.contentDocument;
      if(!doc || !doc.documentElement) return;
      const mode = resolvedTheme(window.__dashTheme || 'system');
      const report = frame.getAttribute('data-report') || '';
      const isPlaywright = report === 'playwright' || (doc.title || '').toLowerCase().includes('playwright');
      const isCoverage = report === 'coverage' || /coverage/i.test(doc.title || '') || !!doc.querySelector('.breadcrumb, .table-bordered, .progress-bar');

      doc.documentElement.setAttribute('data-theme', mode);
      doc.documentElement.style.colorScheme = mode;
      if(doc.body) doc.body.style.colorScheme = mode;

      let style = doc.getElementById('turtle-dashboard-theme-bridge');
      if(!style){
        style = doc.createElement('style');
        style.id = 'turtle-dashboard-theme-bridge';
        (doc.head || doc.documentElement).appendChild(style);
      }

      if(isPlaywright){
        doc.documentElement.classList.toggle('dark-mode', mode === 'dark');
        doc.documentElement.classList.toggle('light-mode', mode === 'light');
        if(doc.body){
          doc.body.classList.toggle('dark-mode', mode === 'dark');
          doc.body.classList.toggle('light-mode', mode === 'light');
        }
        style.textContent = ':root{color-scheme:' + mode + ' !important;} html,body{min-height:auto !important;height:auto !important;}';
      } else if(isCoverage){
        if(mode === 'dark'){
          style.textContent = ''
            + ':root{color-scheme:dark !important;}'
            + 'html,body{background:#0f1720 !important;color:#e5edf5 !important;}'
            + '.container,.container-fluid,header,footer,.breadcrumb{background:#0f1720 !important;color:#e5edf5 !important;border-color:#2a3642 !important;}'
            + '.breadcrumb-item,.breadcrumb-item.active{color:#e5edf5 !important;}'
            + 'a{color:#7db7ff !important;}'
            + '.table,.table-bordered,table{background:#17212b !important;color:#e5edf5 !important;border-color:#2a3642 !important;}'
            + '.table td,.table th,table td,table th{border-color:#2a3642 !important;color:#e5edf5 !important;background-color:#17212b !important;}'
            + 'thead th,thead td{background:#1a2530 !important;color:#e5edf5 !important;}'
            + '.progress{background:#243240 !important;}'
            + '.table-success,table td.success,table th.success,td.success,th.success,td.covered-line,tr.success td{background:#163a2a !important;color:#b7f0d0 !important;}'
            + '.table-warning,table td.warning,table th.warning,td.warning,th.warning,td.warning-line,tr.warning td{background:#5a4300 !important;color:#ffe9a8 !important;}'
            + '.table-danger,table td.danger,table th.danger,td.danger,th.danger,td.uncovered-line,tr.danger td{background:#4a1f26 !important;color:#ffd0d6 !important;}'
            + '.bg-success,.progress-bar.bg-success{background-color:#1f8a5b !important;color:#fff !important;}'
            + '.bg-warning,.progress-bar.bg-warning{background-color:#d59e0b !important;color:#1f2937 !important;}'
            + '.bg-danger,.progress-bar.bg-danger{background-color:#d83a3a !important;color:#fff !important;}'
            + '.popover,.tooltip,.dropdown-menu{background:#17212b !important;color:#e5edf5 !important;border-color:#2a3642 !important;}'
            + '.octicon{fill:currentColor !important;}'
            + 'code,pre{background:#1f2b36 !important;color:#e5edf5 !important;}'
            + '.source table,.source tbody,.source tr,.source td,.source th{background:#17212b !important;color:#e5edf5 !important;border-color:#2a3642 !important;}'
            + 'td.lineNumber,th.lineNumber,.line-number{background:#1a2530 !important;color:#9fb3c8 !important;}'
            + 'td.lineCoverage,th.lineCoverage{background:#1a2530 !important;color:#9fb3c8 !important;}'
            + 'span.success,span.covered{background:#163a2a !important;color:#b7f0d0 !important;}'
            + 'span.warning{background:#5a4300 !important;color:#ffe9a8 !important;}'
            + 'span.danger,span.uncovered{background:#4a1f26 !important;color:#ffd0d6 !important;}'
            + 'pre .keyword,code .keyword,span.keyword,.keyword{color:#93c5fd !important;}'
            + 'pre .comment,code .comment,span.comment,.comment{color:#8b9eb0 !important;}'
            + 'pre .string,code .string,span.string,.string{color:#86efac !important;}'
            + 'pre .default,code .default,pre .html,code .html,span.default,.default,span.html,.html{color:#e5edf5 !important;}'
            + '.token-keyword{color:#93c5fd !important;}.token-string{color:#86efac !important;}.token-comment{color:#8b9eb0 !important;}'
            + 'td.codeLine,.codeLine,td.lineNumber a,td.text-end a{color:#e5edf5 !important;}'
            + '.text-muted,small,.small{color:#a8b8c8 !important;}';
        } else {
          style.textContent = ':root{color-scheme:light !important;} html,body{background:#ffffff !important;color:#1f2937 !important;} a{color:#2563eb !important;}';
        }
      } else {
        style.textContent = mode === 'dark'
          ? ':root{color-scheme:dark !important;} html,body{background:#0f1720 !important;color:#e5edf5 !important;} a{color:#7db7ff !important;}'
          : ':root{color-scheme:light !important;} html,body{background:#ffffff !important;color:#1f2937 !important;} a{color:#2563eb !important;}';
      }

      const allowShrink = !!(opts && opts.allowShrink);
      observeFrameResize(frame);
      // Single resize pass. Repeated delayed shrink-resizes cause scroll snap-back.
      resizeFrame(frame, { preserveScroll: true, allowShrink });
    } catch (e) {
      // Cross-origin or inaccessible frame; ignore.
    }
  }

  function syncAllFrameThemes(){
    document.querySelectorAll('iframe.report-frame').forEach(frame => syncFrameTheme(frame, { allowShrink: false }));
  }

  function applyTheme(m){
    window.__dashTheme = m;
    const resolved = resolvedTheme(m);
    if(m === 'light' || m === 'dark') root.setAttribute('data-theme', m);
    else root.removeAttribute('data-theme');
    root.style.colorScheme = resolved;
    if(btn) btn.textContent = 'Theme: ' + (m === 'light' ? 'Light' : m === 'dark' ? 'Dark' : 'System');
    syncAllFrameThemes();
  }

  let mode = 'system';
  try { mode = localStorage.getItem(key) || 'system'; } catch(e) {}
  if(!['light','dark','system'].includes(mode)) mode = 'system';
  applyTheme(mode);
  if(btn) btn.addEventListener('click', function(){
    mode = mode === 'system' ? 'light' : mode === 'light' ? 'dark' : 'system';
    try { localStorage.setItem(key, mode); } catch(e) {}
    applyTheme(mode);
  });
  if(window.matchMedia){
    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const onChange = () => { if((window.__dashTheme || 'system') === 'system') applyTheme('system'); };
    if(mq.addEventListener) mq.addEventListener('change', onChange);
    else if(mq.addListener) mq.addListener(onChange);
  }

  function loadFrameIfNeeded(panelName){
    const panel = document.querySelector('[data-tab-panel="'+panelName+'"]');
    const frame = panel ? panel.querySelector('iframe[data-frame-src]') : null;
    if(frame && !frame.getAttribute('src')){
      frame.addEventListener('load', () => syncFrameTheme(frame, { allowShrink: true }));
      const rawSrc = frame.getAttribute('data-frame-src');
      if(rawSrc){
        try {
          const parsed = new URL(rawSrc, location.href);
          if((parsed.protocol === 'http:' || parsed.protocol === 'https:') && parsed.origin === location.origin){
            frame.setAttribute('src', parsed.toString());
          }
        } catch(e) {}
      }
    } else if(frame) {
      syncFrameTheme(frame, { allowShrink: false });
      setTimeout(() => resizeFrame(frame, { preserveScroll: true, allowShrink: false }), 50);
    }
  }

  function selectTab(name, opts){
    const tabs = Array.from(document.querySelectorAll('[data-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-tab-panel]'));
    if(!tabs.some(t => t.dataset.tab === name)) name = 'overview';
    tabs.forEach(t => {
      const on = t.dataset.tab === name;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
    });
    panels.forEach(p => { p.hidden = p.dataset.tabPanel !== name; });
    if(name === 'playwright' || name === 'coverage') loadFrameIfNeeded(name);
    if(opts && opts.updateHash){
      const url = new URL(location.href);
      url.hash = name === 'overview' ? '' : 'tab=' + encodeURIComponent(name);
      history.replaceState(null, '', url.toString());
    }
    if(opts && opts.scroll) window.scrollTo({top:0, behavior:'smooth'});
  }

  function selectSubtab(group, name){
    const tabs = Array.from(document.querySelectorAll('[data-subtab][data-subtab-group="' + group + '"]'));
    const panels = Array.from(document.querySelectorAll('[data-subtab-panel][data-subtab-group="' + group + '"]'));
    if(!tabs.length) return;
    if(!tabs.some(t => t.dataset.subtab === name)) name = tabs[0].dataset.subtab;
    tabs.forEach(t => {
      const on = t.dataset.subtab === name;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
    });
    panels.forEach(p => { p.hidden = p.dataset.subtabPanel !== name; });
  }

  document.querySelectorAll('[data-tab]').forEach(tab => {
    tab.addEventListener('click', () => selectTab(tab.dataset.tab, {updateHash:true}));
    tab.addEventListener('keydown', (e) => {
      if(e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const tabs = Array.from(document.querySelectorAll('[data-tab]'));
      const i = tabs.indexOf(tab);
      const next = e.key === 'ArrowRight' ? tabs[(i+1)%tabs.length] : tabs[(i-1+tabs.length)%tabs.length];
      next.focus();
      selectTab(next.dataset.tab, {updateHash:true});
      e.preventDefault();
    });
  });

  document.querySelectorAll('[data-subtab]').forEach(tab => {
    const group = tab.dataset.subtabGroup || 'default';
    tab.addEventListener('click', () => selectSubtab(group, tab.dataset.subtab));
    tab.addEventListener('keydown', (e) => {
      if(e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const tabs = Array.from(document.querySelectorAll('[data-subtab][data-subtab-group="' + group + '"]'));
      const i = tabs.indexOf(tab);
      const next = e.key === 'ArrowRight' ? tabs[(i+1)%tabs.length] : tabs[(i-1+tabs.length)%tabs.length];
      next.focus();
      selectSubtab(group, next.dataset.subtab);
      e.preventDefault();
    });
  });

  document.querySelectorAll('[data-tab-target]').forEach(link => {
    link.addEventListener('click', (e) => {
      if(e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      const url = new URL(location.href);
      url.hash = '';
      history.replaceState(null, '', url.toString());
      location.reload();
    });
  });

  document.querySelectorAll('iframe.report-frame').forEach(frame => {
    frame.addEventListener('load', () => syncFrameTheme(frame, { allowShrink: true }));
  });
  window.addEventListener('resize', () => {
    document.querySelectorAll('iframe.report-frame').forEach(frame => {
      if(frame.getAttribute('src')) resizeFrame(frame, { preserveScroll: true, allowShrink: true });
    });
  });

  const hash = (location.hash || '').replace(/^#/, '');
  const m = hash.match(/(?:^|&)tab=([^&]+)/);
  if(m) selectTab(decodeURIComponent(m[1]), {updateHash:false});
  selectSubtab('inapp');

  // Render timestamps in viewer's local timezone.
  const fmt = new Intl.DateTimeFormat(undefined, { dateStyle:'medium', timeStyle:'long' });
  document.querySelectorAll('time[data-iso]').forEach(function(el){
    const iso = el.getAttribute('data-iso');
    if(!iso) return;
    const d = new Date(iso);
    if(isNaN(d.getTime())) return;
    el.textContent = fmt.format(d);
    el.title = iso + ' (UTC)';
  });
})();
</script>
<footer style="margin-top:24px;padding:16px 8px 4px;border-top:1px solid var(--border,#d0d7de);text-align:center;font-size:12px;color:var(--muted,#57606a);">
  <div>Self-contained report. Machine-readable companions: <code>latest.json</code>, <code>history.json</code>, <code>permissions-status.json</code> (generated with this page).</div>
  <div style="margin-top:6px;">Copyright &copy; ${new Date().getUTCFullYear()} Turtle</div>
</footer>
</body>
</html>`;
writeTextAtomic(path.join(outDir, 'index.html'), html);
writeTextAtomic(path.join(outDir, '.nojekyll'), '');
console.log(`Dashboard written to ${path.join(outDir, 'index.html')}`);
console.log(`  Playwright: ${playwright.stats.passed}/${playwright.stats.total} passed, ${playwright.stats.failed} failed, ${playwright.stats.skipped} skipped`);
console.log(`  Areas covered: ${coveredAreas}/${totalAreas}`);

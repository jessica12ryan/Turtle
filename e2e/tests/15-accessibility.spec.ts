import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { loginAsAdmin } from './helpers';

type A11yWarning = { page: string; id: string; impact: string; help: string; nodes: number };

function recordWarnings(pagePath: string, violations: any[]) {
  const out = path.resolve(process.cwd(), 'test-results/a11y-warnings.json');
  let all: A11yWarning[] = [];
  try { all = JSON.parse(fs.readFileSync(out, 'utf8')); } catch {}
  for (const v of violations) {
    all.push({ page: pagePath, id: v.id, impact: v.impact || 'unknown', help: v.help || '', nodes: (v.nodes || []).length });
  }
  fs.mkdirSync(path.dirname(out), { recursive: true });
  fs.writeFileSync(out, JSON.stringify(all, null, 2));
}

test.describe('Accessibility smoke (axe)', () => {
  test('key public pages have no critical accessibility violations', async ({ page }) => {
    for (const pathName of ['/login', '/listings', '/forgot-password']) {
      await page.goto(pathName);
      const results = await new AxeBuilder({ page }).analyze();
      const warnings = results.violations.filter(v => ['serious', 'moderate'].includes(v.impact || ''));
      recordWarnings(pathName, warnings);
      const critical = results.violations.filter(v => v.impact === 'critical');
      expect(critical, `Critical a11y issues on ${pathName}: ${critical.map((v: any) => v.id).join(', ')}`).toEqual([]);
    }
  });

  test('key authenticated pages have no critical accessibility violations', async ({ page }) => {
    await loginAsAdmin(page);
    for (const pathName of ['/home', '/tickets', '/properties']) {
      await page.goto(pathName);
      const results = await new AxeBuilder({ page }).analyze();
      const warnings = results.violations.filter(v => ['serious', 'moderate'].includes(v.impact || ''));
      recordWarnings(pathName, warnings);
      const critical = results.violations.filter(v => v.impact === 'critical');
      expect(critical, `Critical a11y issues on ${pathName}: ${critical.map((v: any) => v.id).join(', ')}`).toEqual([]);
    }
  });
});

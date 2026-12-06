import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { loginAsAdmin } from './helpers';

test.describe('Accessibility smoke (axe)', () => {
  test('key public pages have no critical accessibility violations', async ({ page }) => {
    for (const path of ['/login', '/listings', '/forgot-password']) {
      await page.goto(path);
      const results = await new AxeBuilder({ page }).analyze();
      const critical = results.violations.filter(v => v.impact === 'critical');
      expect(critical, `Critical a11y issues on ${path}: ${critical.map(v => v.id).join(', ')}`).toEqual([]);
    }
  });

  test('key authenticated pages have no critical accessibility violations', async ({ page }) => {
    await loginAsAdmin(page);
    for (const path of ['/home', '/tickets', '/properties']) {
      await page.goto(path);
      const results = await new AxeBuilder({ page }).analyze();
      const critical = results.violations.filter(v => v.impact === 'critical');
      expect(critical, `Critical a11y issues on ${path}: ${critical.map(v => v.id).join(', ')}`).toEqual([]);
    }
  });
});

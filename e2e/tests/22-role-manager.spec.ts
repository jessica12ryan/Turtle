import { expect, test } from '@playwright/test';
import { expectPageOk, login, seeded } from './helpers';

test.describe('Property manager scope', () => {
  test('property manager can access day-to-day management areas', async ({ page }) => {
    await login(page, seeded.manager.email, seeded.manager.password);

    for (const path of ['/home', '/properties', '/tenants', '/tickets', '/leases', '/resources', '/do-not-rent', '/calendar', '/preventive-maintenance', '/rent', '/applications', '/guest-chats', '/profile']) {
      await expectPageOk(page, path);
    }
  });

  test('property manager cannot access admin-only settings', async ({ page }) => {
    await login(page, seeded.manager.email, seeded.manager.password);

    for (const path of ['/settings', '/updates/progress']) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      const blocked = status === 403 || status === 404 || /\/(home|login|403)$/.test(url) || (await page.locator('body').textContent() || '').includes('403');
      expect(blocked, `${path} should be blocked for property manager (status ${status}, url ${url})`).toBeTruthy();
    }
  });
});

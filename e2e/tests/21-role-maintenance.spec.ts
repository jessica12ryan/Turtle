import { expect, test } from '@playwright/test';
import { expectPageOk, login, seeded } from './helpers';

test.describe('Maintenance worker scope', () => {
  test('maintenance worker can access work areas', async ({ page }) => {
    await login(page, seeded.maintenance.email, seeded.maintenance.password);

    await expectPageOk(page, '/home');
    await expectPageOk(page, '/properties');
    await expectPageOk(page, '/tenants');
    await expectPageOk(page, '/tickets');
    await expectPageOk(page, '/preventive-maintenance');
    await expectPageOk(page, '/profile');
  });

  test('maintenance worker cannot access admin-only areas', async ({ page }) => {
    await login(page, seeded.maintenance.email, seeded.maintenance.password);

    for (const path of ['/settings', '/staff/create', '/guest-chats', '/applications']) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      const blocked = status === 403 || status === 404 || /\/(home|login|403)$/.test(url) || (await page.locator('body').textContent() || '').includes('403');
      expect(blocked, `${path} should be blocked for maintenance (status ${status}, url ${url})`).toBeTruthy();
    }
  });
});

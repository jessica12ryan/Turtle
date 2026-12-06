import { expect, test } from '@playwright/test';
import { expectPageOk, login, seeded } from './helpers';

test.describe('Resident (tenant) scope', () => {
  test('resident can sign in and use allowed areas', async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);

    await expectPageOk(page, '/home');
    await expectPageOk(page, '/properties');
    await expectPageOk(page, '/tickets');
    await expectPageOk(page, '/resources');
    await expectPageOk(page, '/leases');
    await expectPageOk(page, '/profile');

    // Can create a maintenance ticket
    await page.goto('/tickets/create');
    await expect(page.locator('body')).not.toContainText('403');
    await expect(page.locator('input[name="subject"], textarea[name="subject"]').first()).toBeVisible();

    // Profile shows their info
    await page.goto('/profile');
    await expect(page.locator('body')).toContainText(seeded.tenant.name);
  });

  test('resident cannot access admin/staff management pages', async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);

    for (const path of ['/settings', '/staff', '/staff/create', '/guest-chats', '/do-not-rent', '/calendar', '/preventive-maintenance', '/updates/progress']) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      // Should be blocked: redirect away, 403, or 404
      const blocked = status === 403 || status === 404 || /\/(home|login|403)$/.test(url) || (await page.locator('body').textContent() || '').includes('403');
      expect(blocked, `${path} should be blocked for resident (status ${status}, url ${url})`).toBeTruthy();
    }
  });
});

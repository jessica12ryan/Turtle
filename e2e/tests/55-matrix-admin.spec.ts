import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers';

test.describe('Administrator access matrix (good = allowed)', () => {
  test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
  });

  test('admin can access key areas', async ({ page }) => {
    const allowed = [
      '/home', '/properties', '/tenants', '/leases', '/rent', '/tickets', '/staff', '/resources',
      '/do-not-rent', '/calendar', '/preventive-maintenance', '/applications', '/guest-chats', '/profile', '/notifications', '/settings'
    ];
    for (const path of allowed) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      expect(status, `${path} status`).toBeLessThan(500);
      expect(/\/login$/.test(url), `${path} should not redirect to login`).toBeFalsy();
      expect(status, `${path} should be accessible`).not.toBe(403);
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    }
  });

  test('admin setup route behaves safely when already installed', async ({ page }) => {
    await page.goto('/setup');
    // installed system should redirect away from setup
    await expect(page).not.toHaveURL(/\/setup$/);
  });
});

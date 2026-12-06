import { expect, test } from '@playwright/test';
import { login, seeded } from './helpers';

test.describe('Maintenance access matrix (good = allowed or safely blocked)', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, seeded.maintenance.email, seeded.maintenance.password);
  });

  test('maintenance can access allowed areas', async ({ page }) => {
    const allowed = ['/home', '/tickets', '/properties', '/tenants', '/staff', '/preventive-maintenance', '/profile', '/notifications'];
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

  test('maintenance is safely blocked from restricted areas', async ({ page }) => {
    const blocked = ['/settings', '/settings?tab=updates', '/guest-chats', '/applications', '/rent', '/leases', '/resources', '/do-not-rent', '/calendar', '/setup'];
    for (const path of blocked) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      const body = await page.locator('body').textContent() || '';
      const isBlocked = /\/(home|login)$/.test(url) || status === 403 || body.includes('403') || body.includes('Forbidden') || body.toLowerCase().includes('not found');
      expect(isBlocked, `maintenance should be blocked from ${path} (status ${status}, url ${url})`).toBeTruthy();
    }
  });

  test('maintenance can use messaging/notification endpoints', async ({ page }) => {
    expect((await page.request.get('/messages/unread')).status()).toBe(200);
    expect((await page.request.get('/notifications/unread')).status()).toBe(200);
  });
});

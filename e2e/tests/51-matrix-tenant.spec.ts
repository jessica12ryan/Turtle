import { expect, test } from '@playwright/test';
import { login, seeded } from './helpers';

test.describe('Tenant access matrix (good = allowed or safely blocked)', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);
  });

  test('tenant can access allowed areas', async ({ page }) => {
    const allowed = [
      '/home', '/tickets', '/profile', '/notifications', '/leases', '/resources', '/properties'
    ];
    for (const path of allowed) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      expect(status, `${path} status`).toBeLessThan(500);
      expect(/\/login$/.test(url), `${path} should not redirect to login`).toBeFalsy();
      // 403 would be bad for an allowed area
      expect(status, `${path} should be accessible`).not.toBe(403);
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    }
  });

  test('tenant is safely blocked from restricted areas', async ({ page }) => {
    const blocked = [
      '/staff', '/settings', '/settings?tab=updates', '/guest-chats', '/calendar', '/preventive-maintenance', '/do-not-rent', '/applications', '/setup', '/tenants', '/rent'
    ];
    for (const path of blocked) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      const body = await page.locator('body').textContent() || '';
      const isBlocked = /\/(home|login)$/.test(url) || status === 403 || body.includes('403') || body.includes('Forbidden') || body.toLowerCase().includes('not found');
      expect(isBlocked, `tenant should be blocked from ${path} (status ${status}, url ${url})`).toBeTruthy();
    }
  });

  test('tenant sees Documents link but not Tenants or Rent links', async ({ page }) => {
    await page.goto('/home');
    const sidebar = page.locator('#sidebar');
    await expect(sidebar.getByRole('link', { name: 'Documents', exact: true })).toBeVisible();
    await expect(sidebar.getByRole('link', { name: 'Tenants', exact: true })).toHaveCount(0);
    await expect(sidebar.getByRole('link', { name: 'Rent', exact: true })).toHaveCount(0);
  });

  test('tenant can use messaging/notification endpoints', async ({ page }) => {
    const unread = await page.request.get('/messages/unread');
    expect(unread.status()).toBe(200);
    const notifs = await page.request.get('/notifications/unread');
    expect(notifs.status()).toBe(200);
  });
});

function resStatus(res: any): number { return res?.status?.() ?? 0; }

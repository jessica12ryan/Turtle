import { expect, test } from '@playwright/test';

test.describe('Guest access matrix (good = allowed public or safely blocked)', () => {
  test('guest can use public/auth/setup-accessible pages', async ({ page }) => {
    // Public / allowed
    const allowed = ['/login', '/forgot-password', '/listings', '/applications/create', '/onboarding'];
    for (const path of allowed) {
      const res = await page.goto(path);
      expect(res?.status() ?? 0, `${path} should load`).toBeLessThan(400);
      await expect(page.locator('body')).toBeVisible();
    }
    // Setup wizard: after install it redirects safely (good/expected)
    await page.goto('/setup');
    await expect(page).toHaveURL(/\/(login|setup)$/);
  });

  test('guest is safely blocked from private areas', async ({ page }) => {
    const blocked = [
      '/home', '/properties', '/tenants', '/leases', '/rent', '/tickets', '/staff',
      '/resources', '/do-not-rent', '/calendar', '/preventive-maintenance',
      '/guest-chats', '/profile', '/settings', '/settings?tab=updates', '/notifications'
    ];
    for (const path of blocked) {
      await page.goto(path);
      const url = page.url();
      const ok = /\/login$/.test(url) || /\/setup$/.test(url);
      expect(ok, `guest should be blocked from ${path} (got ${url})`).toBeTruthy();
    }
  });

  test('guest cannot access private API/data endpoints', async ({ page }) => {
    const endpoints = ['/messages/unread', '/notifications/unread', '/tickets/1', '/properties/1'];
    for (const path of endpoints) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      const blocked = /\/login$/.test(url) || /\/setup$/.test(url) || status === 403 || status === 404;
      expect(blocked, `guest should be blocked from ${path} (status ${status}, url ${url})`).toBeTruthy();
    }
  });
});

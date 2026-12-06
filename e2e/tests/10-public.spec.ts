import { expect, test } from '@playwright/test';

test.describe('Public visitor scope', () => {
  test('public listings and sign-in pages are reachable', async ({ page }) => {
    await page.context().clearCookies();
    const listings = await page.goto('/listings');
    expect(listings?.status()).toBe(200);
    await expect(page.getByTestId('login-link')).toBeVisible();
    await expect(page.getByTestId('listing-card').first()).toBeVisible();

    const login = await page.goto('/login');
    expect(login?.status()).toBe(200);
    await expect(page.locator('#email')).toBeVisible();

    const forgot = await page.goto('/forgot-password');
    expect(forgot?.status()).toBe(200);
    await expect(page.locator('body')).toContainText(/Forgot|Reset/i);
  });

  test('public cannot access private pages', async ({ page }) => {
    await page.context().clearCookies();
    for (const path of ['/home', '/settings', '/tickets', '/staff', '/messages/unread']) {
      const res = await page.goto(path);
      const url = page.url();
      const status = res?.status() ?? 0;
      const blocked = /\/(login|listings|setup)$/.test(url) || status === 401 || status === 403;
      expect(blocked, `${path} should redirect/block public (status ${status}, url ${url})`).toBeTruthy();
    }
  });
});

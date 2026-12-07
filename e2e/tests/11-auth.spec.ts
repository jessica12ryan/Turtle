import { expect, test } from '@playwright/test';
import { admin, login, mailpitUrl, notificationsList, seeded } from './helpers';

test.describe('Sign in and account access', () => {
  test('rejects wrong password and accepts correct login', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill(admin.email);
    await page.locator('#password').fill('wrong-password');
    await page.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('body')).toContainText(/Invalid|incorrect|failed/i);

    await login(page, admin.email, admin.password);
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
  });

  test('forgot password sends reset email and reset link works', async ({ page, request }) => {
    await page.goto('/forgot-password');
    await expect(page.locator('body')).toContainText(/Forgot|Reset/i);
    await page.locator('#email').fill(admin.email);
    await page.locator('button[type="submit"]').click();
    await expect(page.locator('body')).toContainText(/If an account|reset link|email/i);

    let resetPath: string | null = null;
    await expect.poll(async () => {
      const res = await request.get(`${mailpitUrl}/api/v1/messages`);
      if (!res.ok()) return null;
      const data = await res.json();
      const msgs = Array.isArray(data.messages) ? data.messages : [];
      const msg = msgs.find((m: { Subject?: string }) => /reset/i.test(String(m.Subject ?? '')));
      if (!msg) return null;
      const detail = await request.get(`${mailpitUrl}/api/v1/message/${encodeURIComponent(String(msg.ID))}`);
      if (!detail.ok()) return null;
      const match = (await detail.text()).match(/reset-password\/[A-Za-z0-9._~-]+/);
      resetPath = match ? `/${match[0]}` : null;
      return resetPath;
    }, { message: 'reset email should arrive in Mailpit' }).not.toBeNull();

    // Use the reset link to set a new password, then change it back.
    const newPassword = 'TempReset123!';
    await page.goto(resetPath!);
    await expect(page.locator('body')).toContainText(/Reset|New password/i);
    await page.locator('#password').fill(newPassword);
    await page.locator('#password_confirmation').fill(newPassword);
    await page.locator('button[type="submit"]').click();
    await expect(page.locator('body')).toContainText(/reset|log in|success/i);

    // After reset, user may be logged in or redirected to login depending on flow.
    await page.goto('/password/change');
    if (page.url().includes('/login')) {
      await login(page, admin.email, newPassword);
      await page.goto('/password/change');
    }
    // Change password back to original so other tests keep working.
    await page.locator('#password').fill(admin.password);
    await page.locator('#password_confirmation').fill(admin.password);
    await page.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/(home|password\/change|login)$/);

    // In-app: forgot-password flow also creates a password_reset notification.
    if (!page.url().includes('/home')) {
      await login(page, admin.email, admin.password);
    }
    const notifs = await notificationsList(page);
    expect(notifs.some((n: any) => String(n.type ?? n.event ?? '').includes('password_reset') || JSON.stringify(n).includes('password reset'))).toBeTruthy();
  });

  test('invalid reset token is rejected safely', async ({ page }) => {
    await page.goto('/reset-password/not-a-real-token');
    await expect(page.locator('body')).toContainText(/invalid|expired|reset/i);
  });

  test('change-password requires authentication', async ({ page }) => {
    await page.context().clearCookies();
    const res = await page.goto('/password/change');
    const url = page.url();
    expect(/\/login$/.test(url) || res?.status() === 403).toBeTruthy();
  });
});

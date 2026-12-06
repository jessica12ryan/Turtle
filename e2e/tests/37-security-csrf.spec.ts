import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers';

test.describe('Security (CSRF protection)', () => {
  test('key POST endpoints reject missing or invalid CSRF token', async ({ page }) => {
    await loginAsAdmin(page);

    const endpoints = [
      '/settings/general',
      '/tickets/1/comment',
      '/resources',
    ];

    for (const path of endpoints) {
      const missing = await page.request.post(path, { form: { name: 'x' }, maxRedirects: 0 });
      expect([302, 400, 403, 419], `${path} missing csrf`).toContain(missing.status());

      const invalid = await page.request.post(path, { form: { _csrf: 'bad-token', name: 'x' }, maxRedirects: 0 });
      expect([302, 400, 403, 419], `${path} invalid csrf`).toContain(invalid.status());
    }

    // Logout with bad CSRF must not log the user out.
    const badLogout = await page.request.post('/logout', { form: { _csrf: 'bad-token' }, maxRedirects: 0 });
    expect([302, 400, 403, 419], 'logout invalid csrf').toContain(badLogout.status());
    await page.goto('/home');
    await expect(page).toHaveURL(/\/home$/);
  });
});

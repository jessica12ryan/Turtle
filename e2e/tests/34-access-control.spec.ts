import { expect, test } from '@playwright/test';
import { login, seeded } from './helpers';

test.describe('Access control boundaries', () => {
  test('resident cannot perform admin/staff POST actions', async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);
    // grab a csrf token from a page the resident can access
    await page.goto('/profile');
    const csrf = await page.locator('input[name="_csrf"]').first().inputValue();

    const blockedPosts = [
      '/settings/general',
      '/settings/mail',
      '/staff',
      '/updates/apply',
      '/settings/backup',
    ];

    for (const path of blockedPosts) {
      const res = await page.request.post(path, { form: { _csrf: csrf, name: 'x' } });
      const status = res.status();
      // Accept redirect to login/home, 403, 404. 200 would be bad if it actually performed action.
      const ok = [302, 303, 401, 403, 404].includes(status) || (status === 200 && (await res.text()).includes('login'));
      expect(ok, `POST ${path} should be blocked for resident (got ${status})`).toBeTruthy();
    }
  });

  test('public cannot access authenticated API endpoints', async ({ page }) => {
    await page.context().clearCookies();
    const res = await page.request.get('/messages/unread', { maxRedirects: 0 });
    expect([302, 401, 403]).toContain(res.status());
  });
});

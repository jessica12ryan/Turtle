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

  test('resident cannot access another tenant ticket by direct URL (IDOR check)', async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);
    // Ticket 3 belongs to another tenant/property in seeded data.
    const res = await page.goto('/tickets/3');
    const status = res?.status() ?? 0;
    const url = page.url();
    const body = await page.locator('body').textContent() || '';
    const blocked = status === 403 || status === 404 || /\/(home|tickets|login|403)$/.test(url) || body.includes('403') || body.includes('not found') || body.includes('Not Found');
    // If the app allows viewing, at least ensure it's not an admin-only leak; prefer blocked.
    expect(blocked, `Resident should not access another tenant ticket (status ${status}, url ${url})`).toBeTruthy();
  });

  test('resident cannot POST to admin-only endpoints (IDOR/CSRF boundary)', async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);
    // Try to create a resource as resident (should be forbidden)
    const res = await page.request.post('/resources', { form: { name: 'x', url: 'https://example.com' }, maxRedirects: 0 });
    expect([302, 403]).toContain(res.status());
    if (res.status() === 302) {
      expect(res.headers()['location'] || '').not.toContain('/resources?');
    }
  });
});

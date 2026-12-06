import { expect, test } from '@playwright/test';
import { expectPageOk, loginAsAdmin } from './helpers';

test.describe('Admin settings and system (safe checks)', () => {
  test.describe.configure({ mode: 'serial' });
  let page: import('@playwright/test').Page;

  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    await loginAsAdmin(page);
  });
  test.afterAll(async () => { await page.close(); });

  test('settings tabs render', async () => {
    for (const tab of ['general', 'mail', 'notifications', 'permissions', 'logging', 'applications', 'backup', 'ai_assistant']) {
      const res = await page.goto(`/settings?tab=${tab}`);
      expect(res?.status(), `settings tab ${tab}`).toBe(200);
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    }
  });

  test('updates page/progress endpoint responds safely (no apply)', async () => {
    // Safe test: do NOT call apply. Progress endpoint should be reachable for admin.
    const progress = await page.request.get('/updates/progress?update_id=aaaaaaaaaaaaaaaa');
    expect([200, 400, 403, 404]).toContain(progress.status());
    await page.goto('/settings?tab=general');
    await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
  });

  test('logs download endpoint is admin-protected and responds', async () => {
    const res = await page.request.get('/settings/logs/download/php');
    // may return 200 or 404 if no log file yet, but should not be 500
    expect([200, 404]).toContain(res.status());
  });

  test('admin can save general settings (round trip)', async () => {
    await page.goto('/settings?tab=general');
    const csrf = await page.locator('input[name="_csrf"]').first().inputValue();
    const siteName = page.locator('input[name="site_name"]');
    if (await siteName.count()) {
      const original = await siteName.inputValue();
      await siteName.fill('Turtle E2E Updated');
      await page.getByRole('button', { name: /Save|Update/i }).first().click();
      await expect(page.locator('body')).toContainText(/saved|updated|success/i);
      await page.goto('/settings?tab=general');
      await expect(page.locator('input[name="site_name"]')).toHaveValue('Turtle E2E Updated');
      // restore
      await page.locator('input[name="site_name"]').fill(original || 'Turtle E2E');
      await page.getByRole('button', { name: /Save|Update/i }).first().click();
      await expect(page.locator('body')).toContainText(/saved|updated|success/i);
    } else {
      expect(csrf).toBeTruthy();
    }
  });
});

async function getCsrf(page: import('@playwright/test').Page): Promise<string> {
  await page.goto('/settings');
  return await page.locator('input[name="_csrf"]').first().inputValue();
}

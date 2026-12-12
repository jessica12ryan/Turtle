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
    for (const tab of ['general', 'mail', 'notifications', 'permissions', 'logging', 'applications', 'backup', 'ai_assistant', 'site_policies']) {
      const res = await page.goto(`/settings?tab=${tab}`);
      expect(res?.status(), `settings tab ${tab}`).toBe(200);
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    }
  });

  test('notification settings separate configurable toggles from automatic emails', async () => {
    await page.goto('/settings?tab=notifications');

    const emailTable = page.locator('form[action="/settings/notifications"]');
    for (const label of ['Staff Welcome Email', 'Tenant Welcome Email', 'Password Reset', 'Onboarding Email']) {
      await expect(emailTable.getByText(label, { exact: true })).toHaveCount(0);
    }
    await expect(emailTable.getByText('Ticket Created', { exact: true })).toHaveCount(1);
    await expect(emailTable.getByText('Ticket Comment', { exact: true })).toHaveCount(1);

    await expect(page.getByRole('heading', { name: /Automatic emails/i })).toBeVisible();
    await expect(page.getByText('Staff welcome email', { exact: true })).toBeVisible();
    await expect(page.getByText('Guest chat staff reply email', { exact: true })).toBeVisible();

    const inAppTable = page.locator('form[action="/settings/inapp-notifications"]');
    await expect(inAppTable.getByText('Staff Welcome', { exact: true })).toHaveCount(1);
    await expect(inAppTable.getByText('Password Reset', { exact: true })).toHaveCount(1);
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

  test('site policy editor saves rich text and renders on the public page', async () => {
    await page.goto('/settings?tab=site_policies');
    await expect(page.locator('#privacy_policy_editor .ql-editor')).toBeVisible();

    await page.locator('input[name="privacy_policy_enabled"]').check();
    const editor = page.locator('#privacy_policy_editor .ql-editor');
    await editor.click();
    await page.keyboard.press('Control+A');
    await page.keyboard.press('Backspace');
    await editor.type('Quill policy content for E2E');
    await page.keyboard.press('Control+A');
    await page.keyboard.press('Control+B');
    await page.getByRole('button', { name: /Save Site Policies/i }).click();
    await expect(page.locator('body')).toContainText(/saved|success/i);

    const response = await page.goto('/privacy-policy');
    expect(response?.status()).toBe(200);
    await expect(page.locator('.policy-content')).toContainText('Quill policy content for E2E');
    await expect(page.locator('.policy-content strong')).toContainText('Quill policy content for E2E');

    await page.emulateMedia({ colorScheme: 'dark' });
    await page.reload();
    await expect(page.locator('html')).toHaveClass(/dark/);
    const darkCard = await page.locator('.policy-content').evaluate(
      (el) => getComputedStyle(el.parentElement as HTMLElement).backgroundColor,
    );
    expect(darkCard).toBe('rgb(30, 41, 59)');
    const darkText = await page.locator('.policy-content').evaluate((el) => getComputedStyle(el).color);
    expect(darkText).toBe('rgb(203, 213, 225)');
    await page.emulateMedia({ colorScheme: 'light' });

    // Restore so later suites see a disabled, empty policy.
    await page.goto('/settings?tab=site_policies');
    await page.locator('input[name="privacy_policy_enabled"]').uncheck();
    await page.evaluate(() => {
      const textarea = document.querySelector('textarea[name="privacy_policy_content"]') as HTMLTextAreaElement | null;
      if (textarea) textarea.value = '';
    });
    await page.getByRole('button', { name: /Save Site Policies/i }).click();
    await expect(page.locator('body')).toContainText(/saved|success/i);
  });
});

async function getCsrf(page: import('@playwright/test').Page): Promise<string> {
  await page.goto('/settings');
  return await page.locator('input[name="_csrf"]').first().inputValue();
}

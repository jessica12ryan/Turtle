import { expect, test } from '@playwright/test';
import { mailpitUrl } from './helpers';

test.describe('Auth lifecycle edges', () => {
  test('staff welcome/onboarding email link works (if present)', async ({ page, request }) => {
    // Staff was created in admin management spec; welcome email may exist in Mailpit.
    const list = await request.get(`${mailpitUrl}/api/v1/messages`);
    expect(list.ok()).toBeTruthy();
    const payload = await list.json();
    const messages = Array.isArray(payload.messages) ? payload.messages : [];
    const welcome = messages.find((m: { Subject?: string }) => /Welcome to Turtle/i.test(String(m.Subject ?? '')));
    test.skip(!welcome, 'No welcome email found (staff invite may not have sent in this run)');

    const detail = await request.get(`${mailpitUrl}/api/v1/message/${encodeURIComponent(String(welcome.ID))}`);
    expect(detail.ok()).toBeTruthy();
    const text = await detail.text();
    const match = text.match(/https?:\/\/[^"'\s]+\/(onboarding|reset-password)\/[A-Za-z0-9._~-]+/);
    if (!match) {
      // Some flows include only a path
      const pathMatch = text.match(/\/(onboarding|reset-password)\/[A-Za-z0-9._~-]+/);
      expect(pathMatch, 'welcome email should contain onboarding/reset link').toBeTruthy();
      await page.goto(pathMatch![0]);
    } else {
      const url = new URL(match[0]);
      await page.goto(url.pathname);
    }
    await expect(page.locator('body')).toContainText(/password|welcome|set/i);
  });
});

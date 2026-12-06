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
    // Staff welcome currently links to /login with a temporary password.
    const match = text.match(/https?:\/\/[^"'\s]+\/(?:login|onboarding|reset-password)[^"'\s]*/);
    const pathMatch = text.match(/\/(?:login|onboarding|reset-password)(?:\/[A-Za-z0-9._~-]+)?/);
    const target = match ? new URL(match[0]).pathname : (pathMatch ? pathMatch[0] : null);
    expect(target, 'welcome email should contain a login/onboarding link').toBeTruthy();
    await page.goto(target!);
    await expect(page.locator('body')).toContainText(/sign in|password|welcome|set|log in/i);
  });
});

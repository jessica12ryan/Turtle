import { expect, test } from '@playwright/test';
import { login, admin } from './helpers';

test.describe('Guest chat flow', () => {
  test('visitor can start a guest chat and admin can see it', async ({ page }) => {
    await page.goto('/listings');
    const sendBtn = page.getByRole('button', { name: /Send Message|Send another message/i }).first();
    await expect(sendBtn).toBeVisible();
    await sendBtn.click();
    const panel = page.locator('[data-testid="message-panel"]').first();
    await panel.locator('input[name="guest_name"]').fill('E2E Guest');
    await panel.locator('input[name="guest_email"]').fill('e2e-guest@turtle-e2e.invalid');
    await panel.locator('textarea[name="body"]').fill('Hello, is this still available?');
    await panel.getByRole('button', { name: /Send Message/i }).click();

    await expect(page.locator('body')).toContainText(/message|conversation|chat|sent/i);
    await expect(page).toHaveURL(/\/listings\/.+/);

    await login(page, admin.email, admin.password);
    await page.goto('/guest-chats');
    await expect(page.locator('body')).toContainText(/E2E Guest|e2e-guest@turtle-e2e.invalid|No Tenant Property|Hello/i);
  });
});

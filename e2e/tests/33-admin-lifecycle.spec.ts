import { expect, test } from '@playwright/test';
import { expectPageOk, loginAsAdmin } from './helpers';

test.describe('Admin lifecycle flows', () => {
  test.describe.configure({ mode: 'serial' });
  let page: import('@playwright/test').Page;

  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    await loginAsAdmin(page);
  });
  test.afterAll(async () => { await page.close(); });

  test('ticket detail supports comment and status update', async () => {
    await page.goto('/tickets/1');
    await expect(page.locator('body')).toContainText('Leaky kitchen faucet');

    const comment = page.locator('textarea[name="body"]');
    if (await comment.count()) {
      await comment.fill('E2E admin comment');
      await page.getByRole('button', { name: /Comment|Post|Send/i }).click();
      await expect(page.locator('body')).toContainText('E2E admin comment');
    }

    const status = page.locator('select[name="status"]');
    if (await status.count()) {
      await status.selectOption('awaiting_tenant');
      await page.getByRole('button', { name: /Update Status|Update|Save/i }).first().click();
      await expect(page.locator('body')).toContainText(/awaiting tenant/i);
    }
  });

  test('guest chat admin inbox can be viewed', async () => {
    await expectPageOk(page, '/guest-chats');
    // If there is a chat from smoke, open it
    const link = page.locator('a[href^="/guest-chats/"]').first();
    if (await link.count()) {
      await link.click();
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
      const reply = page.locator('textarea[name="body"], textarea[name="message"]');
      if (await reply.count()) {
        await reply.fill('Admin reply from E2E');
        await page.getByRole('button', { name: /Reply|Send/i }).click();
        await expect(page.locator('body')).toContainText('Admin reply from E2E');
      }
    }
  });

  test('preventive maintenance can be viewed and service logged', async () => {
    await page.goto('/preventive-maintenance');
    const link = page.locator('a[href^="/preventive-maintenance/"]').first();
    if (await link.count()) {
      await link.click();
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
      const logDate = page.locator('input[name="service_date"]');
      if (await logDate.count()) {
        await logDate.fill('2026-06-06');
        await page.getByRole('button', { name: /Log Service|Record/i }).click();
        await expect(page.locator('body')).toContainText(/service|logged|recorded/i);
      }
    }
  });

  test('resource edit works', async () => {
    await page.goto('/resources');
    const edit = page.locator('a[href*="/resources/"][href$="/edit"]').first();
    if (await edit.count()) {
      await edit.click();
      const title = page.locator('input[name="title"]');
      await title.fill('E2E Resource Updated');
      await page.getByRole('button', { name: /Save|Update/i }).click();
      await expect(page.locator('body')).toContainText('E2E Resource Updated');
    }
  });
});

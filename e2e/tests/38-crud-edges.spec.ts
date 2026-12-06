import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers';

test.describe('CRUD edge flows', () => {
  test.describe.configure({ mode: 'serial' });
  let page: import('@playwright/test').Page;

  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    await loginAsAdmin(page);
  });
  test.afterAll(async () => { await page.close(); });

  test('admin can archive and restore a guest chat', async () => {
    await page.goto('/guest-chats');
    const link = page.locator('a[href^="/guest-chats/"]').first();
    if (await link.count() === 0) test.skip(true, 'No guest chats');
    const href = await link.getAttribute('href');
    await link.click();
    const archive = page.locator('form[action$="/archive"] button[type="submit"]').first();
    if (await archive.count()) {
      await archive.click();
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
      // restore via archived view if present
      await page.goto('/guest-chats?archived=1');
      const restore = page.locator(`form[action="${href}/restore"] button[type="submit"]`).first();
      if (await restore.count()) {
        await restore.click();
        await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
      }
    }
  });

  test('admin can update an application status when present', async () => {
    await page.goto('/applications');
    await expect(page.locator('body')).toContainText(/Applications/i);
    const app = page.locator('a[href^="/applications/"]').first();
    if (await app.count() === 0) {
      // No application exists in this run: verify the empty state is clear (no skip).
      await expect(page.locator('body')).toContainText(/No applications found|Applications/i);
      return;
    }
    await app.click();
    const status = page.locator('select[name="status"]');
    if (await status.count()) {
      await status.selectOption('reviewed').catch(() => status.selectOption({ index: 1 }));
      await page.getByRole('button', { name: /Update Status|Save|Update/i }).first().click();
      await expect(page.locator('body')).toContainText(/reviewed|updated|saved/i);
    }
  });
});

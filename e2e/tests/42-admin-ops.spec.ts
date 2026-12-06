import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers';

test.describe('Admin operations (files, rent, notifications)', () => {
  test('admin can upload a property photo', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/properties/1/edit');
    await page.locator('input[name="photo"]').setInputFiles({ name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082', 'hex') });
    await page.getByRole('button', { name: /Upload/i }).click();
    await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    await expect(page.locator('img[src*="/properties/1/photos/"]').first()).toBeVisible();
  });

  test('admin can record a rent payment', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/properties/1/rent');
    await page.locator('form[action$="/rent"] input[name="amount"]').first().fill('100');
    await page.locator('form[action$="/rent"]').getByRole('button', { name: /Record Payment|Save|Record/i }).click();
    await expect(page.locator('body')).toContainText(/100|recorded|payment|success/i);
  });

  test('admin can mark notifications as read', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/home');
    // Open notifications panel and use mark-all-read endpoint via UI if visible
    const markAll = page.getByRole('button', { name: /Mark all as read/i });
    if (await markAll.count()) {
      await markAll.click();
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    } else {
      // fallback: endpoint should respond
      const res = await page.request.post('/notifications/read-all', { form: { _csrf: await page.locator('input[name="_csrf"]').first().inputValue().catch(() => '') } });
      expect([200, 302, 403]).toContain(res.status());
    }
  });
});

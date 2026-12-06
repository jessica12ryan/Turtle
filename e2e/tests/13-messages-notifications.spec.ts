import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers';

test.describe('Messages and notifications', () => {
  test('admin can use message and notification endpoints', async ({ page }) => {
    await loginAsAdmin(page);

    const users = await page.request.get('/messages/users');
    expect(users.status()).toBe(200);
    const usersJson = await users.json();
    expect(Array.isArray(usersJson.users || usersJson)).toBeTruthy();

    // Send a message to Bob Maintenance (id 3)
    const csrf = await getCsrf(page);
    const send = await page.request.post('/messages/send', {
      form: { _csrf: csrf, recipient_id: '3', body: 'E2E hello from admin' }
    });
    expect([200, 201, 302]).toContain(send.status());

    const unread = await page.request.get('/messages/unread');
    expect(unread.status()).toBe(200);

    const thread = await page.request.get('/messages/thread?user_id=3');
    expect(thread.status()).toBe(200);

    const notifs = await page.request.get('/notifications/list');
    expect(notifs.status()).toBe(200);

    const readAll = await page.request.post('/notifications/read-all', { form: { _csrf: csrf } });
    expect([200, 204, 302]).toContain(readAll.status());
  });
});

async function getCsrf(page: import('@playwright/test').Page): Promise<string> {
  await page.goto('/settings');
  return await page.locator('input[name="_csrf"]').first().inputValue();
}

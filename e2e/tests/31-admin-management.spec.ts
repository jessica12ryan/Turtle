import { expect, test } from '@playwright/test';
import { expectPageOk, loginAsAdmin } from './helpers';

test.describe('Admin management coverage', () => {
  test.describe.configure({ mode: 'serial' });
  let page: import('@playwright/test').Page;

  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    await loginAsAdmin(page);
  });

  test.afterAll(async () => { await page.close(); });

  test('staff pages and create flow', async () => {
    await expectPageOk(page, '/staff');
    await expectPageOk(page, '/staff/create');
    await page.locator('input[name="name"]').fill('E2E Staff');
    await page.locator('input[name="email"]').fill('e2e-staff@example.com');
    const role = page.locator('select[name="role"]');
    if (await role.count()) await role.selectOption('maintenance');
    // Staff creation may send a welcome email; leave defaults as-is.
    await page.getByRole('button', { name: /Create|Save|Add|Invite/i }).click();
    await expect(page.locator('body')).toContainText('E2E Staff');
  });

  test('tenant pages render and seeded tenant is viewable', async () => {
    await expectPageOk(page, '/tenants');
    await expect(page.locator('body')).toContainText('Tom Tenant');
    await page.goto('/tenants/4');
    await expect(page.locator('body')).toContainText('Tom Tenant');
    await expectPageOk(page, '/tenants/4/edit');
  });

  test('leases and documents pages render', async () => {
    await expectPageOk(page, '/leases');
    await expect(page.locator('body')).toContainText(/Lease/i);
    await page.goto('/leases/1');
    await expect(page.locator('body')).toContainText(/Lease|Wellington/i);
  });

  test('resources CRUD basics', async () => {
    await expectPageOk(page, '/resources');
    await expectPageOk(page, '/resources/create');
    await page.locator('input[name="title"]').fill('E2E Resource');
    await page.locator('input[name="url"]').fill('https://example.com/e2e');
    await page.locator('textarea[name="description"]').fill('Created by E2E.');
    await page.getByRole('button', { name: /Create|Save|Add/i }).click();
    await expect(page.locator('body')).toContainText('E2E Resource');
  });

  test('do-not-rent CRUD basics', async () => {
    await expectPageOk(page, '/do-not-rent');
    await page.goto('/do-not-rent/create');
    await page.locator('input[name="name"]').fill('E2E DNR Person');
    await page.locator('textarea[name="comment"]').fill('Automated test entry.');
    await page.getByRole('button', { name: /Create|Save|Add/i }).click();
    await expect(page.locator('body')).toContainText('E2E DNR Person');
  });

  test('calendar and events render', async () => {
    await expectPageOk(page, '/calendar');
    const res = await page.request.get('/calendar/events?start=2025-01-01&end=2026-12-31');
    expect(res.status()).toBe(200);
  });

  test('preventive maintenance CRUD basics', async () => {
    await expectPageOk(page, '/preventive-maintenance');
    await page.goto('/preventive-maintenance/create');
    await page.locator('input[name="title"]').fill('E2E HVAC Filter');
    const property = page.locator('select[name="property_id"]');
    if (await property.count()) await property.selectOption('1');
    const initial = page.locator('input[name="initial_service_date"]');
    if (await initial.count()) await initial.fill('2026-01-01');
    // pick "Choose a date" mode if present
    const dateMode = page.locator('input[name="next_mode"][value="date"]');
    if (await dateMode.count()) await dateMode.check();
    const nextDate = page.locator('input[name="next_service_date"]');
    if (await nextDate.count()) await nextDate.fill('2026-12-31');
    await page.getByRole('button', { name: /Create|Save|Add/i }).click();
    await expect(page.locator('body')).toContainText('E2E HVAC Filter');
  });

  test('guest chat inbox and notifications/messages endpoints', async () => {
    await expectPageOk(page, '/guest-chats');
    const unread = await page.request.get('/messages/unread');
    expect(unread.status()).toBe(200);
    const notifs = await page.request.get('/notifications/unread');
    expect(notifs.status()).toBe(200);
    await expectPageOk(page, '/notifications');
  });

  test('applications admin list renders', async () => {
    // Best-effort seed so status-update test can exercise a real application.
    const form = await page.request.get('/applications/create');
    const html = await form.text();
    const csrf = html.match(/name="_csrf" value="([^"]+)"/)?.[1] || '';
    const prop = html.match(/<option value="(\d+)"/)?.[1] || '1';
    await page.request.post('/applications', {
      form: {
        _csrf: csrf,
        website: '',
        property_id: prop,
        expected_move_in_date: '2026-08-01',
        primary_last_name: 'E2E',
        primary_first_name: 'Applicant',
        primary_email: 'e2e-app-seed@example.com',
        primary_phone: '(416) 555-1212',
      },
      maxRedirects: 0,
    }).catch(() => null);
    await expectPageOk(page, '/applications');
    await expect(page.locator('body')).toContainText(/Applications/i);
  });

  test('property detail and rent page render', async () => {
    await page.goto('/properties/1');
    await expect(page.locator('body')).toContainText('The Wellington');
    await expectPageOk(page, '/properties/1/rent');
  });
});

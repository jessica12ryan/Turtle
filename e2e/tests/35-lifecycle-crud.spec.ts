import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers';

test.describe('Lifecycle CRUD flows', () => {
  test.describe.configure({ mode: 'serial' });
  let page: import('@playwright/test').Page;

  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    await loginAsAdmin(page);
  });
  test.afterAll(async () => { await page.close(); });

  test('admin can create and edit a property', async () => {
    await page.goto('/properties/create');
    await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    await page.locator('input[name="name"]').fill('E2E Lifecycle Property');
    await page.locator('input[name="address"]').fill('99 Test Ave');
    await page.locator('input[name="city"]').fill('Toronto');
    const province = page.locator('select[name="province"], input[name="province"]');
    if (await province.count()) {
      if (await province.first().evaluate(el => el.tagName.toLowerCase()) === 'select') await province.first().selectOption('ON').catch(()=>{});
      else await province.first().fill('ON');
    }
    const country = page.locator('select[name="country"], input[name="country"]');
    if (await country.count()) {
      if (await country.first().evaluate(el => el.tagName.toLowerCase()) === 'select') await country.first().selectOption('CA').catch(()=>{});
      else await country.first().fill('CA');
    }
    const postal = page.locator('input[name="postal_code"]');
    if (await postal.count()) await postal.fill('M5V 1A1');
    const rent = page.locator('input[name="rent_amount"]');
    if (await rent.count()) await rent.fill('1234');
    await page.getByRole('button', { name: /Create|Save|Add/i }).click();
    await expect(page.locator('body')).toContainText('E2E Lifecycle Property');

    // edit it
    const edit = page.locator('a[href$="/edit"]').filter({ hasText: /Edit/i }).first();
    if (await edit.count()) {
      await edit.click();
      await page.locator('input[name="name"]').fill('E2E Lifecycle Property Updated');
      await page.getByRole('button', { name: /Save|Update/i }).click();
      await expect(page.locator('body')).toContainText('E2E Lifecycle Property Updated');
    }
  });

  test('admin can create and edit a tenant', async () => {
    await page.goto('/tenants/create');
    await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    await page.locator('input[name="name"]').fill('E2E Tenant');
    await page.locator('input[name="email"]').fill('e2e-tenant@example.com');
    const pass = page.locator('input[name="password"]');
    if (await pass.count()) await pass.fill('TenantPass123!');
    const pass2 = page.locator('input[name="password_confirmation"]');
    if (await pass2.count()) await pass2.fill('TenantPass123!');
    await page.getByRole('button', { name: /Create|Save|Add|Invite/i }).click();
    await expect(page.locator('body')).toContainText('E2E Tenant');
  });

  test('admin can review applications list and guest chat page', async () => {
    await page.goto('/applications');
    await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    // open first application if present
    const appLink = page.locator('a[href^="/applications/"]').first();
    if (await appLink.count()) {
      await appLink.click();
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    }
    await page.goto('/guest-chats');
    const chatLink = page.locator('a[href^="/guest-chats/"]').first();
    if (await chatLink.count()) {
      await chatLink.click();
      await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
    }
  });
});

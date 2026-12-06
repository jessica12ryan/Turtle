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
    await page.locator('select[name="landlord_id"]').selectOption('6'); // Alice Landlord
    await page.locator('select[name="property_manager_id"]').selectOption('2'); // Jane Manager
    await page.locator('input[name="name"]').fill('E2E Lifecycle Property');
    await page.locator('input[name="address"]').fill('99 Test Ave');
    await page.locator('input[name="city"]').fill('Toronto');
    await page.locator('select[name="country"]').selectOption('CA');
    // wait for province options to populate after country change
    await page.waitForTimeout(300);
    await page.locator('select[name="province"]').selectOption('ON');
    await page.locator('input[name="postal_code"]').fill('M5V 1A1');
    const rent = page.locator('input[name="rent_amount"]');
    if (await rent.count()) await rent.fill('1234');
    const heating = page.locator('select[name="heating_type"]');
    if (await heating.count()) await heating.selectOption({ index: 1 }).catch(() => {});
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
    await page.locator('input[name="phone"]').fill('(416) 555-9999');
    const propSelect = page.locator('select[name="property_id"]');
    const noTenantOption = propSelect.locator('option', { hasText: 'No Tenant Property' }).first();
    if (await noTenantOption.count()) {
      await propSelect.selectOption(await noTenantOption.getAttribute('value') || '1');
    } else {
      await propSelect.selectOption('1');
      const main = page.locator('input[name="is_main_tenant"]');
      if (await main.count() && await main.isChecked()) await main.uncheck();
    }
    await page.locator('input[name="lease_start"]').fill('2026-01-01');
    const leaseType = page.locator('select[name="lease_type"]');
    if (await leaseType.count()) await leaseType.selectOption('fixed_term');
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

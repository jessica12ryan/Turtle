import { expect, test } from '@playwright/test';
import { loginAsAdmin, seeded } from './helpers';

test.describe('Administrator "View As" (impersonation)', () => {
  test('admin can view as a resident and stop returns to admin', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/view-as');
    await expect(page.locator('body')).toContainText(/View As/i);

    // Start viewing as Tom Tenant (id 4)
    const tenantForm = page.locator('form[action="/view-as/start/4"]:visible');
    await expect(tenantForm).toBeVisible();
    await tenantForm.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(/\/home$/);
    // Impersonation banner should be visible
    await expect(page.locator('body')).toContainText(/Viewing as|Tom Tenant/i);

    // As tenant, settings should not be accessible
    const settingsRes = await page.goto('/settings');
    const blocked = settingsRes?.status() === 403 || /\/(home|403)$/.test(page.url());
    expect(blocked).toBeTruthy();

    // Stop impersonation
    await page.goto('/home');
    const stopForm = page.locator('form[action="/view-as/stop"]:visible');
    await expect(stopForm).toBeVisible();
    await stopForm.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/home$/);
    // Back to admin - settings should be accessible again
    const settingsOk = await page.goto('/settings');
    expect(settingsOk?.status()).toBe(200);
  });

  test('admin cannot impersonate an admin account (not offered)', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/view-as');
    // Should not offer start for admin user id 1
    await expect(page.locator('form[action="/view-as/start/1"]')).toHaveCount(0);
  });

  test('admin can view as property manager and stop', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/view-as');
    const managerForm = page.locator('form[action="/view-as/start/2"]:visible');
    await expect(managerForm).toBeVisible();
    await managerForm.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/home$/);
    await expect(page.locator('body')).toContainText(/Viewing as|Jane Manager/i);
    const stopForm = page.locator('form[action="/view-as/stop"]:visible');
    await expect(stopForm).toBeVisible();
    await stopForm.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/home$/);
  });

  test('admin can view as maintenance and landlord then stop', async ({ page }) => {
    await loginAsAdmin(page);
    for (const [id, name] of [['3', 'Bob Maintenance'], ['6', 'Alice Landlord']]) {
      await page.goto('/view-as');
      const form = page.locator(`form[action="/view-as/start/${id}"]:visible`);
      await expect(form).toBeVisible();
      await form.locator('button[type="submit"]').click();
      await expect(page).toHaveURL(/\/home$/);
      await expect(page.locator('body')).toContainText(new RegExp(`Viewing as|${name}`));
      const stopForm = page.locator('form[action="/view-as/stop"]:visible');
      await expect(stopForm).toBeVisible();
      await stopForm.locator('button[type="submit"]').click();
      await expect(page).toHaveURL(/\/home$/);
    }
  });
});

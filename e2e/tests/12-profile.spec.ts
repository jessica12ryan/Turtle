import { expect, test } from '@playwright/test';
import { login, seeded } from './helpers';

test.describe('Profile', () => {
  test('resident can view and update their profile', async ({ page }) => {
    await login(page, seeded.tenant.email, seeded.tenant.password);
    await page.goto('/profile');
    await expect(page.locator('body')).toContainText(seeded.tenant.name);

    const name = page.locator('input[name="name"]');
    await name.fill('Tom Tenant Updated');
    await page.getByRole('button', { name: 'Update Profile', exact: true }).click();
    await expect(page.locator('body')).toContainText(/saved|updated|success/i);

    await page.goto('/profile');
    await expect(page.locator('input[name="name"]')).toHaveValue('Tom Tenant Updated');

    // Restore name
    await page.locator('input[name="name"]').fill(seeded.tenant.name);
    await page.getByRole('button', { name: 'Update Profile', exact: true }).click();
    await expect(page.locator('body')).toContainText(/saved|updated|success/i);
  });
});

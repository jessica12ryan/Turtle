import { expect, test } from '@playwright/test';

test.describe('Public application flow', () => {
  test('visitor can open and complete key application fields', async ({ page }) => {
    await page.goto('/applications/create');
    await expect(page.locator('body')).toContainText(/Tenancy Application/i);
    await expect(page.locator('select[name="property_id"]')).toBeVisible();
    await expect(page.locator('input[name="primary_first_name"]')).toBeVisible();
    await expect(page.locator('input[name="primary_email"]')).toBeVisible();
    await expect(page.locator('input[name="primary_photo_id"]')).toBeVisible();

    // Fill core fields to confirm form accepts input (full submit depends on many conditional required fields).
    await page.locator('select[name="property_id"]').selectOption({ index: 1 });
    const futureMoveIn = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10);
    await page.locator('input[name="expected_move_in_date"]').fill(futureMoveIn);
    await page.locator('input[name="primary_last_name"]').fill('Applicant');
    await page.locator('input[name="primary_first_name"]').fill('E2E');
    await page.locator('input[name="primary_birth_date"]').fill('1990-01-01');
    await page.locator('input[name="primary_phone"]').fill('(416) 555-1212');
    await page.locator('input[name="primary_email"]').fill('e2e-applicant@example.com');
    await page.locator('input[name="primary_address_street"]').fill('1 Test St');
    await page.locator('input[name="primary_address_city"]').fill('Toronto');

    // Submitting incomplete form should keep user on form (browser/server validation).
    await page.getByRole('button', { name: /Submit Application|Submit/i }).click();
    await expect(page).toHaveURL(/\/applications\/create/);
  });
});

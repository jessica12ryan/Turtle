import { expect, test, devices } from '@playwright/test';

const iPhone = devices['iPhone 13'];
test.describe('Mobile layout smoke', () => {
  test.use({ viewport: iPhone.viewport, userAgent: iPhone.userAgent, deviceScaleFactor: iPhone.deviceScaleFactor, isMobile: iPhone.isMobile, hasTouch: iPhone.hasTouch });
  test('public listings and login render on mobile viewport', async ({ page }) => {
    await page.goto('/listings');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByTestId('listing-card').first()).toBeVisible();

    await page.goto('/login');
    await expect(page.locator('#email')).toBeVisible();
    await expect(page.locator('#password')).toBeVisible();
  });
});

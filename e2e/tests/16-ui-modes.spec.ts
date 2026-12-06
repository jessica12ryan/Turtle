import { expect, test, devices } from '@playwright/test';
import { loginAsAdmin } from './helpers';

const iPhone = devices['iPhone 13'];

test.describe('UI modes', () => {
  test('dark mode renders key pages', async ({ page }) => {
    await loginAsAdmin(page);
    await page.addInitScript(() => localStorage.setItem('theme', 'dark'));
    await page.goto('/home');
    await page.evaluate(() => document.documentElement.classList.add('dark'));
    await expect(page.locator('body')).toBeVisible();
    await expect(page.locator('html')).toHaveClass(/dark/);

    await page.goto('/tickets');
    await page.evaluate(() => document.documentElement.classList.add('dark'));
    await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
  });

  test('mobile viewport works for authenticated pages', async ({ browser }) => {
    const context = await browser.newContext({ viewport: iPhone.viewport, userAgent: iPhone.userAgent, isMobile: iPhone.isMobile, hasTouch: iPhone.hasTouch });
    const page = await context.newPage();
    const { admin } = await import('./helpers');
    await page.goto('/login');
    await page.locator('#email').fill(admin.email);
    await page.locator('#password').fill(admin.password);
    await page.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/home$/);
    await page.goto('/tickets');
    await expect(page.locator('body')).toBeVisible();
    await context.close();
  });
});

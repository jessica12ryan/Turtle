import { defineConfig, devices } from '@playwright/test';

const permMode = process.env.PERMISSIONS_SUITE; // 'default' | 'custom' | 'all'
const testIgnore = permMode
  ? (permMode === 'default' ? ['**/permissions/custom.spec.ts']
    : permMode === 'custom' ? ['**/permissions/default.spec.ts']
    : [])
  : ['**/permissions/**'];

export default defineConfig({
  testDir: './tests',
  testIgnore,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  reporter: [
    ['list'],
    ['html', { open: 'never', outputFolder: 'playwright-report' }],
    ['json', { outputFile: 'test-results/results.json' }],
  ],
  outputDir: 'test-results',
  use: {
    // Set by docker-compose.e2e.yml to the internal app service name.
    baseURL: process.env.BASE_URL ?? 'http://localhost:8085',
    ...devices['Desktop Chrome'],
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
});

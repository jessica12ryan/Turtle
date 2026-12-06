import { expect, type APIRequestContext, type Page } from '@playwright/test';

export const admin = {
  name: 'E2E Admin',
  email: 'e2e-admin@example.com',
  password: 'SuperSecret123!',
};

// Seeded sample-data users (password is "password" in seed.sql)
export const seeded = {
  landlord: { name: 'Alice Landlord', email: 'alice@turtleapp.com', password: 'password' },
  manager: { name: 'Jane Manager', email: 'manager@turtleapp.com', password: 'password' },
  maintenance: { name: 'Bob Maintenance', email: 'bob@turtleapp.com', password: 'password' },
  tenant: { name: 'Tom Tenant', email: 'tom@turtleapp.com', password: 'password' },
};

export const mailpitUrl = process.env.MAILPIT_URL ?? 'http://localhost:8025';

export async function expectPageOk(page: Page, path: string): Promise<void> {
  const response = await page.goto(path);
  expect(response?.status(), `${path} should return 200`).toBe(200);
  await expect(page.locator('body')).not.toContainText('An unexpected error occurred');
}

export async function login(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login');
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(password);
  await page.locator('button[type="submit"]').click();
  await expect(page).toHaveURL(/\/home$/);
}

export async function loginAsAdmin(page: Page): Promise<void> {
  await login(page, admin.email, admin.password);
}

export async function logout(page: Page): Promise<void> {
  // Use the visible logout button when present; otherwise POST /logout.
  const btn = page.getByTestId('logout-button');
  if (await btn.count()) {
    await btn.click();
  } else {
    await page.goto('/home');
    await page.getByTestId('logout-button').click();
  }
  await expect(page).toHaveURL(/\/(login|listings)$/);
}

export async function linkFromMailpit(request: APIRequestContext, subject: string, pattern: RegExp): Promise<string | null> {
  const list = await request.get(`${mailpitUrl}/api/v1/messages`);
  if (!list.ok()) return null;
  const payload = await list.json();
  const messages = Array.isArray(payload.messages) ? payload.messages : [];
  const linkMessage = messages.find((message: { Subject?: string }) =>
    String(message.Subject ?? '').includes(subject));
  if (!linkMessage) return null;
  const detail = await request.get(`${mailpitUrl}/api/v1/message/${encodeURIComponent(String(linkMessage.ID))}`);
  if (!detail.ok()) return null;
  const match = (await detail.text()).match(pattern);
  return match ? match[0] : null;
}

export async function ensureLoggedOut(page: Page): Promise<void> {
  await page.context().clearCookies();
}

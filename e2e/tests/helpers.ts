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

export async function getCsrf(page: Page, path = '/settings'): Promise<string> {
  await page.goto(path);
  return await page.locator('input[name="_csrf"]').first().inputValue();
}

export async function mailpitMessages(request: APIRequestContext): Promise<any[]> {
  const res = await request.get(`${mailpitUrl}/api/v1/messages`);
  if (!res.ok()) return [];
  const data = await res.json();
  return Array.isArray(data.messages) ? data.messages : [];
}

export async function mailpitMessageDetail(request: APIRequestContext, id: string): Promise<any | null> {
  const res = await request.get(`${mailpitUrl}/api/v1/message/${encodeURIComponent(id)}`);
  if (!res.ok()) return null;
  return await res.json();
}

export async function waitForMail(
  request: APIRequestContext,
  predicate: (msg: any, detail?: any) => boolean | Promise<boolean>,
  options: { subjectIncludes?: string; timeoutMessage?: string; timeoutMs?: number } = {},
): Promise<{ message: any; detail: any; text: string } | null> {
  const timeout = options.timeoutMs ?? 15_000;
  const start = Date.now();
  while (Date.now() - start < timeout) {
    const messages = await mailpitMessages(request);
    for (const msg of messages) {
      if (options.subjectIncludes && !String(msg.Subject ?? '').includes(options.subjectIncludes)) continue;
      const detail = await mailpitMessageDetail(request, String(msg.ID));
      const text = String(detail?.Text ?? detail?.HTML ?? '');
      if (await predicate(msg, detail)) return { message: msg, detail, text };
    }
    await new Promise(r => setTimeout(r, 500));
  }
  return null;
}

export async function waitForMailTo(
  request: APIRequestContext,
  toIncludes: string,
  subjectIncludes: string,
): Promise<{ message: any; detail: any; text: string } | null> {
  return await waitForMail(request, (msg) => {
    const tos = Array.isArray(msg.To) ? msg.To : [];
    return String(msg.Subject ?? '').includes(subjectIncludes)
      && tos.some((t: any) => String(t.Address ?? t?.address ?? '').toLowerCase().includes(toIncludes.toLowerCase()));
  }, { subjectIncludes, timeoutMessage: `mail to ${toIncludes} with subject ${subjectIncludes}` });
}

export async function clearMailpit(request: APIRequestContext): Promise<void> {
  await request.delete(`${mailpitUrl}/api/v1/messages`).catch(() => null);
}

export async function notificationsList(page: Page): Promise<any[]> {
  const res = await page.request.get('/notifications/list');
  expect(res.status(), 'notifications list should load').toBe(200);
  const data = await res.json();
  if (Array.isArray(data)) return data;
  if (Array.isArray(data.notifications)) return data.notifications;
  if (Array.isArray(data.items)) return data.items;
  return [];
}

export async function unreadNotificationCount(page: Page): Promise<number> {
  const res = await page.request.get('/notifications/unread');
  expect(res.status()).toBe(200);
  const data = await res.json();
  return Number(data.count ?? data.unread ?? 0);
}

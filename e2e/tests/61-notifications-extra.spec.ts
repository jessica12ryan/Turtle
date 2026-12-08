import { expect, test } from '@playwright/test';
import { execSync } from 'child_process';
import { clearMailpit, getCsrf, login, notificationsList, seeded, waitForMail } from './helpers';

test.describe('Notification triggers (extra)', () => {
  test.describe.configure({ mode: 'serial' });
  let page: import('@playwright/test').Page;

  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    await login(page, 'e2e-admin@example.com', 'SuperSecret123!');
  });
  test.afterAll(async () => { await page.close(); });

  test('onboarding in-app + email triggers when pending tenant logs in', async ({ request, browser }) => {
    await clearMailpit(request);
    const csrf = await getCsrf(page, '/tenants/create');
    const email = `e2e-onboard-${Date.now()}@example.com`;
    const res = await page.request.post('/tenants', {
      form: {
        _csrf: csrf,
        name: 'E2E Onboarding Tenant',
        email,
        phone: '(416) 555-3333',
        property_id: '1',
        lease_start: '2026-01-01',
        lease_type: 'fixed_term',
        lease_end: '2027-01-01',
        rent_amount: '1500',
        is_archived: '0',
        send_welcome_email: '1',
      },
      maxRedirects: 0,
    });
    expect([302, 303]).toContain(res.status());

    // Confirm tenant welcome email exists (setup baseline).
    const welcome = await waitForMail(request, (msg) => {
      const tos = Array.isArray(msg.To) ? msg.To : [];
      return tos.some((t: any) => String(t.Address ?? '').toLowerCase() === email.toLowerCase());
    });
    expect(welcome, 'tenant welcome email for onboarding setup').not.toBeNull();

    // Trigger onboarding flow (public onboarding form for pending tenant). This resets password and sends onboarding email.
    await clearMailpit(request);
    const ctx = await browser.newContext();
    const pub = await ctx.newPage();
    await pub.goto('/onboarding');
    await pub.locator('input[name="email"]').fill(email);
    const submit = pub.getByRole('button', { name: /Send|Continue|Start|Submit/i });
    await submit.click();
    await pub.waitForLoadState('networkidle');

    const onboardingMail = await waitForMail(request, (msg) => {
      const tos = Array.isArray(msg.To) ? msg.To : [];
      const subject = String(msg.Subject ?? '').toLowerCase();
      return tos.some((t: any) => String(t.Address ?? '').toLowerCase() === email.toLowerCase())
        && (subject.includes('onboarding') || subject.includes('welcome') || subject.includes('complete') || subject.includes('getting started') || subject.includes('password'));
    });
    expect(onboardingMail, 'onboarding email should arrive').not.toBeNull();
    await ctx.close();

    // Extract temp password from the onboarding email (onboarding resets the password).
    const raw = (onboardingMail!.text || '') + '\n' + JSON.stringify(onboardingMail!.detail || {});
    let passMatch = raw.match(/temporary password is[:\s]*([a-f0-9]{12})/i);
    if (!passMatch) passMatch = raw.match(/temporary password is[:\s]*([A-Za-z0-9]{8,64})/i);
    if (!passMatch) passMatch = raw.match(/Password[:\s]+([A-Za-z0-9]{8,64})/i);
    expect(passMatch, 'Could not extract temp password from onboarding email').not.toBeNull();
    const password = passMatch![1].trim();

    // Verify in-app onboarding notification was created for the user.
    const tenantPage = await browser.newPage();
    await tenantPage.goto('/login');
    await tenantPage.locator('#email').fill(email);
    await tenantPage.locator('#password').fill(password);
    await tenantPage.locator('button[type="submit"]').click();
    await tenantPage.waitForLoadState('networkidle');
    if (tenantPage.url().includes('/password/change')) {
      const pw = tenantPage.locator('#password');
      const pwc = tenantPage.locator('input[name="password_confirmation"]');
      if (await pw.count()) await pw.fill('TempPass123!');
      if (await pwc.count()) await pwc.fill('TempPass123!');
      await tenantPage.getByRole('button', { name: /Change|Update|Save|Set/i }).click();
      await tenantPage.waitForLoadState('networkidle');
    }
    await tenantPage.goto('/home');
    const notifs = await notificationsList(tenantPage);
    expect(notifs.some((n: any) => JSON.stringify(n).toLowerCase().includes('onboarding'))).toBeTruthy();
    await tenantPage.close();
  });

  test('preventive maintenance scheduled reminder creates in-app + email', async ({ request, browser }) => {
    await clearMailpit(request);
    await page.goto('/settings?tab=general');
    const tz = (await page.locator('#timezone').inputValue()) || 'UTC';
    const today = new Date().toLocaleDateString('en-CA', { timeZone: tz });
    const csrf = await getCsrf(page, '/preventive-maintenance/create');
    const res = await page.request.post('/preventive-maintenance', {
      form: {
        _csrf: csrf,
        property_id: '1',
        title: `E2E PM Reminder ${Date.now()}`,
        description: 'Reminder test',
        category: 'HVAC',
        priority: 'medium',
        initial_service_date: '2026-01-01',
        next_mode: 'date',
        next_service_date: today,
        cadence: 'none',
      },
      maxRedirects: 0,
    });
    expect([302, 303]).toContain(res.status());

    // Reset throttle so scheduler runs now (smoke test already triggered it).
    try {
      execSync("mysql -h mysql -uturtle -pturtle turtle -e \"UPDATE settings SET value='2000-01-01 00:00:00' WHERE \\\`key\\\`='last_pm_reminder_check'\"", { stdio: 'ignore' });
    } catch {
      // If mysql client is unavailable, continue and hope scheduler runs.
    }
    // Trigger scheduler by loading pages (runs on normal page loads; throttle bypassed in E2E).
    await page.goto('/home');
    await page.goto('/preventive-maintenance');
    await page.goto('/home');
    await page.goto('/home');

    const mail = await waitForMail(request, (msg) => {
      const subject = String(msg.Subject ?? '').toLowerCase();
      return subject.includes('preventive') || subject.includes('maintenance') || subject.includes('reminder') || subject.includes('scheduled');
    });
    expect(mail, 'preventive maintenance scheduled email should arrive').not.toBeNull();

    const mgr = await browser.newPage();
    await login(mgr, seeded.manager.email, seeded.manager.password);
    const mgrNotifs = await notificationsList(mgr);
    const mgrHas = mgrNotifs.some((n: any) => {
      const s = JSON.stringify(n).toLowerCase();
      return s.includes('preventive') || s.includes('maintenance') || s.includes('scheduled') || s.includes('reminder');
    });
    await mgr.close();

    const maint = await browser.newPage();
    await login(maint, seeded.maintenance.email, seeded.maintenance.password);
    const maintNotifs = await notificationsList(maint);
    const maintHas = maintNotifs.some((n: any) => {
      const s = JSON.stringify(n).toLowerCase();
      return s.includes('preventive') || s.includes('maintenance') || s.includes('scheduled') || s.includes('reminder');
    });
    await maint.close();

    expect(mgrHas || maintHas).toBeTruthy();
  });
});

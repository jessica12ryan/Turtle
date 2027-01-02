import { expect, test, type Page } from '@playwright/test';
import { admin as adminUser, login } from '../helpers';

test.setTimeout(30000);

type Probe = { method: 'GET'|'POST'; path: string };
const PROBES: Record<string, Probe> = {"properties.access": {"method": "GET", "path": "/properties"}, "properties.create": {"method": "GET", "path": "/properties/create"}, "properties.edit": {"method": "GET", "path": "/properties/1/edit"}, "properties.archive": {"method": "POST", "path": "/properties/1/delete"}, "properties.restore": {"method": "POST", "path": "/properties/1/restore"}, "properties.delete": {"method": "POST", "path": "/properties/1/hard-delete"}, "photos.create": {"method": "POST", "path": "/properties/1/photos"}, "photos.edit": {"method": "POST", "path": "/properties/1/photos/1/main"}, "photos.download": {"method": "GET", "path": "/properties/1/photos/1/download"}, "photos.delete": {"method": "POST", "path": "/properties/1/photos/1/delete"}, "tenants.access": {"method": "GET", "path": "/tenants/4"}, "tenants.create": {"method": "GET", "path": "/tenants/create"}, "tenants.edit": {"method": "GET", "path": "/tenants/1/edit"}, "tenants.archive": {"method": "POST", "path": "/tenants/1/move-out"}, "tenants.restore": {"method": "POST", "path": "/tenants/1/restore"}, "tenants.delete": {"method": "POST", "path": "/tenants/1/delete"}, "leases.access": {"method": "GET", "path": "/leases"}, "leases.create": {"method": "GET", "path": "/leases/create"}, "leases.archive": {"method": "POST", "path": "/leases/1/delete"}, "leases.restore": {"method": "POST", "path": "/leases/1/restore"}, "leases.delete": {"method": "POST", "path": "/leases/1/hard-delete"}, "documents.download": {"method": "GET", "path": "/documents/1/download"}, "tickets.access": {"method": "GET", "path": "/tickets"}, "tickets.create": {"method": "GET", "path": "/tickets/create"}, "tickets.assign": {"method": "POST", "path": "/tickets/1/assign"}, "tickets.update_status": {"method": "POST", "path": "/tickets/1/status"}, "tickets.archive": {"method": "POST", "path": "/tickets/1/delete"}, "tickets.restore": {"method": "POST", "path": "/tickets/1/restore"}, "tickets.delete": {"method": "POST", "path": "/tickets/1/hard-delete"}, "tickets.comment": {"method": "POST", "path": "/tickets/1/comment"}, "tickets.internal_comment": {"method": "POST", "path": "/tickets/1/comment"}, "tickets.upload_photos": {"method": "POST", "path": "/tickets/1/photos"}, "tickets.download_photos": {"method": "GET", "path": "/tickets/1/files/1/download"}, "staff.access": {"method": "GET", "path": "/staff"}, "staff.create": {"method": "GET", "path": "/staff/create"}, "staff.edit": {"method": "GET", "path": "/staff/1/edit"}, "staff.archive": {"method": "POST", "path": "/staff/1/delete"}, "staff.restore": {"method": "POST", "path": "/staff/1/restore"}, "staff.delete": {"method": "POST", "path": "/staff/1/hard-delete"}, "resources.access": {"method": "GET", "path": "/resources"}, "resources.create": {"method": "GET", "path": "/resources/create"}, "resources.edit": {"method": "GET", "path": "/resources/1/edit"}, "resources.delete": {"method": "POST", "path": "/resources/1/delete"}, "dnr.access": {"method": "GET", "path": "/do-not-rent"}, "dnr.create": {"method": "GET", "path": "/do-not-rent/create"}, "dnr.edit": {"method": "GET", "path": "/do-not-rent/1/edit"}, "dnr.delete": {"method": "POST", "path": "/do-not-rent/1/delete"}, "dnr.view_id": {"method": "GET", "path": "/do-not-rent/1/download"}, "dnr.view_comments": {"method": "GET", "path": "/do-not-rent/1/comment"}, "calendar.access": {"method": "GET", "path": "/calendar"}, "preventive_maintenance.access": {"method": "GET", "path": "/preventive-maintenance"}, "preventive_maintenance.create": {"method": "GET", "path": "/preventive-maintenance/create"}, "preventive_maintenance.edit": {"method": "GET", "path": "/preventive-maintenance/1/edit"}, "preventive_maintenance.service_update": {"method": "POST", "path": "/preventive-maintenance/1/log-service"}, "preventive_maintenance.archive": {"method": "POST", "path": "/preventive-maintenance/1/delete"}, "preventive_maintenance.restore": {"method": "POST", "path": "/preventive-maintenance/1/restore"}, "preventive_maintenance.delete": {"method": "POST", "path": "/preventive-maintenance/1/hard-delete"}, "ai_assistant.access": {"method": "GET", "path": "/ai-assistant"}, "rents.access": {"method": "GET", "path": "/rent"}, "rents.payments.create": {"method": "POST", "path": "/properties/1/rent"}, "rents.payments.edit": {"method": "POST", "path": "/payments/1/edit"}, "rents.payments.archive": {"method": "POST", "path": "/payments/1/archive"}, "rents.payments.restore": {"method": "POST", "path": "/payments/1/restore"}, "applications.view": {"method": "GET", "path": "/applications"}, "applications.edit": {"method": "POST", "path": "/applications/1/notes"}, "applications.archive": {"method": "POST", "path": "/applications/1/archive"}, "applications.restore": {"method": "POST", "path": "/applications/1/restore"}, "applications.delete": {"method": "POST", "path": "/applications/1/delete"}, "guest_chats.access": {"method": "GET", "path": "/guest-chats"}, "guest_chats.archive": {"method": "POST", "path": "/guest-chats/1/archive"}, "guest_chats.restore": {"method": "POST", "path": "/guest-chats/1/restore"}, "guest_chats.delete": {"method": "POST", "path": "/guest-chats/1/delete"}};
const DEFAULTS: Record<string, string[]> = {"landlord": ["home.access", "properties.access", "properties.create", "properties.edit", "properties.archive", "properties.restore", "photos.create", "photos.edit", "photos.download", "photos.delete", "tenants.access", "tenants.create", "tenants.edit", "tenants.archive", "tenants.restore", "leases.access", "leases.create", "leases.archive", "leases.restore", "tickets.access", "tickets.create", "tickets.assign", "tickets.update_status", "tickets.archive", "tickets.restore", "tickets.comment", "tickets.internal_comment", "tickets.upload_photos", "tickets.download_photos", "staff.access", "staff.create", "staff.edit", "staff.archive", "staff.restore", "resources.access", "resources.create", "resources.edit", "resources.delete", "calendar.access", "preventive_maintenance.access", "preventive_maintenance.create", "preventive_maintenance.edit", "preventive_maintenance.service_update", "preventive_maintenance.archive", "preventive_maintenance.restore", "documents.download", "ai_assistant.access", "rents.access", "rents.payments.create", "rents.payments.edit", "rents.payments.archive", "rents.payments.restore", "applications.view", "applications.edit", "applications.archive", "applications.restore", "guest_chats.access", "guest_chats.archive", "guest_chats.restore", "dnr.access", "dnr.create", "dnr.edit", "dnr.delete", "dnr.view_id", "dnr.view_comments"], "property_manager": ["home.access", "properties.access", "properties.edit", "photos.create", "photos.edit", "photos.download", "photos.delete", "tenants.access", "tenants.create", "tenants.edit", "leases.access", "leases.create", "tickets.access", "tickets.create", "tickets.assign", "tickets.update_status", "tickets.comment", "tickets.internal_comment", "tickets.upload_photos", "tickets.download_photos", "staff.access", "resources.access", "resources.create", "resources.edit", "resources.delete", "calendar.access", "preventive_maintenance.access", "preventive_maintenance.create", "preventive_maintenance.service_update", "documents.download", "ai_assistant.access", "rents.access", "rents.payments.create", "applications.view", "applications.edit", "guest_chats.access", "dnr.access", "dnr.create"], "maintenance": ["home.access", "properties.access", "photos.download", "tenants.access", "staff.access", "tickets.access", "tickets.create", "tickets.assign", "tickets.update_status", "tickets.comment", "tickets.internal_comment", "tickets.upload_photos", "tickets.download_photos", "preventive_maintenance.access", "preventive_maintenance.create", "preventive_maintenance.service_update"], "tenant": ["home.access", "properties.access", "tenants.access", "tickets.access", "tickets.create", "tickets.comment", "tickets.upload_photos", "tickets.download_photos", "resources.access", "leases.access", "documents.download", "rents.access"]};
const ALL_PERMS = ["properties.access", "properties.create", "properties.edit", "properties.archive", "properties.restore", "properties.delete", "photos.create", "photos.edit", "photos.download", "photos.delete", "tenants.access", "tenants.create", "tenants.edit", "tenants.archive", "tenants.restore", "tenants.delete", "leases.access", "leases.create", "leases.archive", "leases.restore", "leases.delete", "documents.download", "tickets.access", "tickets.create", "tickets.assign", "tickets.update_status", "tickets.archive", "tickets.restore", "tickets.delete", "tickets.comment", "tickets.internal_comment", "tickets.upload_photos", "tickets.download_photos", "staff.access", "staff.create", "staff.edit", "staff.archive", "staff.restore", "staff.delete", "resources.access", "resources.create", "resources.edit", "resources.delete", "calendar.access", "preventive_maintenance.access", "preventive_maintenance.create", "preventive_maintenance.edit", "preventive_maintenance.service_update", "preventive_maintenance.archive", "preventive_maintenance.restore", "preventive_maintenance.delete", "ai_assistant.access", "rents.access", "rents.payments.create", "rents.payments.edit", "rents.payments.archive", "rents.payments.restore", "applications.view", "applications.edit", "applications.archive", "applications.restore", "applications.delete", "guest_chats.access", "guest_chats.archive", "guest_chats.restore", "guest_chats.delete", "dnr.access", "dnr.create", "dnr.edit", "dnr.delete", "dnr.view_id", "dnr.view_comments"];
const ROLES: Array<{key: string; email: string; password: string}> = [
  { key: 'landlord', email: 'alice@turtleapp.com', password: 'password' },
  { key: 'property_manager', email: 'manager@turtleapp.com', password: 'password' },
  { key: 'maintenance', email: 'bob@turtleapp.com', password: 'password' },
  { key: 'tenant', email: 'tom@turtleapp.com', password: 'password' },
];

// Policy exceptions: permission grant must NOT allow these actions for the role
// (UI hides them / role hierarchy or scope rules block them regardless of toggle).
const DENY_EVEN_WHEN_GRANTED: Record<string, Set<string>> = {
  tenant: new Set([
    'applications.delete', // tenant must never have application.delete unless secondary roles permit it
    'rents.payments.create', // tenant cannot manage rent payments without a secondary staff role
    'rents.payments.edit',
    'rents.payments.archive',
    'rents.payments.restore',
    'preventive_maintenance.service_update', // tenant must never manage preventive maintenance
  ]),
  maintenance: new Set([
    'staff.create', // maintenance cannot manage staff (no lower staff role to manage)
    'staff.edit',
    'staff.archive',
    'staff.restore',
    'staff.delete',
    'properties.delete',
    'tenants.delete',
    'leases.delete',
    'rents.access',
    'rents.payments.create',
    'rents.payments.edit',
    'rents.payments.archive',
    'rents.payments.restore',
    'applications.delete',
    'guest_chats.delete',
  ]),
};

// Tenants (primary tenant role, no secondary staff role) must never have these
// permissions, even if a custom-permissions toggle would grant them. A user who
// is a tenant but also holds a secondary staff role may gain access via that role.
const TENANT_NEVER_PERMS = new Set([
  'properties.create',
  'properties.edit',
  'properties.archive',
  'properties.restore',
  'properties.delete',
  'photos.create',
  'photos.edit',
  'photos.download',
  'photos.delete',
  'tenants.create',
  'tenants.edit',
  'tenants.archive',
  'tenants.restore',
  'tenants.delete',
  'leases.create',
  'leases.archive',
  'leases.restore',
  'leases.delete',
  'tickets.archive',
  'tickets.restore',
  'tickets.delete',
  'tickets.internal_comment',
  'staff.access',
  'staff.create',
  'staff.edit',
  'staff.archive',
  'staff.restore',
  'staff.delete',
  'resources.create',
  'resources.edit',
  'resources.delete',
  'calendar.access',
  'preventive_maintenance.access',
  'preventive_maintenance.create',
  'preventive_maintenance.edit',
  'preventive_maintenance.archive',
  'preventive_maintenance.restore',
  'preventive_maintenance.delete',
  'ai_assistant.access',
  'rents.payments.create',
  'rents.payments.edit',
  'rents.payments.archive',
  'rents.payments.restore',
  'applications.view',
  'applications.edit',
  'applications.archive',
  'applications.restore',
  'applications.delete',
  'guest_chats.access',
  'guest_chats.archive',
  'guest_chats.restore',
  'guest_chats.delete',
  'dnr.access',
  'dnr.create',
  'dnr.edit',
  'dnr.delete',
  'dnr.view_id',
  'dnr.view_comments',
]);

// Permissions that are always preserved for a role by server-side policy,
// regardless of custom-permissions toggles.
const ALWAYS_ALLOWED_BY_ROLE: Record<string, Set<string>> = {
  tenant: new Set([
    'properties.access', // tenants must always see their own properties
    'tenants.access', // tenants need tenant access to view co-tenants on property pages
  ]),
};

function defaultsFor(role: string): string[] { return [...(DEFAULTS[role] || [])]; }
function withFlip(role: string, perm: string, grant: boolean): Record<string,string[]> {
  const out: Record<string,string[]> = {};
  for (const r of ROLES) out[r.key] = defaultsFor(r.key);
  const set = new Set(out[role]);
  if (grant) set.add(perm); else set.delete(perm);
  out[role] = [...set];
  return out;
}

async function getAdminCsrf(adminPage: Page): Promise<string> {
  await adminPage.goto('/settings?tab=permissions');
  if (adminPage.url().includes('/login')) {
    await login(adminPage, adminUser.email, adminUser.password);
    await adminPage.goto('/settings?tab=permissions');
  }
  const csrfInput = adminPage.locator('input[name="_csrf"]').first();
  await expect(csrfInput).toBeAttached();
  const csrf = await csrfInput.inputValue();
  expect(csrf).not.toEqual('');
  return csrf;
}

async function setMode(adminPage: Page, _csrf: string, mode: 'default'|'custom') {
  const csrf = await getAdminCsrf(adminPage);
  const res = await adminPage.request.post('/settings/permissions', { form: { _csrf: csrf, permissions_mode: mode }, maxRedirects: 0 });
  const loc = res.headers()['location'] || '';
  expect(res.status(), `set mode ${mode}`).toBeLessThan(500);
  expect(loc, `set mode ${mode} redirected to login`).not.toContain('/login');
}

async function setCustomPerms(adminPage: Page, _csrf: string, permsByRole: Record<string, string[]>) {
  const csrf = await getAdminCsrf(adminPage);
  const params = new URLSearchParams();
  params.set('_csrf', csrf);
  params.set('permissions_mode', 'custom');
  for (const [role, perms] of Object.entries(permsByRole)) {
    for (const p of perms) params.append(`perms[${role}][]`, p);
  }
  const res = await adminPage.request.post('/settings/permissions', {
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    data: params.toString(),
    maxRedirects: 0,
  });
  const loc = res.headers()['location'] || '';
  expect(res.status(), 'set custom perms').toBeLessThan(500);
  expect(loc, 'set custom perms redirected to login').not.toContain('/login');
}

async function probeAs(rolePage: Page, roleCsrf: string, probe: Probe, perm: string): Promise<{allowed:boolean; status:number; url:string}> {
  if (probe.method === 'GET') {
    const res = await rolePage.request.get(probe.path, { maxRedirects: 0 });
    const status = res.status();
    const loc = res.headers()['location'] || '';
    const denied = status === 403
      || (status >= 300 && status < 400 && /\/login(\?|$)/.test(loc))
      || (status >= 300 && status < 400 && /\/home$/.test(loc) && probe.path !== '/home')
      || (status >= 300 && status < 400 && /\/403$/.test(loc));
    return { allowed: !denied, status, url: loc || probe.path };
  } else {
    const form: Record<string, string> = { _csrf: roleCsrf };
    if (perm === 'tickets.internal_comment') { form['body'] = 'test'; form['is_internal'] = '1'; }
    if (perm === 'tickets.comment') { form['body'] = 'test'; }
    const res = await rolePage.request.post(probe.path, { form, maxRedirects: 0 });
    const status = res.status();
    const loc = res.headers()['location'] || '';
    const denied = status === 403
      || (status >= 300 && status < 400 && /\/login(\?|$)/.test(loc))
      || (status >= 300 && status < 400 && /\/403$/.test(loc));
    return { allowed: !denied, status, url: loc || probe.path };
  }
}

async function resolveProbe(adminPage: Page, probe: Probe, roleKey: string, perm: string, adminCsrf?: string, intendedPerms?: Record<string, string[]>): Promise<Probe> {
  if (perm === 'tickets.comment' || perm === 'tickets.internal_comment' || perm === 'tickets.upload_photos' || perm === 'tickets.download_photos') {
    // Use a fresh open ticket so tenant closed-ticket/assignment guard doesn't mask permission checks.
    const csrf = await getAdminCsrf(adminPage);
    const propsRes = await adminPage.request.get('/properties');
    const propsBody = await propsRes.text();
    const propIds = [...propsBody.matchAll(/\/properties\/(\d+)/g)].map(m => parseInt(m[1], 10));
    // Tenant role needs a property they are assigned to (seed: tenant tom -> property 1).
    const propertyId = (roleKey === 'tenant' && propIds.includes(1))
      ? '1'
      : (propIds.length ? String(Math.min(...propIds)) : '1');
    const res = await adminPage.request.post('/tickets', {
      form: { _csrf: csrf, property_id: propertyId, subject: `Perm probe ${roleKey} ${perm}`, description: 'probe', category: 'general_repair', priority: 'low' },
      maxRedirects: 0,
    });
    const loc = res.headers()['location'] || '';
    const m = loc.match(/\/tickets\/(\d+)/);
    if (m) {
      const ticketId = m[1];
      if (perm === 'tickets.download_photos') {
        const uploadCsrf = await getAdminCsrf(adminPage);
        await adminPage.request.post(`/tickets/${ticketId}/photos`, {
          multipart: {
            _csrf: uploadCsrf,
            'attachments[]': {
              name: 'probe.png',
              mimeType: 'image/png',
              buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'),
            },
          },
          maxRedirects: 0,
        });
        const ticketRes = await adminPage.request.get(`/tickets/${ticketId}`);
        const ticketBody = await ticketRes.text();
        const fileMatch = ticketBody.match(new RegExp(`/tickets/${ticketId}/files/(\\d+)/download`));
        if (fileMatch) return { ...probe, path: `/tickets/${ticketId}/files/${fileMatch[1]}/download` };
        return probe;
      }
      const suffix = (perm === 'tickets.upload_photos') ? '/photos' : '/comment';
      return { ...probe, path: `/tickets/${ticketId}${suffix}` };
    }
    return probe;
  }

  if (perm === 'properties.edit' || perm === 'properties.archive' || perm === 'properties.restore' || perm === 'properties.delete') {
    const csrf = await getAdminCsrf(adminPage);
    if (perm === 'properties.edit') {
      const list = await adminPage.request.get('/properties');
      const body = await list.text();
      const ids = [...body.matchAll(/\/properties\/(\d+)/g)].map(m => parseInt(m[1], 10));
      const pid = ids.length ? Math.min(...ids) : null;
      if (pid) return { ...probe, path: `/properties/${pid}/edit` };
      return probe;
    }
    // Use a disposable property so destructive probes never mutate seeded property 1.
    const createRes = await adminPage.request.post('/properties', {
      form: {
        _csrf: csrf,
        landlord_id: '6',
        property_manager_id: '2',
        name: `Perm Probe ${roleKey} ${Date.now()}`,
        address: '1 Probe St',
        city: 'Toronto',
        province: 'ON',
        postal_code: 'M5V 1A1',
        country: 'CA',
      },
      maxRedirects: 0,
    });
    const loc = createRes.headers()['location'] || '';
    const m = loc.match(/\/properties\/(\d+)/);
    const pid = m ? m[1] : null;
    if (pid) {
      if (perm === 'properties.restore' || perm === 'properties.delete') {
        // archive first so restore/hard-delete have a valid target
        const csrf2 = await getAdminCsrf(adminPage);
        await adminPage.request.post(`/properties/${pid}/delete`, { form: { _csrf: csrf2 }, maxRedirects: 0 });
      }
      if (perm === 'properties.archive') return { ...probe, path: `/properties/${pid}/delete` };
      if (perm === 'properties.restore') return { ...probe, path: `/properties/${pid}/restore` };
      if (perm === 'properties.delete') return { ...probe, path: `/properties/${pid}/hard-delete` };
    }
    return probe;
  }

  if (perm === 'rents.access' && roleKey === 'tenant') {
    // /rent index is intentionally blocked for tenant-only users; probe a tenant-scoped rent page instead.
    const list = await adminPage.request.get('/properties');
    const body = await list.text();
    const ids = [...body.matchAll(/\/properties\/(\d+)/g)].map(m => parseInt(m[1], 10));
    const pid = ids.length ? Math.min(...ids) : null;
    if (pid) return { ...probe, path: `/properties/${pid}/rent` };
    return probe;
  }

  if (perm === 'rents.payments.create') {
    const list = await adminPage.request.get('/properties');
    const body = await list.text();
    const ids = [...body.matchAll(/\/properties\/(\d+)/g)].map(m => parseInt(m[1], 10));
    const pid = ids.length ? Math.min(...ids) : null;
    if (pid) return { ...probe, path: `/properties/${pid}/rent` };
    return probe;
  }

  if (perm === 'photos.download' || perm === 'photos.edit' || perm === 'photos.delete') {
    // Use an existing photo when possible; upload one if needed so missing-photo 403 doesn't mask permission checks.
    const list = await adminPage.request.get('/properties');
    const propsBody = await list.text();
    const propIds = [...propsBody.matchAll(/\/properties\/(\d+)/g)].map(m => parseInt(m[1], 10));
    const pid = propIds.length ? String(Math.min(...propIds)) : '1';
    const findPhotoId = async (): Promise<string | null> => {
      const res = await adminPage.request.get(`/properties/${pid}/edit`, { maxRedirects: 0 });
      const body = await res.text();
      const m = body.match(new RegExp(`/properties/${pid}/photos/(\\d+)/download`));
      return m ? m[1] : null;
    };
    let photoId = await findPhotoId();
    if (!photoId || perm === 'photos.delete') {
      // For delete, always upload a fresh photo so we don't destroy the last shared one.
      const csrf = await getAdminCsrf(adminPage);
      await adminPage.request.post(`/properties/${pid}/photos`, {
        multipart: {
          _csrf: csrf,
          photo: { name: 'probe.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64') },
        },
        maxRedirects: 0,
      });
      photoId = await findPhotoId();
    }
    if (photoId) {
      if (perm === 'photos.download') return { ...probe, path: `/properties/${pid}/photos/${photoId}/download` };
      if (perm === 'photos.edit') return { ...probe, path: `/properties/${pid}/photos/${photoId}/main` };
      return { ...probe, path: `/properties/${pid}/photos/${photoId}/delete` };
    }
  }

  if (perm === 'resources.edit' || perm === 'resources.delete') {
    // Create a resource owned by a user the role can manage: PM for landlord/PM/tenant cases,
    // maintenance for maintenance (maintenance can modify own resources but not PM-owned ones).
    // Only use maintenance-owned probe when the perm is being granted; deny cases don't need a manageable resource.
    const needsMaintenanceOwner = roleKey === 'maintenance' && !!intendedPerms?.maintenance?.includes(perm);
    const browser = adminPage.context().browser();
    if (browser) {
      const origin = new URL(adminPage.url()).origin;
      const ctx = await browser.newContext({ baseURL: origin });
      const p = await ctx.newPage();
      const owner = needsMaintenanceOwner
        ? { email: 'bob@turtleapp.com', password: 'password' }
        : { email: 'manager@turtleapp.com', password: 'password' };
      let boosted = false;
      try {
        // Maintenance defaults lack resources.create/access; temporarily grant them so the probe can be created.
        if (needsMaintenanceOwner && intendedPerms && adminCsrf) {
          const boostedPerms = JSON.parse(JSON.stringify(intendedPerms));
          boostedPerms.maintenance = [...new Set([...(boostedPerms.maintenance || []), 'resources.access', 'resources.create', perm])];
          await setCustomPerms(adminPage, adminCsrf, boostedPerms);
          boosted = true;
        }
        await login(p, owner.email, owner.password);
        await p.goto('/resources/create');
        const csrf = await p.locator('input[name="_csrf"]').first().inputValue();
        await p.request.post('/resources', {
          form: { _csrf: csrf, title: `Perm probe ${roleKey} ${perm}`, url: 'https://example.com', description: 'probe', type: 'general' },
          maxRedirects: 0,
        });
        const list = await p.request.get('/resources');
        const body = await list.text();
        const m = body.match(/\/resources\/(\d+)\/(?:edit|delete)/);
        if (m) {
          if (boosted && intendedPerms && adminCsrf) await setCustomPerms(adminPage, adminCsrf, intendedPerms);
          return { ...probe, path: probe.path.replace(/\/resources\/\d+/, `/resources/${m[1]}`) };
        }
      } finally {
        if (boosted && intendedPerms && adminCsrf) {
          try { await setCustomPerms(adminPage, adminCsrf, intendedPerms); } catch {}
        }
        await ctx.close().catch(() => {});
      }
    }
  }

  if (perm === 'dnr.edit' || perm === 'dnr.delete' || perm === 'dnr.view_id' || perm === 'dnr.view_comments') {
    const csrf = await getAdminCsrf(adminPage);
    const name = `Perm Probe ${roleKey} ${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
    await adminPage.request.post('/do-not-rent', {
      multipart: {
        _csrf: csrf,
        name,
        comment: 'probe',
        id_file: {
          name: 'id.png',
          mimeType: 'image/png',
          buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'),
        },
      },
      maxRedirects: 0,
    });
    const list = await adminPage.request.get('/do-not-rent');
    const body = await list.text();
    const ids = [...body.matchAll(/\/do-not-rent\/(\d+)\/edit/g)].map(m => parseInt(m[1], 10));
    const id = ids.length ? String(Math.max(...ids)) : null;
    if (id) {
      if (perm === 'dnr.edit') return { ...probe, path: `/do-not-rent/${id}/edit` };
      if (perm === 'dnr.delete') return { ...probe, path: `/do-not-rent/${id}/delete` };
      if (perm === 'dnr.view_id') return { ...probe, path: `/do-not-rent/${id}/download` };
      if (perm === 'dnr.view_comments') return { ...probe, path: `/do-not-rent/${id}/comment` };
    }
    return probe;
  }

  if (perm === 'tenants.restore' || perm === 'tenants.edit' || perm === 'tenants.access') {
    // Use a real tenant record (id 1 is admin in seeded env) so access checks can evaluate.
    const list = await adminPage.request.get('/tenants');
    const body = await list.text();
    const ids = [...body.matchAll(/\/tenants\/(\d+)/g)].map(m => parseInt(m[1], 10)).filter(n => n > 0);
    // Tenant-role probes need a tenant record they can access (self); seeded Tom is the lowest tenant id.
    const tenantId = roleKey === 'tenant' ? (ids.length ? Math.min(...ids) : null) : (ids.length ? Math.max(...ids) : null);
    if (tenantId) return { ...probe, path: probe.path.replace(/\/tenants\/\d+/, `/tenants/${tenantId}`) };
    return probe;
  }

  if (perm === 'staff.edit' || perm === 'staff.archive' || perm === 'staff.restore' || perm === 'staff.delete') {
    // Create a throwaway maintenance user (manageable by landlord/PM) instead of hardcoded admin id 1.
    const csrf = await getAdminCsrf(adminPage);
    const email = `perm-staff-${roleKey}-${Date.now()}-${Math.random().toString(36).slice(2, 6)}@example.com`;
    await adminPage.request.post('/staff', {
      form: { _csrf: csrf, name: `Perm ${roleKey}`, email, role: 'maintenance' },
      maxRedirects: 0,
    });
    const list = await adminPage.request.get('/staff');
    const body = await list.text();
    const ids = [...body.matchAll(/\/staff\/(\d+)\/edit/g)].map(m => parseInt(m[1], 10));
    const staffId = ids.length ? Math.max(...ids) : null;
    if (staffId) return { ...probe, path: probe.path.replace(/\/staff\/\d+/, `/staff/${staffId}`) };
    return probe;
  }

  if (perm === 'documents.download') {
    const list = await adminPage.request.get('/leases');
    const body = await list.text();
    const ids = [...body.matchAll(/\/documents\/(\d+)\/download/g)].map(m => parseInt(m[1], 10));
    let docId = ids.length ? Math.max(...ids) : null;
    if (!docId) {
      const leaseIds = [...body.matchAll(/\/leases\/(\d+)/g)].map(m => parseInt(m[1], 10));
      for (const lid of leaseIds.slice(0, 3)) {
        const show = await adminPage.request.get(`/leases/${lid}`);
        const m = (await show.text()).match(/\/documents\/(\d+)\/download/);
        if (m) { docId = parseInt(m[1], 10); break; }
      }
    }
    if (docId) return { ...probe, path: `/documents/${docId}/download` };
    return probe;
  }

  if (perm === 'leases.archive' || perm === 'leases.restore' || perm === 'leases.delete') {
    const findLeaseId = async (): Promise<number | null> => {
      const list = await adminPage.request.get('/leases?show_archived=1');
      const body = await list.text();
      const ids = [...body.matchAll(/\/leases\/(\d+)/g)].map(m => parseInt(m[1], 10));
      return ids.length ? Math.max(...ids) : null;
    };
    let leaseId = await findLeaseId();
    if (!leaseId) {
      // No seeded lease; create one (property 1 has tenant 4 Tom in seed).
      const csrf = await getAdminCsrf(adminPage);
      await adminPage.request.post('/leases', {
        multipart: {
          _csrf: csrf,
          property_id: '1',
          tenant_id: '4',
          document_type: 'lease',
          title: `Perm probe lease ${roleKey}`,
          description: 'probe',
          'documents[]': { name: 'lease.txt', mimeType: 'text/plain', buffer: Buffer.from('lease probe') },
        },
        maxRedirects: 0,
      });
      leaseId = await findLeaseId();
    }
    if (leaseId) {
      const csrf = await getAdminCsrf(adminPage);
      if (perm === 'leases.archive') {
        await adminPage.request.post(`/leases/${leaseId}/restore`, { form: { _csrf: csrf }, maxRedirects: 0 });
      } else {
        await adminPage.request.post(`/leases/${leaseId}/delete`, { form: { _csrf: csrf }, maxRedirects: 0 });
      }
      return { ...probe, path: probe.path.replace(/\/leases\/\d+/, `/leases/${leaseId}`) };
    }
    return probe;
  }

  if (perm === 'applications.archive' || perm === 'applications.restore' || perm === 'applications.edit' || perm === 'applications.delete') {
    // Create an application tied to a listed property so landlord/company access passes.
    // Use a fresh guest context: /applications routes are guest-only.
    const browser = adminPage.context().browser();
    if (browser) {
      const origin = new URL(adminPage.url()).origin;
      const ctx = await browser.newContext({ baseURL: origin });
      try {
        const createPage = await ctx.request.get('/applications/create');
        const createHtml = await createPage.text();
        const csrfMatch = createHtml.match(/name="_csrf"\s+value="([^"]+)"/);
        const csrf = csrfMatch ? csrfMatch[1] : '';
        const propMatch = createHtml.match(/<option\s+value="(\d+)"/);
        const propertyId = propMatch ? propMatch[1] : '1';
        await ctx.request.post('/applications', {
          form: {
            _csrf: csrf,
            property_id: propertyId,
            expected_move_in_date: new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10),
            primary_last_name: 'Applicant',
            primary_first_name: 'Perm',
            primary_birth_date: '1990-01-01',
            primary_phone: '(416) 555-1212',
            primary_email: `perm-${roleKey}-${Date.now()}@example.com`,
            primary_address_street: '1 Test St',
            primary_address_city: 'Toronto',
          },
          maxRedirects: 0,
        });
      } finally {
        await ctx.close().catch(() => {});
      }
    }
    const list = await adminPage.request.get('/applications');
    const body = await list.text();
    const ids = [...body.matchAll(/\/applications\/(\d+)/g)].map(m => parseInt(m[1], 10));
    const appId = ids.length ? Math.max(...ids) : null;
    if (appId) return { ...probe, path: probe.path.replace(/\/applications\/\d+/, `/applications/${appId}`) };
    return probe;
  }

  return probe;
}

test.describe('Permissions matrix (custom)', () => {
  for (const role of ROLES) {
    test.describe(`role ${role.key}`, () => {
      let adminPage: Page;
      let rolePage: Page;
      let adminCsrf = '';
      let roleCsrf = '';

      test.beforeAll(async ({ browser, baseURL }) => {
        const adminCtx = await browser.newContext({ baseURL });
        adminPage = await adminCtx.newPage();
        await login(adminPage, adminUser.email, adminUser.password);
        await adminPage.goto('/settings?tab=permissions');
        adminCsrf = await adminPage.locator('input[name="_csrf"]').first().inputValue();

        const roleCtx = await browser.newContext({ baseURL });
        rolePage = await roleCtx.newPage();
        await login(rolePage, role.email, role.password);
        await rolePage.goto('/home');
        roleCsrf = await rolePage.locator('input[name="_csrf"]').first().inputValue();

        await setMode(adminPage, adminCsrf, 'default');
      });

      test.afterAll(async () => {
        try { await setMode(adminPage, adminCsrf, 'default'); } catch {}
        await adminPage.context().close().catch(() => {});
        await rolePage.context().close().catch(() => {});
      });

      for (const perm of ALL_PERMS) {
        const probe = PROBES[perm];
        const defaultGranted = (DEFAULTS[role.key] || []).includes(perm);

        // Tenants (without a secondary staff role) can never hold these permissions.
        // A single check confirms access is denied even when the custom toggle is on.
        if (role.key === 'tenant' && TENANT_NEVER_PERMS.has(perm)) {
          test(`permissions ${role.key} ${perm}: tenant role cannot access`, async () => {
            const intended = withFlip(role.key, perm, true);
            await setCustomPerms(adminPage, adminCsrf, intended);
            const actualProbe = await resolveProbe(adminPage, probe, role.key, perm, adminCsrf, intended);
            const result = await probeAs(rolePage, roleCsrf, actualProbe, perm);
            expect(result.allowed, `tenant role denied ${perm} even when granted (${result.status} ${result.url})`).toBeFalsy();
          });
          continue;
        }

        // Some permissions are intentionally preserved for a role by server-side policy.
        if (role.key === 'tenant' && ALWAYS_ALLOWED_BY_ROLE.tenant?.has(perm)) {
          test(`permissions ${role.key} ${perm}: tenant always keeps access`, async () => {
            const intended = withFlip(role.key, perm, false);
            await setCustomPerms(adminPage, adminCsrf, intended);
            const actualProbe = await resolveProbe(adminPage, probe, role.key, perm, adminCsrf, intended);
            const result = await probeAs(rolePage, roleCsrf, actualProbe, perm);
            expect(result.allowed, `tenant role must keep ${perm} even when toggled off (${result.status} ${result.url})`).toBeTruthy();
          });
          continue;
        }

        test(`permissions ${role.key} ${perm}: opposite of default permission`, async () => {
          const intended = withFlip(role.key, perm, !defaultGranted);
          await setCustomPerms(adminPage, adminCsrf, intended);
          const actualProbe = await resolveProbe(adminPage, probe, role.key, perm, adminCsrf, intended);
          const result = await probeAs(rolePage, roleCsrf, actualProbe, perm);
          if (!defaultGranted) {
            if (DENY_EVEN_WHEN_GRANTED[role.key]?.has(perm)) {
              expect(result.allowed, `${role.key} policy denies ${perm} even when granted (${result.status} ${result.url})`).toBeFalsy();
            } else {
              expect(result.allowed, `opposite(grant) ${perm} (${result.status} ${result.url})`).toBeTruthy();
            }
          } else {
            expect(result.allowed, `opposite(deny) ${perm} (${result.status} ${result.url})`).toBeFalsy();
          }
        });

        test(`permissions ${role.key} ${perm}: custom permission checked allows`, async () => {
          const intended = withFlip(role.key, perm, true);
          await setCustomPerms(adminPage, adminCsrf, intended);
          const actualProbe = await resolveProbe(adminPage, probe, role.key, perm, adminCsrf, intended);
          const result = await probeAs(rolePage, roleCsrf, actualProbe, perm);
          if (DENY_EVEN_WHEN_GRANTED[role.key]?.has(perm)) {
            expect(result.allowed, `${role.key} policy denies ${perm} even when granted (${result.status} ${result.url})`).toBeFalsy();
          } else {
            expect(result.allowed, `checked allows ${perm} (${result.status} ${result.url})`).toBeTruthy();
          }
        });

        test(`permissions ${role.key} ${perm}: custom permission unchecked denies`, async () => {
          const intended = withFlip(role.key, perm, false);
          await setCustomPerms(adminPage, adminCsrf, intended);
          const actualProbe = await resolveProbe(adminPage, probe, role.key, perm, adminCsrf, intended);
          const result = await probeAs(rolePage, roleCsrf, actualProbe, perm);
          expect(result.allowed, `unchecked denies ${perm} (${result.status} ${result.url})`).toBeFalsy();
        });
      }
    });
  }
});

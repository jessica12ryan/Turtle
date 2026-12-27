<div align="center">
<h1>Turtle — Tenant Management Portal</h1>
</div>
<p align="center">
<br>
<picture><img src="https://repository-images.githubusercontent.com/1275477979/f74f5103-328f-47ca-8a45-ef8eb8f2c23c" width="600"></picture>
</p>

A web application for managing rental properties, tenants, leases, maintenance tickets, rent payments, and tenancy applications. Designed for Docker and as a Home Assistant app.

## Quick Start

### Docker

Run this from the directory where you want to create a `Turtle/` directory.

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/stable/install.sh | bash
```

Non-interactive (skip confirmation):

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/stable/install.sh | bash -s -- --yes
```

To skip the confirmation and also skip host rebuild-watcher setup:

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/stable/install.sh | bash -s -- --yes --no-rebuild-watcher
```

Then open `http://localhost` in your browser (macOS: `open http://localhost`, Linux: `xdg-open http://localhost`).

The installer can optionally install a small host-side rebuild watcher (recommended for Docker installs). The watcher lets Turtle automatically rebuild the Docker image after an in-app update that requires image changes, without giving the app container Docker socket access.

The first boot presents a setup wizard. Choose **New Installation** to configure site information or **Restore Backup** to upload a `.turtle` backup.

#### Existing Docker install (host-side watcher setup)

If you already have Turtle installed and want automatic Docker image rebuilds after rebuild-required in-app updates, run this once on the host from your Turtle directory:

```bash
cd /path/to/Turtle
git pull
./scripts/install-rebuild-watcher.sh
```

This installs a host scheduler entry (macOS LaunchAgent or Linux cron) that checks every minute for a rebuild request written by Turtle and runs:

```bash
docker compose up -d --build app
```

To remove it:

```bash
./scripts/install-rebuild-watcher.sh --uninstall
```

#### Updating an existing production Docker environment

Use the in-app updater (Settings > Updates) as normal for app code updates. After pulling this feature/update:

1. On the host, pull the latest code in your Turtle directory:
   ```bash
   cd /path/to/Turtle
   git pull
   ```
2. Install the rebuild watcher once (host-side):
   ```bash
   ./scripts/install-rebuild-watcher.sh
   ```
3. Rebuild the app container once so the running container picks up the latest image/startup scripts:
   ```bash
   docker compose up -d --build app
   ```
4. Confirm the app is up and the watcher is installed:
   ```bash
   docker compose ps
   ./scripts/install-rebuild-watcher.sh
   ```

After this one-time host setup, when a future in-app update requires a Docker image rebuild, Turtle will write a rebuild request and the host watcher will run `docker compose up -d --build app` automatically. If the watcher is not installed, Turtle will show an admin-only warning on `/home` with the manual rebuild command.

Home Assistant add-on installs are updated through Home Assistant (not the in-app Docker rebuild watcher).

### Home Assistant App

Turtle is available as a Home Assistant app in two variants:

| Add-on | Channel | Source |
|--------|---------|--------|
| **Turtle** | Stable | `turtle-ha/` |
| **Turtle (Dev)** | Development | `turtle-ha-dev/` (builds from `master`) |

Both support **ingress** (embedded in HA UI) and **direct access** via port.

## Features

- **Properties** — manage details, photos, heating type, security deposits, listing status
- **Tenants** — main/secondary tenants, lease dates, scheduled move-out, auto-archive
- **Leases & Documents** — upload with auto-titling, document types, email with attachments
- **Maintenance Tickets** — create, assign, comment, status tracking, file attachments, archive/restore with conflict resolution
- **Rent Dashboard** — per-property payment tracking by defined pay period (due day through the day before the next due day), status badges (paid/partial/unpaid/exempt/vacant), and period exemptions that only admins and landlords can mark. Vacant properties are not listed and expect no payment; their history stays attached to the property, including after a tenant is deleted. Paid or unpaid history from past tenancies is preserved, and admins and landlords may exempt any period (including historical and vacant ones) to record that no payment is expected.
- **Tenancy Applications** — public submission form, review workflow, convert to tenant. The conversion dropdown offers vacant properties in your scope whether or not they are currently listed.
- **AI Assistant** — natural-language queries about properties, tenants, tickets. Admin-enabled per install; tenants never have access. Choose one provider in Settings → AI Assistant: OpenAI, Claude (Anthropic), Gemini (Google), OpenRouter, OpenCode (Zen gateway), or OpenCode Server (self-hosted HttpApi at e.g. `http://192.168.2.4:4096`, authenticated with HTTP Basic using username `opencode` and the configured password (a fallback to an empty username is attempted on 401)). Each provider keeps its own API key, and the model list can be refreshed from the provider before saving. Property and tenant identifiers are pseudonymized before any data leaves the installation; responses may be inaccurate.
- **Calendar** — move-in, lease end, and scheduled move-out dates
- **Resources** — shared links page, general and staff-only categories
- **Backup & Restore** — full system backup (`.turtle` format) via admin settings
- **Messaging** — side overlay with online users and their primary roles, direct messages, unread badges, sound alerts, rate limiting, admin toggle, and searchable conversation history in Settings
- **Public Listings & Guest Chats** — anonymous visitors see listed properties with per-property ad copy and can start a private two-way conversation with the property team; staff reply from the Guest Chats inbox
- **Profile** — personal details, preferences, and profile picture
- **Email** — lightweight SMTP client, email and in-app notification preferences per role
- **Role-Based Access** — Admin, Landlord, Property Manager, Maintenance, Tenant

## Permissions

Access control uses route middleware and granular permissions configurable in **Settings → Permissions**.

| Role | Scope |
|------|-------|
| **Admin** | Unrestricted access |
| **Landlord** | Full management of properties, tenants, staff, leases, tickets, rent |
| **Property Manager** | Assigned properties, tenants, tickets, rent |
| **Maintenance** | Tickets (view, update status, comment) |
| **Tenant** | Own tickets, assigned leases, rent status, resources |

### Public listings and visitor chats

Visitors who are not signed in see the public property listings at `/` instead of the login form; a **Sign In** link is shown in the page header. Only properties marked as listed (and not archived) appear, with their main photo and the manager-authored ad description. Edit the description under the property's edit page; placeholders `{{name}}`, `{{address}}`, `{{city}}`, `{{province}}`, `{{rent}}`, `{{heating}}` and `{{deposit}}` are replaced when the card is rendered. Long descriptions are clamped to three lines with a **See more** link that reveals the full text and, for properties with more than one photo, a thumbnail gallery. Those properties also show a **View all N photos** badge over the main photo; either the badge or a thumbnail opens a lightbox with previous/next navigation. Every photo URL is still authorised server-side for listed properties only.

A visitor can message the property team from any card. This starts a private two-way conversation: the browser receives a long-lived cookie and a shareable URL, while the app stores only a SHA-256 hash of the access token. Only the holder of that URL can read the conversation. Guests are identified by the email address they use, and have **one conversation per property** — messaging the same property again appends to that thread. The visitor is emailed the private link when they first write, plus a single "hub" link at `/listings/conversations/{token}` that lists all of their property conversations; the hub link also works after browser data is cleared. The "Return to a conversation" panel on `/listings` lists chats saved in the current browser and can email a fresh hub link to the address used. Issuing another link never invalidates earlier links, and only hashes of all issued tokens are stored. Staff with the `guest_chats.access` permission (landlords, property managers and admins by default) read and reply from **Guest Chats**; replies are scoped to properties the staff member manages. Every new visitor message creates an in-app notification and email for the assigned property manager only — or the landlord when the property has no manager; admins are not notified. Every staff reply emails the guest with a fresh direct link to the conversation.

## Email

Configured via **Settings → General** (SMTP) and **Settings → Notifications** (per-role preferences).

- **Docker dev**: Bundled Mailpit at `mailpit:1025`, UI at `localhost:8025`
- **HA add-on**: Mailpit bundled in-container, configurable port
- **Custom SMTP**: Set in Settings UI or `.env` file

### Gmail OAuth2 (XOAUTH2)

1. In Google Cloud Console, create an **OAuth client ID** (Web application) with the Gmail API scope `https://mail.google.com/`.
2. Copy the exact **Redirect URI** shown in **Settings → General → Email (SMTP)** into the client's *Authorized redirect URIs*.
3. Save the Client ID and Client Secret in Turtle, choose **OAuth2 (Google)** as the authentication method, and click **Connect with Google**.
4. Set the SMTP host to `smtp.gmail.com`, port `587` (STARTTLS) or `465` (implicit TLS), and leave the password blank.

Alternatively, paste a refresh token generated outside Turtle into the **Refresh Token** field. Tokens are stored in the settings table, so they persist in Docker and the HA add-on. The add-on also accepts `mail_auth_mode`, `mail_oauth_client_id`, `mail_oauth_client_secret`, `mail_oauth_refresh_token` and `mail_oauth_email` options.

## Localization

- Languages: English, French, Spanish — configurable in Settings or per-user
- Timezone: global default + per-user override
- Country: Canada or United States (provinces/states, postal/zip formats)
- NTP sync: configurable server, cached hourly, drift alert on dashboard

## Updating

**Docker** (admin): Settings → Updates → Apply Update (runs `git pull` + migrations). The admin dashboard checks for available updates automatically at most every six hours; Settings → Updates → Check for Updates runs an immediate check.

**HA add-on**: Rebuild the add-on or use the in-app updater inside the container.

## Persistent Data

- MySQL database → `mysql-data` Docker volume
- Uploaded files (leases, photos, tickets) → `turtle-storage` Docker volume
- MySQL/MariaDB error logs are readable only by the web group (`0640`); the Settings → Logging page uses that group access, so no world-readable log file is needed.

## License

Dual-licensed: **AGPL-3.0** (`LICENSE-AGPL.md`) for the hosted application (network use) and **MIT** (`LICENSE-MIT.md`) for reusable library code. See `LICENSE-AGPL.md` for AGPL terms and `LICENSE-MIT.md` for MIT terms.

Maintainer: jessica12ryan — jessica12ryan@outlook.com

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for development setup, coding standards, and pull request guidelines.

## Releases

- **`stable`** — Tagged releases for production use
- **`master`** — Active development branch

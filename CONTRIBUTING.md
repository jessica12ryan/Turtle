# Contributing to Turtle

Thank you for considering contributing to Turtle! This document outlines the guidelines and workflows for contributing.

## Table of Contents

- [Development Setup](#development-setup)
- [Updating](#updating)
- [Testing](#testing)
- [Branching Strategy](#branching-strategy)
- [Project Structure](#project-structure)
- [Coding Standards](#coding-standards)
- [Security](#security)
- [Pull Request Process](#pull-request-process)

## Development Setup

### Install Script (recommended)

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/master/install.sh | bash
```

Non-interactive (skip confirmation):

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/master/install.sh | bash -s -- --yes
```

The installer also installs a small host-side rebuild watcher automatically. The watcher lets Turtle automatically rebuild the Docker image after an in-app update that requires image changes, without giving the app container Docker socket access.

### Docker Manual Setup

```bash
git clone https://github.com/jessica12ryan/Turtle.git
cd Turtle
./scripts/install-rebuild-watcher.sh
docker compose up -d --build
```

Then open `http://localhost` in your browser (macOS: `open http://localhost`, Linux: `xdg-open http://localhost`).

The first boot presents a setup wizard. Choose **New Installation** to configure site information and create your admin account or **Restore Backup** to upload a `.turtle` backup.

**Mailpit** (email testing): http://localhost:8025. The UI binds to loopback by default; set `MAILPIT_UI_BIND` to a host LAN IP in `.env` if you need same-subnet access, and add any DNS name you use to `MAILPIT_ALLOWED_HOSTS`. Never bind Mailpit to `0.0.0.0`.

### Home Assistant App

The app can be tested locally by pointing the app repository to your local clone. See the `turtle-ha/` and `turtle-ha-dev/` directories for app configurations.

## Rebuilding CSS

Tailwind is built ahead of time; the app ships `www/assets/css/turtle.css` and does not download styles or scripts from a CDN at runtime. After changing classes in `www/Views/` or PHP helpers:

```bash
cd tools && npm install && npm run build:css
```

Commit the regenerated `www/assets/css/turtle.css`. Vendored JavaScript lives in `www/assets/vendor/`.

## Updating

>> Manual updating for developers

```bash
git checkout stable && git pull && docker compose up -d --build
```

`update.sh` (from a git checkout) is another option. Its temporary backup excludes `.env`, is deleted if the update fails, and a failed migration now aborts startup instead of being reported as a warning. Optional supply-chain checks can be enabled with environment variables:

| Variable | Effect |
| --- | --- |
| `UPDATE_EXPECTED_REMOTE` | Require `origin` to match this URL before fetching. |
| `UPDATE_EXPECTED_SHA` | Require the fetched branch tip to begin with this commit SHA. |
| `UPDATE_VERIFY_SIGNATURES=1` | Require the updated HEAD commit to have a verifiable Git signature. |

These checks are off by default so existing installations continue to update normally. The unauthenticated restore wizard at `/setup/restore` is only available on a fresh install with no active accounts; after that, use Settings → Backup & Restore.

Outbound fetches (update checks and NTP time) are restricted to public HTTPS endpoints: plain HTTP, embedded credentials, and private/loopback/link-local addresses are refused, including after redirects.

## Testing

**Test dashboard:** [Playwright + coverage results](https://jessica12ryan.github.io/Turtle/) (GitHub Pages).

All automated tests run in Docker so local runs, AI agents, and CI produce the same result:

```bash
./scripts/test.sh              # PHPUnit (unit + integration) + Playwright E2E
./scripts/test.sh unit         # pure-logic unit tests only
./scripts/test.sh integration  # database-backed tests only
./scripts/test.sh e2e          # browser smoke tests only
```

The test stack uses throwaway databases and never touches your `.env` or development data. See `AGENTS.md` for agent guidance and instructions on adding tests. Static analysis (`composer lint`) runs separately in `.github/workflows/lint.yml`.

**Email testing:** http://localhost:8025 (Mailpit). The UI is bound to `127.0.0.1` by default. To open it from another device on the same LAN, set `MAILPIT_UI_BIND` to this host's LAN IP in `.env` (for example `MAILPIT_UI_BIND=192.168.1.10`) and recreate the container. Do **not** set it to `0.0.0.0` — that would expose the UI (and its API) beyond the local network. SMTP stays on loopback; the app reaches it over the Compose network. If you access Mailpit through a DNS name rather than an IP, add that name to `MAILPIT_ALLOWED_HOSTS` to preserve DNS-rebinding protection.

The Home Assistant add-on publishes the same UI on port 8025, but only accepts connections from loopback and RFC 1918 private networks (`10/8`, `172.16/12`, `192.168/16`). All other source addresses receive HTTP 403.

## Branching Strategy

- **`stable`** — Tagged releases intended for production use. Only security fixes and critical patches are backported.
- **`master`** — Active development. All pull requests target `master`.

Feature branches should be named descriptively:

- `feat/short-description` for new features
- `fix/short-description` for bug fixes
- `refactor/short-description` for code improvements

## Project Structure

```
www/                  Apache document root — controllers, views, core framework
database/             Schema (schema.sql), seed data (seed.sql), migrations (migrate.sh)
docker/php/           Dockerfile + entrypoint + PHP config
turtle-ha/            Home Assistant production add-on
turtle-ha-dev/        Home Assistant development add-on
docker-compose.yml    Local development environment
update.sh             Update script (git pull + docker compose up)
```

## Coding Standards

### PHP

- Follow existing patterns in the codebase — mimic style of neighboring files.
- All user-facing strings must use the `__()` translation function and have entries in all language files (`www/lang/en.php`, `fr.php`, `es.php`).
- Use parameterized queries (`?` placeholders) for all database queries. Never concatenate user input into SQL strings.
- Escape output with `h()` (htmlspecialchars wrapper) in views. Never echo raw user input.
- All POST handlers must call `verify_csrf()` to validate the CSRF token.
- Use `redirectBack()` instead of `redirect(isset($_SERVER['HTTP_REFERER']) ...)` for open-redirect safety.

### Views

- New UI strings must use `<?= __('...') ?>` and be added to all three language files.
- Maintain compatibility with Home Assistant ingress — paths should use `asset()`, `base_url()`, and the ingress rewriting in `index.php`.

### JavaScript & CSS

- Keep JS in `www/assets/js/` and CSS in `www/assets/css/`.
- Tooltips use the `data-tooltip` attribute pattern defined in the global stylesheet.

## Security

If you discover a security vulnerability, **do not open a public issue**. Email the repository owner directly or use the GitHub Security Advisory tab.

### Security Best Practices

- All file uploads validate both extension **and** MIME type server-side (`finfo_file()`).
- Filenames in `Content-Disposition` headers must be sanitized with `sanitize_filename()` to prevent CRLF injection.
- Session idle timeout is enforced at 1 hour.
- Session cookies use `HttpOnly`, `SameSite=Lax`, and `Secure` (when HTTPS).

## Pull Request Process

1. Create a feature branch from `master`.
2. Make your changes following the coding standards above.
3. Run `php -l` on all modified PHP files to verify syntax.
4. If adding UI strings, update all three language files (`en.php`, `fr.php`, `es.php`).
5. Update documentation if your change affects public APIs, configuration, or UI behavior.
6. Open a pull request against `master` with a clear description of the change.
7. Ensure the PR description explains any database schema changes or migration requirements.

### PR Checklist

- [ ] PHP syntax check passes on all modified files
- [ ] UI strings use `__()` with translations in all 3 languages
- [ ] No breaking changes to existing functionality
- [ ] Home Assistant ingress compatibility maintained
- [ ] Documentation updated if needed

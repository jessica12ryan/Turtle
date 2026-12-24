# Test Dashboard Artifacts

This folder contains generated test-dashboard artifacts.

## Files

- `index.html` — self-contained, human-readable dashboard report (primary artifact). It is safe to open locally as a file.
- `latest.json` — machine-readable summary for the latest run.
- `history.json` — machine-readable run history used for trends.
- `permissions-status.json` — machine-readable default/custom permissions suite snapshot.
- `logo-icon.svg`, `logo.svg`, `.nojekyll` — static assets/support files.

## How to regenerate

The dashboard is generated together by `e2e/dashboard/build-dashboard.mjs`.

Common commands (from repo root):

```bash
./scripts/test.sh dashboard
./scripts/test.sh e2e
./scripts/test.sh full
```

`./scripts/test.sh dashboard` rebuilds from existing local test-result files. The `e2e` / `full` / `permissions-*` script modes rebuild the dashboard after test runs.

## Notes

- `index.html` is intentionally self-contained (baked data) so it works when opened from the filesystem (`file://`).
- `latest.json`, `history.json`, and `permissions-status.json` are generated alongside `index.html` by the same builder run.
- Do not hand-edit generated artifacts; regenerate them with the builder/script.

#!/usr/bin/env bash
# Canonical test runner. Every layer runs in Docker so local, AI and CI runs
# use the same PHP/MySQL/browser versions as the application.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

usage() {
    cat <<'USAGE'
Usage: ./scripts/test.sh [all|phpunit|unit|integration|e2e|dashboard|full|permissions-default|permissions-custom]

  all           PHPUnit (unit + integration) then Playwright E2E  (default)
  full          PHPUnit, then E2E + permissions-default + permissions-custom on one fresh stack
  phpunit       PHPUnit unit + integration only
  unit          PHPUnit Unit suite only
  integration   PHPUnit Integration suite only (needs MySQL)
  e2e           Playwright HTTP/UI smoke tests against a fresh stack
  dashboard     Build the static test dashboard from existing results
  permissions-default  Run E2E smoke then default permissions on one fresh stack (manual)
  permissions-custom   Run E2E smoke then custom permissions on one fresh stack (manual)
USAGE
}

MODE="${1:-all}"
case "$MODE" in
    all|full|phpunit|unit|integration|e2e|dashboard|permissions-default|permissions-custom) ;;
    -h|--help|help) usage; exit 0 ;;
    *) echo "Unknown mode: $MODE" >&2; usage; exit 1 ;;
esac

# Always tear down the throwaway stacks, even when a test fails.
cleanup() {
    docker compose -f docker-compose.e2e.yml down -v --remove-orphans >/dev/null 2>&1 || true
    docker compose -f docker-compose.test.yml down -v --remove-orphans >/dev/null 2>&1 || true
}
trap cleanup EXIT

run_phpunit() {
    local suite="${1:-}"
    echo "==> PHPUnit ${suite:-unit+integration} (Docker PHP 8.5 + MySQL 8.0)"
    mkdir -p test-results coverage
    local junit="--log-junit test-results/phpunit-junit.xml"
    local cov="--coverage-clover coverage/clover.xml --coverage-html coverage/html --coverage-text"
    local cmd="composer install --no-interaction --no-progress && php -d pcov.enabled=1 -d pcov.directory=/var/www/html/www vendor/bin/phpunit ${junit} ${cov}"
    if [ -n "$suite" ]; then
        cmd="composer install --no-interaction --no-progress && php -d pcov.enabled=1 -d pcov.directory=/var/www/html/www vendor/bin/phpunit --testsuite ${suite} ${junit} ${cov}"
    fi
    docker compose -f docker-compose.test.yml run --rm --build test bash -c "$cmd"
}

run_e2e() {
    echo "==> Playwright E2E (fresh Turtle stack)"
    cleanup
    local e2e_status=0
    docker compose -f docker-compose.e2e.yml run --rm playwright || e2e_status=$?
    build_dashboard e2e
    cleanup
    return $e2e_status
}

build_dashboard() {
    local mode="${1:-auto}"
    echo "==> Building test dashboard"
    if ! command -v node >/dev/null 2>&1; then
        echo "    (node not found; skipping dashboard build)"
        return 0
    fi

    local allow_missing_playwright="0"
    if [ ! -f e2e/test-results/results.json ]; then
        if [ "$mode" = "e2e" ]; then
            echo "    Missing required Playwright report: e2e/test-results/results.json" >&2
            return 1
        fi
        allow_missing_playwright="1"
    fi

    local perm_args=()
    if [ -f e2e/test-results/permissions-default.json ]; then
        perm_args+=(--permissions-default e2e/test-results/permissions-default.json)
    fi
    if [ -f e2e/test-results/permissions-custom.json ]; then
        perm_args+=(--permissions-custom e2e/test-results/permissions-custom.json)
    fi

    node e2e/dashboard/build-dashboard.mjs \
            --manifest e2e/dashboard/scope.manifest.json \
            --playwright e2e/test-results/results.json \
            --phpunit-junit test-results/phpunit-junit.xml \
            --php-clover coverage/clover.xml \
            --php-coverage coverage/coverage-summary.json \
            --allow-missing-playwright "$allow_missing_playwright" \
            "${perm_args[@]}" \
            --out docs/test-dashboard
}

run_permissions_on_same_stack() {
    local which="$1"
    local spec="tests/permissions/default.spec.ts"
    local out="test-results/permissions-default.json"
    if [ "$which" = "custom" ]; then
        spec="tests/permissions/custom.spec.ts"
        out="test-results/permissions-custom.json"
    fi
    echo "==> Permissions (${which}) on same stack"
    local status=0
    docker compose -f docker-compose.e2e.yml run --rm -e PERMISSIONS_SUITE="$which" playwright bash -lc "export BASE_URL=http://\$(getent hosts app | cut -d' ' -f1); npm ci --no-audit --no-fund && PLAYWRIGHT_JSON_OUTPUT_NAME=${out} npx playwright test ${spec} --reporter=line --reporter=json --output=test-results/artifacts-permissions-${which}" || status=$?
    return $status
}

run_e2e_then_permissions() {
    local which="${1:-both}" # default|custom|both
    echo "==> Playwright E2E + permissions (${which}) (fresh Turtle stack, same volume)"
    cleanup
    local status=0
    docker compose -f docker-compose.e2e.yml run --rm playwright || status=$?
    if [ $status -ne 0 ]; then
        build_dashboard e2e || true
        cleanup
        return $status
    fi

    if [ "$which" = "default" ] || [ "$which" = "both" ]; then
        run_permissions_on_same_stack default || status=$?
        if [ $status -ne 0 ]; then
            build_dashboard permissions || true
            cleanup
            return $status
        fi
    fi

    if [ "$which" = "custom" ] || [ "$which" = "both" ]; then
        run_permissions_on_same_stack custom || status=$?
    fi

    build_dashboard permissions || true
    cleanup
    return $status
}

run_full() {
    run_phpunit
    run_e2e_then_permissions both
}

case "$MODE" in
    unit)                run_phpunit Unit ;;
    integration)         run_phpunit Integration ;;
    phpunit)             run_phpunit ;;
    e2e)                 run_e2e ;;
    dashboard)           build_dashboard ;;
    permissions-default) run_e2e_then_permissions default ;;
    permissions-custom)  run_e2e_then_permissions custom ;;
    full)                run_full ;;
    all)                 run_phpunit; run_e2e ;;
esac

echo "==> Done: $MODE"

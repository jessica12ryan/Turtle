#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
TRIGGER="$REPO_DIR/storage/rebuild.request"
RUNNING="$REPO_DIR/storage/rebuild.request.running"
FAILED="$REPO_DIR/storage/rebuild.request.failed"
LOG="$REPO_DIR/storage/logs/update-rebuild.log"

mkdir -p "$REPO_DIR/storage/logs" 2>/dev/null || true

export PATH="/usr/local/bin:/opt/homebrew/bin:/usr/bin:/bin:/usr/sbin:/sbin:${PATH:-}"

log() {
  printf '[%s] %s\n' "$(date -u +"%Y-%m-%dT%H:%M:%SZ")" "$*" >> "$LOG" 2>/dev/null || true
}

if [ ! -f "$TRIGGER" ]; then
  exit 0
fi

if ! mv "$TRIGGER" "$RUNNING" 2>/dev/null; then
  exit 0
fi

log "Rebuild trigger claimed; starting docker compose build"

if ! command -v docker >/dev/null 2>&1; then
  log "ERROR: docker not found in PATH"
  mv "$RUNNING" "$FAILED" 2>/dev/null || true
  exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
  log "ERROR: docker compose not available"
  mv "$RUNNING" "$FAILED" 2>/dev/null || true
  exit 1
fi

cd "$REPO_DIR"
if docker compose up -d --build app >> "$LOG" 2>&1; then
  log "Docker rebuild completed successfully"
  rm -f "$RUNNING" "$FAILED" 2>/dev/null || true
  exit 0
else
  log "ERROR: docker compose rebuild failed"
  mv "$RUNNING" "$FAILED" 2>/dev/null || true
  exit 1
fi

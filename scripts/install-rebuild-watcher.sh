#!/usr/bin/env bash
set -euo pipefail

ACTION="install"
while [ $# -gt 0 ]; do
  case "$1" in
    --uninstall) ACTION="uninstall"; shift ;;
    --help|-h)
      echo "Usage: ./scripts/install-rebuild-watcher.sh [--uninstall]"
      exit 0
      ;;
    *)
      echo "Unknown option: $1" >&2
      exit 1
      ;;
  esac
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
WATCHER="$REPO_DIR/scripts/turtle-rebuild-watch.sh"
LABEL="com.turtle.rebuild-watch"
PLIST="$HOME/Library/LaunchAgents/${LABEL}.plist"
CRON_TAG="# turtle-rebuild-watch"

if [ ! -x "$WATCHER" ]; then
  chmod +x "$WATCHER"
fi

install_cron() {
  local tmp
  tmp="$(mktemp)"
  crontab -l 2>/dev/null | grep -v "$CRON_TAG" > "$tmp" || true
  echo "* * * * * /bin/bash \"$WATCHER\" $CRON_TAG" >> "$tmp"
  crontab "$tmp"
  rm -f "$tmp"
  echo "Installed cron job (runs every minute)."
}

uninstall_cron() {
  local tmp
  tmp="$(mktemp)"
  crontab -l 2>/dev/null | grep -v "$CRON_TAG" > "$tmp" || true
  crontab "$tmp"
  rm -f "$tmp"
  echo "Removed cron job (if present)."
}

install_launchd() {
  mkdir -p "$HOME/Library/LaunchAgents"
  cat > "$PLIST" <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
  <key>Label</key>
  <string>${LABEL}</string>
  <key>ProgramArguments</key>
  <array>
    <string>/bin/bash</string>
    <string>${WATCHER}</string>
  </array>
  <key>StartInterval</key>
  <integer>60</integer>
  <key>RunAtLoad</key>
  <true/>
  <key>StandardOutPath</key>
  <string>${REPO_DIR}/storage/logs/update-rebuild-launchd.log</string>
  <key>StandardErrorPath</key>
  <string>${REPO_DIR}/storage/logs/update-rebuild-launchd.log</string>
</dict>
</plist>
PLIST
  launchctl bootout "gui/$(id -u)/$LABEL" >/dev/null 2>&1 || true
  launchctl bootstrap "gui/$(id -u)" "$PLIST" >/dev/null 2>&1 || launchctl load "$PLIST" >/dev/null 2>&1 || true
  echo "Installed macOS LaunchAgent: $PLIST"
}

uninstall_launchd() {
  launchctl bootout "gui/$(id -u)/$LABEL" >/dev/null 2>&1 || launchctl unload "$PLIST" >/dev/null 2>&1 || true
  rm -f "$PLIST"
  echo "Removed macOS LaunchAgent (if present)."
}

OS="$(uname -s 2>/dev/null || echo unknown)"

if [ "$ACTION" = "uninstall" ]; then
  uninstall_cron
  if [ "$OS" = "Darwin" ]; then
    uninstall_launchd
  fi
  echo "Turtle rebuild watcher uninstalled."
  exit 0
fi

if [ "$OS" = "Darwin" ]; then
  install_launchd
  # Also remove old cron entry if any
  uninstall_cron >/dev/null 2>&1 || true
else
  install_cron
fi

echo "Turtle rebuild watcher installed for: $REPO_DIR"
echo "Trigger file: $REPO_DIR/storage/rebuild.request"
echo "Log file: $REPO_DIR/storage/logs/update-rebuild.log"

#!/usr/bin/env bash
set -euo pipefail

TURTLE_INSTALL_YES="${TURTLE_INSTALL_YES:-0}"
TURTLE_INSTALL_WATCHER="ask"

while [ $# -gt 0 ]; do
    case "$1" in
        --yes|-y)
            TURTLE_INSTALL_YES=1
            shift
            ;;
        --with-rebuild-watcher)
            TURTLE_INSTALL_WATCHER="yes"
            shift
            ;;
        --no-rebuild-watcher)
            TURTLE_INSTALL_WATCHER="no"
            shift
            ;;
        *)
            echo "Unknown option: $1" >&2
            echo "Usage: install.sh [--yes] [--with-rebuild-watcher|--no-rebuild-watcher]" >&2
            exit 1
            ;;
    esac
done

echo ""
echo "You are about to install: Turtle - Tenant Management Portal"
echo ""
echo "WARNINGS:"
echo "  Docker Desktop / Docker Engine with Docker Compose must be installed."
echo "  This script is intended for a fresh install and is not designed to be re-run."
echo ""

if [ "$TURTLE_INSTALL_YES" = "1" ]; then
    echo "Non-interactive mode (--yes), proceeding."
else
    if [ ! -t 0 ] && [ ! -r /dev/tty ]; then
        echo "No interactive terminal detected." >&2
        echo "Re-run with --yes, for example:" >&2
        echo "  curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/stable/install.sh | bash -s -- --yes" >&2
        exit 1
    fi

    printf "Do you wish to proceed? [N/y] "
    if [ -t 0 ]; then
        IFS= read -r ANSWER
    else
        IFS= read -r ANSWER </dev/tty
    fi

    case "${ANSWER:-}" in
        [Yy])
            ;;
        *)
            echo
            echo "Install cancelled."
            echo
            exit 1
            ;;
    esac
fi

if ! command -v git >/dev/null 2>&1; then
    echo "Error: git is required but was not found." >&2
    exit 1
fi

if ! command -v docker >/dev/null 2>&1; then
    echo "Error: docker is required but was not found." >&2
    exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
    echo "Error: Docker Compose is required (docker compose)." >&2
    exit 1
fi

if [ -e "Turtle" ]; then
    echo "Error: ./Turtle already exists. Remove it or choose a different directory." >&2
    exit 1
fi

echo "Downloading Turtle..."
git clone --branch stable https://github.com/jessica12ryan/Turtle.git

echo "Starting Turtle..."
cd Turtle
docker compose up -d --build

INSTALL_WATCHER="$TURTLE_INSTALL_WATCHER"
if [ "$INSTALL_WATCHER" = "ask" ]; then
    if [ "$TURTLE_INSTALL_YES" = "1" ]; then
        INSTALL_WATCHER="yes"
    else
        printf "Install host rebuild watcher for automatic Docker image rebuilds? [Y/n] "
        if [ -t 0 ]; then
            IFS= read -r WATCHER_ANSWER
        else
            IFS= read -r WATCHER_ANSWER </dev/tty
        fi
        case "${WATCHER_ANSWER:-}" in
            [Nn]) INSTALL_WATCHER="no" ;;
            *) INSTALL_WATCHER="yes" ;;
        esac
    fi
fi

if [ "$INSTALL_WATCHER" = "yes" ]; then
    if [ -x "./scripts/install-rebuild-watcher.sh" ]; then
        echo ""
        echo "Installing Turtle rebuild watcher..."
        if ! ./scripts/install-rebuild-watcher.sh; then
            echo "Warning: could not install rebuild watcher automatically." >&2
            echo "You can run it later from the Turtle directory: ./scripts/install-rebuild-watcher.sh" >&2
        fi
    else
        echo "Warning: rebuild watcher installer not found. You can install it later after updating." >&2
    fi
else
    echo ""
    echo "Skipped rebuild watcher install. You can install it later:"
    echo "  cd Turtle && ./scripts/install-rebuild-watcher.sh"
fi

echo ""
echo "Turtle is starting."
echo "Open http://localhost in your browser."

#!/usr/bin/env bash
# Updates this Laravel app on the server to the latest commit on GitHub.
#
#   bash scripts/deploy.sh          only deploys when GitHub has new commits
#   bash scripts/deploy.sh --force  rebuilds even if nothing changed
#
# Run by .github/workflows/deploy.yml over SSH after the tests pass. Safe to run from cron too.
# The server's .env and storage/ are never touched (both are in .gitignore).
set -euo pipefail

cd "$(dirname "$0")/.."
# The branch the server copy is on (master for this repo). DEPLOY_BRANCH=... overrides it.
BRANCH="${DEPLOY_BRANCH:-$(git rev-parse --abbrev-ref HEAD)}"

# Only one deploy at a time. Uses flock where it exists (all Ubuntu servers), otherwise a lock folder.
LOCK="${TMPDIR:-/tmp}/$(basename "$PWD")-deploy.lock"
if command -v flock >/dev/null 2>&1; then
  exec 9>"$LOCK"
  if ! flock -n 9; then
    echo "Another deploy is already running."
    exit 0
  fi
else
  if ! mkdir "$LOCK.d" 2>/dev/null; then
    echo "Another deploy is already running (or a stale lock: delete $LOCK.d if nothing is running)."
    exit 0
  fi
  RELEASE_LOCK="$LOCK.d"
  trap 'rmdir "$RELEASE_LOCK"' EXIT # released however the script ends
fi

git fetch --quiet origin "$BRANCH"
if [ "$(git rev-parse HEAD)" = "$(git rev-parse "origin/$BRANCH")" ] && [ "${1:-}" != "--force" ]; then
  echo "Already up to date ($(git rev-parse --short HEAD))."
  exit 0
fi

echo "Deploying $(git rev-parse --short "origin/$BRANCH"): $(git log -1 --format=%s "origin/$BRANCH")"

# Visitors get a "back soon" page instead of errors while files change. It always comes back up, even on failure.
php artisan down --retry=15 || true
trap 'php artisan up; if [ -n "${RELEASE_LOCK:-}" ]; then rmdir "$RELEASE_LOCK"; fi' EXIT

# Fast-forward only: stops instead of overwriting files that were edited by hand on the server.
git merge --ff-only "origin/$BRANCH"

composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci --no-audit --no-fund
npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan optimize

echo "Deployed $(git rev-parse --short HEAD)."

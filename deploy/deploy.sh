#!/usr/bin/env bash
# Deploys pixelforge.mietlabs.com. Runs as the `pixelforge` user, called by GitHub Actions over SSH.
# The Actions key can only run this script (command= in authorized_keys):
#   command="/home/pixelforge/deploy.sh",no-port-forwarding,no-pty,... ssh-ed25519 ... github-actions@pixelforge-studio
# The expected commit SHA arrives in SSH_ORIGINAL_COMMAND. After changing this file, copy it to
# /home/pixelforge/deploy.sh on the server, with Unix line endings.
set -euo pipefail

APP=/home/pixelforge/htdocs/pixelforge.mietlabs.com
PHP=/usr/bin/php8.4
SHA="${SSH_ORIGINAL_COMMAND:-}"

if ! [[ "$SHA" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Invalid SHA: '$SHA'" >&2
    exit 2
fi

cd "$APP"

exec 9>/home/pixelforge/deploy.lock
flock -n 9 || { echo "another deploy is running" >&2; exit 3; }

echo "==> git"
git fetch --quiet origin main
if [ "$(git rev-parse origin/main)" != "$SHA" ]; then
    echo "origin/main is not $SHA (a newer commit was pushed?)" >&2
    exit 4
fi
git reset --hard --quiet "$SHA"

echo "==> composer"
$PHP /usr/local/bin/composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet
$PHP artisan optimize:clear

echo "==> npm"
npm ci --no-audit --no-fund --loglevel=error
npm run build --silent

echo "==> artisan"
$PHP artisan migrate --force
[ -L public/storage ] || $PHP artisan storage:link
$PHP artisan optimize
$PHP artisan queue:restart

echo "$SHA" > public/REVISION
echo "==> live: $SHA"

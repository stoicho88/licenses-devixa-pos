#!/usr/bin/env bash
# Runs on the server after GitHub Actions uploaded the code: DB backup → migrate → opcache reset.
set -euo pipefail
APP="${1:-/var/www/devixa-license}"
PHP="${PHP_BIN:-php}"           # on shared hosting e.g. /opt/alt/php83/usr/bin/php or php83
cd "$APP"
chmod +x bin/console deploy/*.sh
chmod 600 .env 2>/dev/null || true; chmod 700 storage .git 2>/dev/null || true

# Copy of the SQLite database before migrating (last 20 kept).
DB="storage/license.sqlite"
if [ -f "$DB" ]; then
  mkdir -p storage/backups
  sqlite3 "$DB" ".backup storage/backups/license-$(date -u +%Y%m%d-%H%M%S).sqlite" 2>/dev/null \
    || cp "$DB" "storage/backups/license-$(date -u +%Y%m%d-%H%M%S).sqlite"
  ls -1t storage/backups/license-*.sqlite | tail -n +21 | xargs -r rm -f
fi

$PHP bin/console migrate

# Own server: reload php-fpm so opcache picks up the new code at once (sudoers line from install.sh).
# Shared hosting (no sudo): skipped – opcache sees the changed files within a few seconds.
if command -v sudo >/dev/null && sudo -n /usr/bin/systemctl reload php8.3-fpm 2>/dev/null; then
  echo "php-fpm reloaded"
fi

echo "Deployed $(cat REVISION 2>/dev/null || echo '?')"

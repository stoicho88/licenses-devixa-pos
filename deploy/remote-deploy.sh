#!/usr/bin/env bash
# Runs on the server after GitHub Actions uploaded the code: DB backup → migrate → opcache reset.
set -euo pipefail
APP="${1:-/var/www/devixa-license}"
cd "$APP"
chmod +x bin/console deploy/*.sh

# Copy of the SQLite database before migrating (last 20 kept).
DB="storage/license.sqlite"
if [ -f "$DB" ]; then
  mkdir -p storage/backups
  sqlite3 "$DB" ".backup storage/backups/license-$(date -u +%Y%m%d-%H%M%S).sqlite" 2>/dev/null \
    || cp "$DB" "storage/backups/license-$(date -u +%Y%m%d-%H%M%S).sqlite"
  ls -1t storage/backups/license-*.sqlite | tail -n +21 | xargs -r rm -f
fi

php bin/console migrate

# PHP-FPM caches code (opcache); a reload picks up the new files at once.
# Needs in /etc/sudoers.d/devixa-license:  deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm
sudo -n /usr/bin/systemctl reload php8.3-fpm 2>/dev/null || echo "note: php-fpm not reloaded (opcache refreshes within a few seconds)"

echo "Deployed $(cat REVISION 2>/dev/null || echo '?')"

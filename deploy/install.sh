#!/usr/bin/env bash
# First install on Ubuntu 24.04 (run as root). Usage: deploy/install.sh admin@devixa.de
set -euo pipefail
ADMIN_EMAIL="${1:?admin email}"
APP=/var/www/devixa-license

apt-get install -y nginx php8.3-fpm php8.3-sqlite3 php8.3-zip php8.3-mbstring certbot python3-certbot-nginx
cd "$APP"
[ -f .env ] || cp .env.example .env
chown -R www-data:www-data storage
chmod 640 .env && chown root:www-data .env
sudo -u www-data php bin/console migrate
grep -q '^LICENSE_PRIVATE_KEY=.\+' .env || php bin/console keygen
chown root:www-data .env
php bin/console admin:create "$ADMIN_EMAIL"
cp deploy/php.ini /etc/php/8.3/fpm/conf.d/90-devixa-license.ini
cp deploy/nginx.conf /etc/nginx/sites-available/license.devixa.de
ln -sf /etc/nginx/sites-available/license.devixa.de /etc/nginx/sites-enabled/
systemctl reload php8.3-fpm nginx
echo '15 3 * * * www-data php /var/www/devixa-license/bin/console cleanup >/dev/null' > /etc/cron.d/devixa-license
certbot --nginx -d license.devixa.de
echo "Done. Back up .env (LICENSE_PRIVATE_KEY) and storage/license.sqlite."

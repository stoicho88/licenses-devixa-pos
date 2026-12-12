#!/usr/bin/env bash
# First install on Ubuntu 24.04 (run as root from a clone of the repo).
# Usage: sudo deploy/install.sh admin@devixa.de
# After this, every push to main deploys itself (.github/workflows/deploy.yml).
set -euo pipefail
ADMIN_EMAIL="${1:?admin email}"
APP=/var/www/devixa-license
DOMAIN=license.devixa.de
SRC="$(cd "$(dirname "$0")/.." && pwd)"

apt-get install -y nginx php8.3-fpm php8.3-sqlite3 php8.3-mbstring php8.3-zip sqlite3 rsync certbot python3-certbot-nginx

# Code in $APP (if the clone is elsewhere, copy it there)
if [ "$SRC" != "$APP" ]; then
  mkdir -p "$APP" && rsync -a --exclude='.git/' "$SRC"/ "$APP"/
fi
cd "$APP"

# deploy user for GitHub Actions: in the www-data group, may reload php-fpm
id deploy >/dev/null 2>&1 || adduser --disabled-password --gecos "" deploy
usermod -aG www-data deploy
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
touch /home/deploy/.ssh/authorized_keys && chown deploy:deploy /home/deploy/.ssh/authorized_keys && chmod 600 /home/deploy/.ssh/authorized_keys
echo 'deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm' > /etc/sudoers.d/devixa-license
chmod 440 /etc/sudoers.d/devixa-license

# Ownership: code deploy:www-data (www-data reads), storage + .env writable by the group
chown -R deploy:www-data "$APP"
find "$APP" -type d -exec chmod 2775 {} +
mkdir -p storage/releases storage/backups
chmod -R g+rwX storage

[ -f .env ] || cp .env.example .env
sudo -u deploy php bin/console migrate
grep -q '^LICENSE_PRIVATE_KEY=.\+' .env || php bin/console keygen
chown deploy:www-data .env && chmod 640 .env
chown -R deploy:www-data storage && chmod -R g+rwX storage
php bin/console admin:create "$ADMIN_EMAIL"

cp deploy/php.ini /etc/php/8.3/fpm/conf.d/90-devixa-license.ini
sed "s/license.devixa.de/$DOMAIN/" deploy/nginx.conf > /etc/nginx/sites-available/$DOMAIN
ln -sf /etc/nginx/sites-available/$DOMAIN /etc/nginx/sites-enabled/
nginx -t && systemctl reload php8.3-fpm nginx
echo "15 3 * * * deploy php $APP/bin/console cleanup >/dev/null" > /etc/cron.d/devixa-license
certbot --nginx -d "$DOMAIN"

cat <<EOF

Готово. Остава:
  1. Копие на $APP/.env (LICENSE_PRIVATE_KEY) и $APP/storage/license.sqlite на сигурно място.
  2. Автоматичен deploy: ключ за GitHub Actions
       ssh-keygen -t ed25519 -N "" -C github-deploy -f /root/github-deploy
       cat /root/github-deploy.pub >> /home/deploy/.ssh/authorized_keys
     В GitHub → Settings → Secrets and variables → Actions:
       DEPLOY_HOST=$DOMAIN  DEPLOY_USER=deploy  DEPLOY_SSH_KEY=<съдържанието на /root/github-deploy>
       DEPLOY_KNOWN_HOSTS=<изхода на: ssh-keyscan $DOMAIN>
     после: rm /root/github-deploy
EOF

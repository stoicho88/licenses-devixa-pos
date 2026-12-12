#!/usr/bin/env bash
# Install on shared hosting / a server without sudo (cPanel, Plesk, SuperHosting, …).
# Run as your own hosting user from the uploaded/cloned folder:
#   bash deploy/install-shared.sh you@devixa.de [php binary]
set -euo pipefail
ADMIN_EMAIL="${1:?admin email}"
PHP="${2:-${PHP_BIN:-php}}"
APP="$(cd "$(dirname "$0")/.." && pwd)"
cd "$APP"
case "$APP" in
  */public_html/*|*/www/*|*/htdocs/*|*/httpdocs/*)
    echo "ВНИМАНИЕ: $APP е в уеб папката. Ако сървърът не чете .htaccess, .env (частният ключ) и базата се виждат отвън."
    echo "Преместете го извън нея, напр.: mv \"$APP\" ~/licenses-devixa-pos, и в уеб папката оставете само връзка към public/."
    exit 1 ;;
esac

echo "== PHP: $($PHP -r 'echo PHP_VERSION;')"
$PHP -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || { echo "Нужен е PHP 8.2+. Посочете друг: bash deploy/install-shared.sh $ADMIN_EMAIL php82"; exit 1; }
for ext in sodium pdo_sqlite mbstring; do
  $PHP -r "exit(extension_loaded('$ext') ? 0 : 1);" || { echo "Липсва PHP разширение: $ext (включете го от панела на хостинга, PHP Selector / PHP Extensions)"; exit 1; }
done

mkdir -p storage/releases storage/backups
chmod 700 storage
[ -f .env ] || cp .env.example .env
chmod 600 .env
sed -i 's/^TRUSTED_PROXIES=.*/TRUSTED_PROXIES=/' .env
$PHP bin/console migrate
grep -q '^LICENSE_PRIVATE_KEY=.\+' .env || $PHP bin/console keygen
$PHP bin/console admin:create "$ADMIN_EMAIL"

mkdir -p ~/.ssh && chmod 700 ~/.ssh && touch ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys

cat <<EOT

Готово в $APP. Остава в панела на хостинга:
  1. Поддомейн license.devixa.de с папка (document root): $APP/public
     Ако панелът не позволява public/, насочете го към $APP – .htaccess пренасочва и пази .env и базата.
  2. SSL (Let's Encrypt) за поддомейна.
  3. Cron, веднъж на ден:  $PHP $APP/bin/console cleanup
  4. Копие на $APP/.env (LICENSE_PRIVATE_KEY) на сигурно място.

Автоматичен deploy от GitHub:
  ssh-keygen -t ed25519 -N "" -C github-deploy -f ~/github-deploy
  cat ~/github-deploy.pub >> ~/.ssh/authorized_keys
  GitHub → Settings → Secrets and variables → Actions:
    secrets:   DEPLOY_HOST=<SSH хост>  DEPLOY_PORT=<SSH порт>  DEPLOY_USER=$(whoami)
               DEPLOY_PATH=$APP  DEPLOY_SSH_KEY=<съдържанието на ~/github-deploy>
               DEPLOY_KNOWN_HOSTS=<ssh-keyscan -p ПОРТ ХОСТ>
    variables: PHP_BIN=$PHP   APP_URL=https://license.devixa.de
  после: rm ~/github-deploy
EOT

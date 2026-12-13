# Devixa License Server

The licence and update server for **Devixa POS** (`license.devixa.de`). Plain PHP 8.0+, with no Composer and no framework. It runs on any host with PHP-FPM, the sodium extension and PDO (SQLite or MySQL).

- **Abonamenti:** plan, functions, seats (installations) and expiry, managed by hand from the admin panel. Every extension is recorded with its amount and invoice reference.
- **Signed keys:** Ed25519, in exactly the format `restaurant-pos` verifies (`App\Domain\License\License::verify`). The private key exists only on this server.
- **Automatic activation:** the POS sends the activation code and its `install_id` and receives a key. After that it refreshes the key once a day.
- **POS updates for the Windows agent:** `GET /api/pos/latest` and `/api/pos/download/{version}`, available to paid installations only.
- **Offline key:** for a POS with no internet. It is valid until the end of the subscription.

## Install

```bash
git clone https://github.com/stoicho88/licenses-devixa-pos.git /var/www/devixa-license && cd /var/www/devixa-license
sudo deploy/install.sh you@devixa.de      # nginx, php-fpm, migrate, keygen, admin, certbot
```

**Shared hosting without sudo** (cPanel, Plesk, SuperHosting): upload or clone the code into your home folder and run `bash deploy/install-shared.sh you@devixa.de [php83]`. The script checks PHP and its extensions, creates the database, the key and the admin, then prints what to set in the hosting panel: the subdomain pointed at `public/`, SSL, cron, and the secrets for GitHub. Apache/LiteSpeed is served by the `.htaccess` files. If the panel cannot point the subdomain at `public/`, the root `.htaccess` redirects there and blocks `.env` and the database.

Or step by step:

```bash
cp .env.example .env
php bin/console migrate
php bin/console keygen                    # prints LICENSE_PUBLIC_KEY for the POS
php bin/console admin:create you@devixa.de
php -S 127.0.0.1:8080 -t public           # local
```

### Local test on Windows

Download the code (`git clone` or **Code → Download ZIP**) and double-click **`deploy\windows\start.bat`**. On first run it downloads PHP 8.3 into `runtime\` (nothing is installed in the system), creates the database, the key and an admin (`admin@devixa.local`, the password is printed), starts the server at `http://127.0.0.1:8080` and opens the panel. On later runs it only starts the server. `test.bat` runs the tests. `start.bat -Reset` starts over with an empty database. If PHP does not start, install the [Visual C++ Redistributable x64](https://aka.ms/vs/17/release/vc_redist.x64.exe).

### Automatic deploy

Every push to `main` runs the tests, then GitHub Actions copies the code to the server with rsync. On the server it backs up the database, runs `migrate` and reloads php-fpm (`.github/workflows/deploy.yml`, `deploy/remote-deploy.sh`). `.env` and `storage/` are never touched. At the end, `install.sh` prints which secrets to set: `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`.

**Back up `.env` (LICENSE_PRIVATE_KEY) and `storage/license.sqlite`.** If you lose the private key, every POS needs a new public key.

Required PHP extensions: `sodium`, `pdo_sqlite` (or `pdo_mysql`), `mbstring`, `zip` (tests only).

## Daily work in the admin panel

1. **Клиенти → Нов клиент**
2. **Нов абонамент:** pick a plan (the functions and seats fill in by themselves) and a term. You get a code such as `DVX-7KQ2-M9XA-P4TR`.
3. The customer enters the code in **POS → Администрация → Абонамент**. The POS activates and then refreshes the key itself.
4. When the customer pays, use **Удължи** with the months, amount and invoice number. The POS picks up the new date within 24 hours.
5. **Освободи** a seat when the POS moves to another computer. **Спри абонамента** if the customer does not pay.
6. **Версии на POS:** upload the zip from `deploy/build-release.sh` and publish it. Agents with a subscription see it.

## API

All responses are JSON. A refusal looks like `{ok:false, error:"<code>", message:"<Bulgarian text to show>"}`.

| | Request | Response |
|---|---|---|
| `POST /api/v1/activate` | `{code, install_id, site_name?, pos_version?}` | `{ok, key, license, refresh_after_hours}` |
| `POST /api/v1/refresh` | `Authorization: Bearer <key>`, `{install_id, pos_version?, site_name?}` | the same |
| `POST /api/v1/deactivate` | `Authorization: Bearer <key>`, `{install_id}` | `{ok}` (frees the seat) |
| `GET /api/pos/latest` | `Authorization: Bearer <key>`, `X-Install-Id` | `{version, url, sha256, size, notes}` |
| `GET /api/pos/download/{v}` | same headers | zip |
| `GET /api/v1/public-key` | | `{public_key}` |
| `GET /up` | | health check |

Error codes: `unknown_code` 404, `seats_full` 409, `expired` 402, `feature_missing` 402, `revoked` 403, `released` 410, `bad_key` / `other_install` / `key_required` 401, `invalid_install_id` 422, `rate_limited` 429.

### The key

`base64url(payload JSON).base64url(Ed25519 signature)`. Payload:

```json
{"v":1,"lid":12,"customer":"Пирин ЕООД","plan":"Стандарт","features":["table_calls","qr_orders","backups","updates"],
 "seats":1,"install_id":"…","issued_at":"2026-12-12T08:00:00Z","expires_at":"2027-01-12T08:00:00Z",
 "subscription_until":"2027-12-31T23:59:59Z","offline":false}
```

- `expires_at` (what the POS checks) for an **online** key is `min(subscription end, now + 31 days)`. A paid customer never notices this because the POS refreshes the key every day. A suspended or unpaid installation loses the paid functions within about a month, plus the POS's 14 days of grace, even if it never connects again.
- `subscription_until` is the real end of the subscription. The POS shows this date.
- For an offline key, `expires_at` = `subscription_until`.

Integration with the POS: [docs/POS-INTEGRATION.md](docs/POS-INTEGRATION.md).

## Tests

```bash
php tests/run.php
```

The tests use a copy of the POS's `verify()`. They prove that the POS accepts the keys and rejects forged ones, keys for another installation, and keys signed with another key.

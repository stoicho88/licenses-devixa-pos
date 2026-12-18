<?php

declare(strict_types=1);

namespace Devixa\License;

/**
 * Subscriptions and the keys issued for them.
 *
 * Online keys (activate / refresh) are valid until min(subscription end, now + ONLINE_KEY_DAYS): the POS refreshes
 * daily, so a paid customer never notices, while a revoked or unpaid installation loses the paid features within
 * that window (+ the POS's own 14 days of grace). Offline keys, made by an admin for a POS without internet,
 * are valid until the subscription end. Both carry subscription_until so the POS can show the real end date.
 */
final class Licenses
{
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function onlineKeyDays(): int
    {
        return max(1, (int) Env::get('ONLINE_KEY_DAYS', '31'));
    }

    public static function newCode(): string
    {
        do {
            $groups = [];
            for ($g = 0; $g < 3; $g++) {
                $s = '';
                for ($i = 0; $i < 4; $i++) {
                    $s .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
                }
                $groups[] = $s;
            }
            $code = 'DVX-'.implode('-', $groups);
        } while (Db::value('SELECT 1 FROM licenses WHERE activation_code = ?', [$code]));

        return $code;
    }

    /** "dvx abcd-efgh ijkl" → "DVX-ABCD-EFGH-IJKL" */
    public static function normalizeCode(string $code): string
    {
        $raw = preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
        if (str_starts_with($raw, 'DVX')) {
            $raw = substr($raw, 3);
        }

        return 'DVX-'.implode('-', str_split($raw, 4));
    }

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM licenses WHERE id = ?', [$id]);
    }

    /** @return string[] */
    public static function features(array $license): array
    {
        return Plans::clean(json_decode((string) $license['features'], true));
    }

    public static function isExpired(array $license): bool
    {
        return strtotime($license['expires_at'].' UTC') <= time();
    }

    public static function create(int $customerId, string $plan, array $features, int $seats, string $expiresAt, string $notes = '', ?int $adminId = null): int
    {
        $now = Db::now();
        $id = Db::insert('licenses', [
            'customer_id' => $customerId,
            'product' => 'pos',
            'plan' => $plan,
            'features' => json_encode(Plans::clean($features)),
            'seats' => max(1, $seats),
            'expires_at' => self::endOfDay($expiresAt),
            'activation_code' => self::newCode(),
            'status' => 'active',
            'notes' => $notes,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Events::log('created', $id, null, ['plan' => $plan, 'expires_at' => self::endOfDay($expiresAt), 'admin' => $adminId]);

        return $id;
    }

    public static function tz(): \DateTimeZone
    {
        return new \DateTimeZone(Env::get('DISPLAY_TIMEZONE', 'Europe/Sofia'));
    }

    /** Date (Y-m-d) → the end of that day in Sofia, stored as UTC; full datetimes are kept. */
    public static function endOfDay(string $date): string
    {
        $date = trim($date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return (new \DateTimeImmutable($date.' 23:59:59', self::tz()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $ts = strtotime($date.' UTC');
        if ($ts === false) {
            throw new \InvalidArgumentException('Невалидна дата: '.$date);
        }

        return gmdate('Y-m-d H:i:s', $ts);
    }

    /** Extends from the later of (current end, now) by N months, or to an explicit date. Records the extension. */
    public static function extend(int $licenseId, ?int $months, ?string $toDate, string $amount = '', string $currency = 'EUR', string $reference = '', string $note = '', ?int $adminId = null): string
    {
        $license = self::find($licenseId) ?? throw new \InvalidArgumentException('Няма такъв лиценз');
        $previous = $license['expires_at'];
        if ($toDate !== null && $toDate !== '') {
            $new = self::endOfDay($toDate);
        } else {
            $months = max(1, (int) $months);
            $base = (new \DateTimeImmutable('@'.max(strtotime($previous.' UTC'), time())))->setTimezone(self::tz());
            $new = self::endOfDay($base->modify('+'.$months.' months')->format('Y-m-d'));
        }
        Db::transaction(function () use ($licenseId, $previous, $new, $amount, $currency, $reference, $note, $adminId) {
            Db::update('licenses', $licenseId, ['expires_at' => $new, 'updated_at' => Db::now()]);
            Db::insert('extensions', [
                'license_id' => $licenseId, 'previous_expires_at' => $previous, 'new_expires_at' => $new,
                'amount' => $amount, 'currency' => $currency ?: 'EUR', 'reference' => $reference, 'note' => $note,
                'admin_id' => $adminId, 'created_at' => Db::now(),
            ]);
            Events::log('extended', $licenseId, null, ['from' => $previous, 'to' => $new, 'amount' => $amount, 'admin' => $adminId]);
        });

        return $new;
    }

    public static function activeInstallations(int $licenseId): array
    {
        return Db::all('SELECT * FROM installations WHERE license_id = ? AND released_at IS NULL ORDER BY last_seen_at DESC', [$licenseId]);
    }

    public static function customerName(array $license): string
    {
        $c = Db::one('SELECT name, company FROM customers WHERE id = ?', [$license['customer_id']]);

        return $c === null ? '' : ($c['company'] !== '' ? $c['company'] : $c['name']);
    }

    /** Signed key for one installation. */
    public static function issueKey(array $license, string $installId, bool $offline = false): array
    {
        $subscriptionEnd = strtotime($license['expires_at'].' UTC');
        $keyEnd = $offline ? $subscriptionEnd : min($subscriptionEnd, time() + self::onlineKeyDays() * 86400);
        $payload = [
            'v' => 1,
            'lid' => (int) $license['id'],
            'customer' => self::customerName($license),
            'plan' => Plans::label($license['plan']),
            'features' => self::features($license),
            'seats' => (int) $license['seats'],
            'install_id' => $installId,
            'issued_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $keyEnd),
            'subscription_until' => gmdate('Y-m-d\TH:i:s\Z', $subscriptionEnd),
            'offline' => $offline,
        ];

        return ['key' => Signer::sign($payload), 'payload' => $payload];
    }

    private static function cleanInstallId(string $installId): string
    {
        $installId = trim($installId);
        if (! preg_match('/^[A-Za-z0-9\-]{8,64}$/', $installId)) {
            throw new ApiError(422, 'Невалиден идентификатор на инсталацията.', 'invalid_install_id');
        }

        return strtolower($installId);
    }

    /** POS → activation code + its install_id. Binds a seat and returns a key. */
    public static function activate(string $code, string $installId, string $siteName, string $posVersion, string $ip): array
    {
        $installId = self::cleanInstallId($installId);
        $license = Db::one('SELECT * FROM licenses WHERE activation_code = ?', [self::normalizeCode($code)]);
        if ($license === null) {
            Events::log('refused', null, null, ['reason' => 'unknown_code', 'install_id' => $installId], $ip);
            throw new ApiError(404, 'Няма такъв код за активиране. Проверете го или се свържете с Devixa.', 'unknown_code');
        }
        $lid = (int) $license['id'];
        if ($license['status'] !== 'active') {
            Events::log('refused', $lid, null, ['reason' => 'revoked', 'install_id' => $installId], $ip);
            throw new ApiError(403, 'Този абонамент е спрян. Свържете се с Devixa.', 'revoked');
        }
        if (self::isExpired($license)) {
            Events::log('refused', $lid, null, ['reason' => 'expired', 'install_id' => $installId], $ip);
            throw new ApiError(402, 'Абонаментът е изтекъл на '.substr($license['expires_at'], 0, 10).'. Подновете го при Devixa.', 'expired');
        }

        return Db::transaction(function () use ($license, $lid, $installId, $siteName, $posVersion, $ip) {
            $now = Db::now();
            $existing = Db::one('SELECT * FROM installations WHERE license_id = ? AND install_id = ? AND released_at IS NULL', [$lid, $installId]);
            if ($existing !== null) {
                Db::update('installations', (int) $existing['id'], ['site_name' => mb_substr($siteName, 0, 190) ?: $existing['site_name'],
                    'pos_version' => mb_substr($posVersion, 0, 32), 'ip' => $ip, 'last_seen_at' => $now]);
                $instId = (int) $existing['id'];
                $type = 'reactivated';
            } else {
                $used = (int) Db::value('SELECT COUNT(*) FROM installations WHERE license_id = ? AND released_at IS NULL', [$lid]);
                if ($used >= (int) $license['seats']) {
                    Events::log('refused', $lid, null, ['reason' => 'seats_full', 'install_id' => $installId], $ip);
                    throw new ApiError(409, 'Всички места по абонамента са заети ('.$license['seats'].'). Освободете старата инсталация или поискайте още място от Devixa.', 'seats_full');
                }
                // The same POS moving to another subscription leaves the old one.
                Db::run('UPDATE installations SET released_at = ? WHERE install_id = ? AND released_at IS NULL', [$now, $installId]);
                $instId = Db::insert('installations', [
                    'license_id' => $lid, 'install_id' => $installId, 'site_name' => mb_substr($siteName, 0, 190),
                    'pos_version' => mb_substr($posVersion, 0, 32), 'ip' => $ip, 'first_seen_at' => $now, 'last_seen_at' => $now,
                ]);
                $type = 'activated';
            }
            Events::log($type, $lid, $instId, ['install_id' => $installId, 'site' => $siteName, 'version' => $posVersion], $ip);

            return self::issueKey($license, $installId);
        });
    }

    /**
     * The installation behind a key: signature valid, key made for this install_id, still bound.
     * @return array{0: array, 1: array, 2: array} [license, installation, payload]
     */
    public static function resolveKey(string $key, string $installId, string $ip): array
    {
        $installId = self::cleanInstallId($installId);
        $payload = Signer::verify($key);
        if ($payload === null || empty($payload['lid'])) {
            Events::log('refused', null, null, ['reason' => 'bad_key', 'install_id' => $installId], $ip);
            throw new ApiError(401, 'Лицензният ключ е невалиден.', 'bad_key');
        }
        if (strtolower((string) ($payload['install_id'] ?? '')) !== $installId) {
            Events::log('refused', (int) $payload['lid'], null, ['reason' => 'other_install', 'install_id' => $installId], $ip);
            throw new ApiError(401, 'Лицензният ключ е за друга инсталация.', 'other_install');
        }
        $license = self::find((int) $payload['lid']);
        if ($license === null) {
            throw new ApiError(401, 'Лицензният ключ е невалиден.', 'bad_key');
        }
        $installation = Db::one('SELECT * FROM installations WHERE license_id = ? AND install_id = ? AND released_at IS NULL', [(int) $license['id'], $installId]);
        if ($installation === null) {
            Events::log('refused', (int) $license['id'], null, ['reason' => 'released', 'install_id' => $installId], $ip);
            throw new ApiError(410, 'Тази инсталация е освободена от абонамента. Активирайте я отново с кода.', 'released');
        }
        if ($license['status'] !== 'active') {
            Events::log('refused', (int) $license['id'], (int) $installation['id'], ['reason' => 'revoked'], $ip);
            throw new ApiError(403, 'Този абонамент е спрян. Свържете се с Devixa.', 'revoked');
        }

        return [$license, $installation, $payload];
    }

    /** Daily from the POS: a fresh key with the current plan, features and end date (also after it expired). */
    public static function refresh(string $key, string $installId, string $posVersion, string $siteName, string $ip): array
    {
        [$license, $installation] = self::resolveKey($key, $installId, $ip);
        $row = ['ip' => $ip, 'last_seen_at' => Db::now()];
        if ($posVersion !== '') {
            $row['pos_version'] = mb_substr($posVersion, 0, 32);
        }
        if ($siteName !== '') {
            $row['site_name'] = mb_substr($siteName, 0, 190);
        }
        Db::update('installations', (int) $installation['id'], $row);
        // One "refreshed" event per installation per day is enough for the log.
        $today = gmdate('Y-m-d').' 00:00:00';
        if (! Db::value("SELECT 1 FROM events WHERE installation_id = ? AND type = 'refreshed' AND created_at >= ?", [(int) $installation['id'], $today])) {
            Events::log('refreshed', (int) $license['id'], (int) $installation['id'], ['version' => $posVersion], $ip);
        }

        return self::issueKey($license, $installation['install_id']);
    }

    /** The POS gives its seat back (moving to another computer). */
    public static function deactivate(string $key, string $installId, string $ip): void
    {
        [$license, $installation] = self::resolveKey($key, $installId, $ip);
        Db::update('installations', (int) $installation['id'], ['released_at' => Db::now()]);
        Events::log('deactivated', (int) $license['id'], (int) $installation['id'], null, $ip);
    }

    /** May this installation download POS updates now? */
    public static function authorizeUpdate(string $key, string $installId, string $ip): array
    {
        [$license, $installation] = self::resolveKey($key, $installId, $ip);
        if (self::isExpired($license)) {
            throw new ApiError(402, 'Абонаментът е изтекъл – обновяванията са спрени. Подновете го при Devixa.', 'expired');
        }
        if (! in_array('updates', self::features($license), true)) {
            throw new ApiError(402, 'Обновяването на POS не е включено в абонамента.', 'feature_missing');
        }
        Db::update('installations', (int) $installation['id'], ['ip' => $ip, 'last_seen_at' => Db::now()]);

        return [$license, $installation];
    }

    /** The Windows agent's own updates: any valid installation (fixes reach every site), not only paid updates. */
    public static function authorizeAgent(string $key, string $installId, string $agentVersion, string $ip): array
    {
        [$license, $installation] = self::resolveKey($key, $installId, $ip);
        $fields = ['ip' => $ip, 'last_seen_at' => Db::now()];
        if ($agentVersion !== '' && strlen($agentVersion) <= 32) {
            $fields['agent_version'] = $agentVersion;
        }
        Db::update('installations', (int) $installation['id'], $fields);

        return [$license, $installation];
    }
}

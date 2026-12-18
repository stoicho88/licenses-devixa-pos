<?php

declare(strict_types=1);

namespace Devixa\License;

final class Events
{
    public static function log(string $type, ?int $licenseId = null, ?int $installationId = null, array|string|null $detail = null, string $ip = ''): void
    {
        Db::insert('events', [
            'license_id' => $licenseId,
            'installation_id' => $installationId,
            'type' => $type,
            'detail' => is_array($detail) ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $detail,
            'ip' => substr($ip, 0, 64),
            'created_at' => Db::now(),
        ]);
    }

    public const LABELS = [
        'activated' => 'Активиране',
        'reactivated' => 'Повторно активиране',
        'refreshed' => 'Опресняване на ключа',
        'deactivated' => 'Освободено от POS',
        'released' => 'Освободено от админ',
        'refused' => 'Отказ',
        'update_check' => 'Проверка за обновяване',
        'update_download' => 'Сваляне на обновяване',
        'release_uploaded' => 'Качена версия (publish-release.sh)',
        'created' => 'Създаден',
        'edited' => 'Редактиран',
        'extended' => 'Удължен',
        'revoked' => 'Спрян',
        'restored' => 'Възстановен',
        'code_regenerated' => 'Нов код за активиране',
        'offline_key' => 'Офлайн ключ',
    ];
}

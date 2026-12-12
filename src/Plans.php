<?php

declare(strict_types=1);

namespace Devixa\License;

/**
 * Features and plans. FEATURES must match App\Domain\License\License::FEATURES in restaurant-pos:
 * the POS ignores feature names it does not know, so a new feature is added there first.
 * Selling, bills, fiscal receipts and the Z report are never licensed.
 */
final class Plans
{
    public const FEATURES = [
        'table_calls' => 'Повиквания от масите (бутони и QR меню)',
        'qr_orders' => 'Поръчки от QR менюто',
        'backups' => 'Автоматични резервни копия',
        'updates' => 'Обновяване на POS от агента',
    ];

    /** plan => [label, default features, default seats]. The features of each licence can still be changed. */
    public const PLANS = [
        'standard' => ['label' => 'Стандарт', 'features' => ['table_calls', 'qr_orders', 'backups', 'updates'], 'seats' => 1],
        'calls' => ['label' => 'Само повиквания', 'features' => ['table_calls', 'updates'], 'seats' => 1],
        'partner' => ['label' => 'Партньор / демо', 'features' => ['table_calls', 'qr_orders', 'backups', 'updates'], 'seats' => 3],
        'custom' => ['label' => 'Персонализиран', 'features' => [], 'seats' => 1],
    ];

    public static function label(string $plan): string
    {
        return self::PLANS[$plan]['label'] ?? $plan;
    }

    /** @param mixed $features @return string[] only known features, in canonical order */
    public static function clean(mixed $features): array
    {
        $features = is_array($features) ? array_map('strval', $features) : [];

        return array_values(array_filter(array_keys(self::FEATURES), fn ($f) => in_array($f, $features, true)));
    }
}

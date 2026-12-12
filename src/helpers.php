<?php

declare(strict_types=1);

use Devixa\License\Http\Session;

/** HTML escape */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="'.e(Session::csrf()).'">';
}

/** "2027-01-31 23:59:59" → "31.01.2027" */
function bg_date(?string $value, bool $time = false): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $ts = strtotime($value.(str_contains($value, 'T') ? '' : ' UTC'));
    if ($ts === false) {
        return e($value);
    }
    $tz = new DateTimeZone(Devixa\License\Env::get('DISPLAY_TIMEZONE', 'Europe/Sofia'));
    $d = (new DateTimeImmutable('@'.$ts))->setTimezone($tz);

    return $d->format($time ? 'd.m.Y H:i' : 'd.m.Y');
}

function days_left(string $expiresAt): int
{
    return (int) floor((strtotime($expiresAt.' UTC') - time()) / 86400);
}

function human_size(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
}

/** Badge for a licence row: Спрян / Изтекъл / Изтича / Активен */
function license_badge(array $l): string
{
    if ($l['status'] !== 'active') {
        return '<span class="badge red">Спрян</span>';
    }
    $d = days_left($l['expires_at']);
    if ($d < 0) {
        return '<span class="badge red">Изтекъл</span>';
    }
    if ($d <= 14) {
        return '<span class="badge amber">Изтича след '.$d.' дн.</span>';
    }

    return '<span class="badge green">Активен</span>';
}

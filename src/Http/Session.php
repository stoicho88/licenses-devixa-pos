<?php

declare(strict_types=1);

namespace Devixa\License\Http;

/** Admin session: PHP sessions on the web, a plain array in tests. */
final class Session
{
    public static ?array $fake = null;

    public static function start(): void
    {
        if (self::$fake !== null || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('dvx_license');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => ! empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    private static function &data(): array
    {
        if (self::$fake !== null) {
            return self::$fake;
        }
        self::start();

        return $_SESSION;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::data()[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $d = &self::data();
        $d[$key] = $value;
    }

    public static function forget(string $key): void
    {
        $d = &self::data();
        unset($d[$key]);
    }

    public static function regenerate(): void
    {
        if (self::$fake === null && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $d = &self::data();
        $d = [];
        if (self::$fake === null && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function csrf(): string
    {
        $t = self::get('_csrf');
        if (! is_string($t)) {
            $t = bin2hex(random_bytes(32));
            self::put('_csrf', $t);
        }

        return $t;
    }

    public static function flash(?string $message = null, string $type = 'ok'): ?array
    {
        if ($message !== null) {
            self::put('_flash', ['message' => $message, 'type' => $type]);

            return null;
        }
        $f = self::get('_flash');
        self::forget('_flash');

        return is_array($f) ? $f : null;
    }
}

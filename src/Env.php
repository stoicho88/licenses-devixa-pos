<?php

declare(strict_types=1);

namespace Devixa\License;

/** Reads .env (KEY=value, # comments, optional quotes). Real environment variables win. */
final class Env
{
    private static array $values = [];

    public static function load(string $file): void
    {
        self::$values = [];
        if (! is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            self::$values[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }

        return (self::$values[$key] ?? '') !== '' ? self::$values[$key] : $default;
    }

    public static function set(string $key, string $value): void
    {
        self::$values[$key] = $value;
    }

    /** Writes or replaces KEY=value in the .env file (used by bin/console keygen). */
    public static function write(string $file, string $key, string $value): void
    {
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        $line = $key.'='.$value;
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
        $text = preg_match($pattern, $text) ? preg_replace($pattern, $line, $text) : rtrim($text)."\n".$line."\n";
        file_put_contents($file, ltrim($text));
        self::set($key, $value);
    }
}

<?php

declare(strict_types=1);

namespace Devixa\License;

/** Fixed-window limiter in the database (works on any host, no Redis). */
final class RateLimiter
{
    /** @return bool false when the limit is reached */
    public static function hit(string $bucket, int $max, int $windowSeconds): bool
    {
        $now = time();
        $window = $now - ($now % $windowSeconds);
        $bucket = substr($bucket, 0, 190);

        return Db::transaction(function () use ($bucket, $window, $max) {
            $row = Db::one('SELECT window_start, hits FROM rate_limits WHERE bucket = ?', [$bucket]);
            if ($row === null) {
                Db::run('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)', [$bucket, $window]);

                return true;
            }
            if ((int) $row['window_start'] !== $window) {
                Db::run('UPDATE rate_limits SET window_start = ?, hits = 1 WHERE bucket = ?', [$window, $bucket]);

                return true;
            }
            if ((int) $row['hits'] >= $max) {
                return false;
            }
            Db::run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);

            return true;
        });
    }

    public static function clear(string $bucket): void
    {
        Db::run('DELETE FROM rate_limits WHERE bucket = ?', [substr($bucket, 0, 190)]);
    }
}

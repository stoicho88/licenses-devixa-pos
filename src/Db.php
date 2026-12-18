<?php

declare(strict_types=1);

namespace Devixa\License;

use PDO;

/** PDO (SQLite by default, MySQL/MariaDB via DB_DSN) + tiny migration runner. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = Env::get('DB_DSN', 'sqlite:'.BASE_PATH.'/storage/license.sqlite');
            self::$pdo = new PDO($dsn, Env::get('DB_USER'), Env::get('DB_PASS'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            if (self::driver() === 'sqlite') {
                self::$pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
            }
        }

        return self::$pdo;
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }

    public static function driver(): string
    {
        return self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function all(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);

        return $st->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();

        return $v === false ? null : $v;
    }

    public static function run(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);

        return $st->rowCount();
    }

    public static function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $sql = 'INSERT INTO '.$table.' ('.implode(',', $cols).') VALUES ('.implode(',', array_map(fn ($c) => ':'.$c, $cols)).')';
        self::run($sql, $row);

        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, int $id, array $row): void
    {
        $set = implode(',', array_map(fn ($c) => $c.' = :'.$c, array_keys($row)));
        self::run('UPDATE '.$table.' SET '.$set.' WHERE id = :__id', $row + ['__id' => $id]);
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Runs migrations/*.sql not yet applied. {ID} and {TEXT} are replaced per driver. @return string[] applied */
    public static function migrate(): array
    {
        $pdo = self::pdo();
        $driver = self::driver();
        $id = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $text = $driver === 'mysql' ? 'LONGTEXT' : 'TEXT';
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, applied_at VARCHAR(32) NOT NULL)');
        $done = array_column(self::all('SELECT name FROM migrations'), 'name');
        $applied = [];
        $files = glob(BASE_PATH.'/migrations/*.sql');
        sort($files);
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            $sql = str_replace(['{ID}', '{TEXT}'], [$id, $text], (string) file_get_contents($file));
            $sql = preg_replace('/^\s*--.*$/m', '', $sql);
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                $pdo->exec($statement);
            }
            self::insert('migrations', ['name' => $name, 'applied_at' => self::now()]);
            $applied[] = $name;
        }

        return $applied;
    }

    /**
     * Без конзола (качване през файловия мениджър на хостинга): новите migrations/*.sql се прилагат при първата
     * заявка. Бърза проверка по броя файлове (storage/.migrations); само един процес мигрира (flock);
     * SQLite базата се копира в storage/backups преди това.
     */
    public static function migrateIfNeeded(): void
    {
        $files = glob(BASE_PATH.'/migrations/*.sql') ?: [];
        $marker = BASE_PATH.'/storage/.migrations';
        $want = count($files).':'.basename((string) end($files));
        if (@file_get_contents($marker) === $want) {
            return;
        }
        $lock = fopen(BASE_PATH.'/storage/.migrate.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            return;
        }
        try {
            if (@file_get_contents($marker) === $want) {
                return;
            }
            $dsn = Env::get('DB_DSN', 'sqlite:'.BASE_PATH.'/storage/license.sqlite');
            $pending = self::driver() === 'sqlite' && str_starts_with($dsn, 'sqlite:') && is_file(substr($dsn, 7));
            if ($pending) {
                $done = [];
                try {
                    $done = array_column(self::all('SELECT name FROM migrations'), 'name');
                } catch (\Throwable) {
                }
                if (array_diff(array_map('basename', $files), $done) !== []) {
                    @mkdir(BASE_PATH.'/storage/backups', 0700, true);
                    @copy(substr($dsn, 7), BASE_PATH.'/storage/backups/license-'.gmdate('Ymd-His').'-before-migrate.sqlite');
                }
            }
            self::migrate();
            @file_put_contents($marker, $want);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

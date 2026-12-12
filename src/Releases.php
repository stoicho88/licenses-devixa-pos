<?php

declare(strict_types=1);

namespace Devixa\License;

/** POS release zips (from deploy/build-release.sh in restaurant-pos), served only to paid installations. */
final class Releases
{
    public static function dir(): string
    {
        $dir = Env::get('RELEASES_DIR', BASE_PATH.'/storage/releases');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return rtrim($dir, '/');
    }

    public static function validVersion(string $version): bool
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.\-]+)?$/', $version);
    }

    public static function compare(string $a, string $b): int
    {
        return version_compare(preg_replace('/[-+].*$/', '', $a), preg_replace('/[-+].*$/', '', $b));
    }

    /** Copies (or moves an upload) into storage and records it. */
    public static function add(string $sourcePath, string $version, string $notes = '', bool $publish = false, bool $isUpload = false): int
    {
        $version = ltrim(trim($version), 'vV');
        if (! self::validVersion($version)) {
            throw new \InvalidArgumentException('Версията трябва да е като 1.2.3');
        }
        if (Db::value("SELECT 1 FROM releases WHERE product = 'pos' AND version = ?", [$version])) {
            throw new \InvalidArgumentException('Версия '.$version.' вече е качена');
        }
        $head = (string) file_get_contents($sourcePath, false, null, 0, 4);
        if ($head !== "PK\x03\x04") {
            throw new \InvalidArgumentException('Файлът не е zip архив');
        }
        $filename = 'devixa-pos-'.$version.'.zip';
        $dest = self::dir().'/'.$filename;
        $ok = $isUpload ? move_uploaded_file($sourcePath, $dest) : copy($sourcePath, $dest);
        if (! $ok && $isUpload) {
            $ok = rename($sourcePath, $dest);
        }
        if (! $ok) {
            throw new \RuntimeException('Файлът не може да се запише в '.self::dir());
        }

        return Db::insert('releases', [
            'product' => 'pos', 'version' => $version, 'filename' => $filename,
            'sha256' => hash_file('sha256', $dest), 'size' => filesize($dest), 'notes' => $notes,
            'published' => $publish ? 1 : 0, 'created_at' => Db::now(),
        ]);
    }

    public static function latest(): ?array
    {
        $rows = Db::all("SELECT * FROM releases WHERE product = 'pos' AND published = 1");
        usort($rows, fn ($a, $b) => self::compare($b['version'], $a['version']));

        return $rows[0] ?? null;
    }

    public static function find(string $version): ?array
    {
        return Db::one("SELECT * FROM releases WHERE product = 'pos' AND version = ? AND published = 1", [$version]);
    }

    public static function path(array $release): string
    {
        return self::dir().'/'.basename($release['filename']);
    }

    public static function delete(int $id): void
    {
        $r = Db::one('SELECT * FROM releases WHERE id = ?', [$id]);
        if ($r !== null) {
            @unlink(self::path($r));
            Db::run('DELETE FROM releases WHERE id = ?', [$id]);
        }
    }
}

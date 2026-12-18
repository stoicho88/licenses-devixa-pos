<?php

declare(strict_types=1);

namespace Devixa\License;

/**
 * Releases served to the installations: the POS zip (deploy/build-release.sh in restaurant-pos, paid updates)
 * and the Windows agent installer (ErpNetFiscalAgent-Setup-*.exe, any valid installation).
 */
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

    /** runtime = средата на POS за Windows (FrankenPHP + PHP), обновява се отделно от кода, без преинсталиране */
    public const PRODUCTS = ['pos' => 'Devixa POS', 'runtime' => 'Среда на POS (PHP)', 'agent' => 'Windows агент'];

    public static function validProduct(string $product): bool
    {
        return isset(self::PRODUCTS[$product]);
    }

    /** Copies (or moves an upload) into storage and records it. */
    public static function add(string $sourcePath, string $version, string $notes = '', bool $publish = false, bool $isUpload = false,
        string $product = 'pos', bool $urgent = false): int
    {
        $version = ltrim(trim($version), 'vV');
        if (! self::validProduct($product)) {
            throw new \InvalidArgumentException('Непознат продукт: '.$product);
        }
        if (! self::validVersion($version)) {
            throw new \InvalidArgumentException('Версията трябва да е като 1.2.3');
        }
        if (Db::value('SELECT 1 FROM releases WHERE product = ? AND version = ?', [$product, $version])) {
            throw new \InvalidArgumentException('Версия '.$version.' вече е качена');
        }
        $head = (string) file_get_contents($sourcePath, false, null, 0, 4);
        if (in_array($product, ['pos', 'runtime'], true) && $head !== "PK\x03\x04") {
            throw new \InvalidArgumentException('Файлът не е zip архив');
        }
        // Съдържанието: в POS – самото издание (artisan, VERSION), не инсталаторът в zip; в средата – frankenphp.exe и php.exe
        $need = ['pos' => ['artisan', 'VERSION'], 'runtime' => ['frankenphp.exe', 'php.exe', 'DEVIXA_RUNTIME.json']][$product] ?? [];
        if ($need && class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($sourcePath) !== true) {
                throw new \InvalidArgumentException('Zip архивът не може да се отвори');
            }
            $missing = array_values(array_filter($need, fn ($f) => $zip->locateName($f) === false));
            $hasExe = false;
            for ($i = 0; $i < min($zip->numFiles, 50); $i++) {
                $hasExe = $hasExe || preg_match('/(DevixaPOS|ErpNetFiscalAgent)-Setup.*\.exe$/i', (string) $zip->getNameIndex($i));
            }
            $zip->close();
            if ($missing) {
                throw new \InvalidArgumentException('Архивът не е '.($product === 'pos' ? 'издание на Devixa POS' : 'среда на POS')
                    .' (липсва '.implode(', ', $missing).')'.($hasExe ? ' – това е инсталаторът в zip; качете dist/pos-release/devixa-pos-*.zip' : '').'.');
            }
        }
        if ($product === 'agent' && substr($head, 0, 2) !== 'MZ') {
            throw new \InvalidArgumentException('Файлът не е Windows инсталатор (.exe)');
        }
        $filename = match ($product) {
            'pos' => 'devixa-pos-'.$version.'.zip',
            'runtime' => 'devixa-runtime-'.$version.'.zip',
            default => 'ErpNetFiscalAgent-Setup-'.$version.'.exe',
        };
        $dest = self::dir().'/'.$filename;
        $ok = $isUpload ? move_uploaded_file($sourcePath, $dest) : copy($sourcePath, $dest);
        if (! $ok && $isUpload) {
            $ok = rename($sourcePath, $dest);
        }
        if (! $ok) {
            throw new \RuntimeException('Файлът не може да се запише в '.self::dir());
        }

        return Db::insert('releases', [
            'product' => $product, 'version' => $version, 'filename' => $filename,
            'sha256' => hash_file('sha256', $dest), 'size' => filesize($dest), 'notes' => $notes,
            'published' => $publish ? 1 : 0, 'urgent' => $urgent ? 1 : 0, 'created_at' => Db::now(),
        ]);
    }

    public static function latest(string $product = 'pos'): ?array
    {
        $rows = Db::all('SELECT * FROM releases WHERE product = ? AND published = 1', [$product]);
        usort($rows, fn ($a, $b) => self::compare($b['version'], $a['version']));

        return $rows[0] ?? null;
    }

    public static function find(string $version, string $product = 'pos'): ?array
    {
        return Db::one('SELECT * FROM releases WHERE product = ? AND version = ? AND published = 1', [$product, $version]);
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

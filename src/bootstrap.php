<?php

declare(strict_types=1);

/*
 * Devixa License Server – bootstrap: autoload, .env, UTC, errors.
 * No Composer: classes in src/ are loaded by namespace Devixa\License\… → src/….
 */

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    $prefix = 'Devixa\\License\\';
    if (str_starts_with($class, $prefix)) {
        $file = BASE_PATH.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require BASE_PATH.'/src/helpers.php';

date_default_timezone_set('UTC');

Devixa\License\Env::load(getenv('LICENSE_ENV_FILE') ?: BASE_PATH.'/.env');

if (! extension_loaded('sodium') || ! extension_loaded('pdo')) {
    http_response_code(500);
    exit("PHP extensions sodium and pdo are required.\n");
}

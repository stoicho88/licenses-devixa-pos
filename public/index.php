<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/bootstrap.php';

// php -S: serve the CSS directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

// Нови миграции след качване на кода без конзола (cPanel/файлов мениджър) – само веднъж
Devixa\License\Db::migrateIfNeeded();

(new Devixa\License\App())->handle(Devixa\License\Http\Request::fromGlobals())->send();

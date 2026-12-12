<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/bootstrap.php';

// php -S: serve the CSS directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

(new Devixa\License\App())->handle(Devixa\License\Http\Request::fromGlobals())->send();

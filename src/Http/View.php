<?php

declare(strict_types=1);

namespace Devixa\License\Http;

final class View
{
    public static function render(string $name, array $vars = [], ?string $layout = 'layout'): string
    {
        $content = self::capture($name, $vars);
        if ($layout === null) {
            return $content;
        }

        return self::capture($layout, $vars + ['content' => $content]);
    }

    private static function capture(string $__name, array $__vars): string
    {
        extract($__vars, EXTR_SKIP);
        ob_start();
        try {
            require BASE_PATH.'/views/'.$__name.'.php';
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}

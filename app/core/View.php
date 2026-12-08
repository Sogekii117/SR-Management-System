<?php

namespace App\Core;

/**
 * Plain-PHP view renderer.
 *
 * Template names use "module/view", e.g. "orders/index" -> modules/orders/views/index.php
 * Shared templates such as "layouts/app" resolve to app/views/layouts/app.php.
 */
class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        $content = self::capture($template, $data);
        if ($layout !== null) {
            $data['content'] = $content;
            echo self::capture($layout, $data);
        } else {
            echo $content;
        }
    }

    private static function capture(string $template, array $data): string
    {
        $file = self::resolve($template);
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$template} ({$file})");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    private static function resolve(string $template): string
    {
        $parts = explode('/', $template);
        $first = $parts[0];
        if (is_dir(BASE_PATH . '/modules/' . $first)) {
            $view = array_slice($parts, 1);
            return BASE_PATH . '/modules/' . $first . '/views/' . implode('/', $view) . '.php';
        }
        return BASE_PATH . '/app/views/' . $template . '.php';
    }
}

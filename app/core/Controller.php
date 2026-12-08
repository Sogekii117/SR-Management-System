<?php

namespace App\Core;

/**
 * Base controller with shared helpers for views, redirects, input and JSON.
 */
abstract class Controller
{
    protected function view(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        View::render($template, $data, $layout);
    }

    protected function redirect(string $route = 'dashboard', array $params = []): never
    {
        header('Location: ' . url($route, $params));
        exit;
    }

    protected function input(string $key, ?string $default = null): string
    {
        return trim((string) ($_POST[$key] ?? $default));
    }

    protected function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    protected function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    protected function json(mixed $data): never
    {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}

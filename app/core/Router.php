<?php

namespace App\Core;

/**
 * Dispatches ?r=module/action to a controller method.
 * All POST requests require a valid CSRF token.
 * All routes except the auth entry points require a logged-in user.
 */
class Router
{
    /** @param array<string, string> $routes */
    public function __construct(private array $routes)
    {
    }

    public function dispatch(): void
    {
        $route = trim((string) ($_GET['r'] ?? 'dashboard'), '/');

        $publicRoutes = ['auth/login', 'auth/authenticate', 'auth/setup', 'auth/setup-store'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(419);
            View::render('errors/419', [], 'layouts/auth');
            return;
        }

        if (!Auth::check() && !in_array($route, $publicRoutes, true)) {
            Flash::set('warning', 'Please log in to continue.');
            header('Location: ' . url('auth/login'));
            exit;
        }

        if (!isset($this->routes[$route])) {
            http_response_code(404);
            View::render('errors/404', [], 'layouts/auth');
            return;
        }

        if (!in_array($route, $publicRoutes, true) && !Auth::can($route)) {
            http_response_code(403);
            View::render('errors/403', [], 'layouts/auth');
            return;
        }

        $handler = $this->routes[$route];
        if (!str_contains($handler, '@')) {
            http_response_code(500);
            View::render('errors/500', [], 'layouts/auth');
            return;
        }

        [$class, $method] = explode('@', $handler, 2);
        if (!class_exists($class) || !method_exists($class, $method)) {
            http_response_code(500);
            View::render('errors/500', [], 'layouts/auth');
            return;
        }

        (new $class())->{$method}();
    }
}

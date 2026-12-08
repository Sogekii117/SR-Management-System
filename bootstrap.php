<?php
/**
 * Application bootstrap. Defines paths, registers the autoloader,
 * loads configuration and starts the session.
 */
declare(strict_types=1);

define('BASE_PATH', __DIR__);
define('APP_START', microtime(true));

// ---- Autoloader (PSR-4 style, no Composer required) ----
spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'App\\Core\\'       => BASE_PATH . '/app/core/',
        'App\\Models\\'     => BASE_PATH . '/app/models/',
        'App\\Services\\'   => BASE_PATH . '/app/services/',
        'App\\Middleware\\' => BASE_PATH . '/app/middleware/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . substr($class, strlen($prefix)) . '.php';
            if (is_file($file)) { require $file; }
            return;
        }
    }
    // Module controllers: Modules\MoneyAllocation\Controllers\AllocationController
    if (preg_match('/^Modules\\\\([A-Za-z]+)\\\\Controllers\\\\([A-Za-z0-9]+)$/', $class, $m)) {
        $moduleDir = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $m[1]));
        $file = BASE_PATH . '/modules/' . $moduleDir . '/controllers/' . $m[2] . '.php';
        if (is_file($file)) { require $file; }
    }
});

// ---- Configuration ----
\App\Core\Config::load('app', require BASE_PATH . '/app/config/config.php');
\App\Core\Config::load('database', require BASE_PATH . '/app/config/database.php');

date_default_timezone_set(\App\Core\Config::get('app.timezone', 'Asia/Manila'));

// ---- Error handling ----
$debug = (bool) \App\Core\Config::get('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');

set_exception_handler(static function (\Throwable $e) use ($debug): void {
    error_log((string) $e);
    http_response_code(500);
    if ($debug) {
        echo '<h1>Application error</h1><pre>' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        echo '<h1>Something went wrong</h1><p>Please try again later.</p>';
    }
});

// ---- Helpers ----
require BASE_PATH . '/app/helpers/functions.php';

// ---- Web root detection (works from any XAMPP subfolder) ----
if (PHP_SAPI !== 'cli') {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $base = rtrim(dirname($script), '/');
    define('BASE_URL', $base === '/' ? '' : $base);
} else {
    define('BASE_URL', '');
}

// ---- Session ----
if (PHP_SAPI !== 'cli') {
    \App\Core\Session::start();
}

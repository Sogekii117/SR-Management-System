<?php
/**
 * Front controller. Every request enters here.
 * Routing uses ?r=module/action (works from any subfolder without rewrite rules).
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$router = new \App\Core\Router(require __DIR__ . '/app/config/routes.php');
$router->dispatch();

<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Models\Setting;

$user = Auth::user();
$route = trim((string) ($_GET['r'] ?? 'dashboard'), '/');
$section = explode('/', $route)[0];
$businessName = Setting::get('business_name', config('app.business_name')) ?: 'SR Prints';

$navItems = array_values(array_filter([
    ['label' => 'Overview',   'route' => 'dashboard', 'sections' => ['dashboard']],
    ['label' => 'Orders',     'route' => 'orders',    'sections' => ['orders', 'customers', 'products']],
    ['label' => 'Production', 'route' => 'production','sections' => ['production']],
    ['label' => 'Materials',  'route' => 'materials', 'sections' => ['materials', 'purchasing', 'suppliers']],
    ['label' => 'Money',      'route' => 'finance',   'sections' => ['finance', 'money_allocation', 'debts', 'ownership']],
    ['label' => 'Reports',    'route' => 'reports',   'sections' => ['reports']],
    ['label' => 'Settings',   'route' => 'settings',  'sections' => ['settings']],
], static fn (array $item): bool => Auth::can($item['route'])));

$pageTitle = $pageTitle ?? 'Overview';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e($businessName) ?></title>
    <link rel="stylesheet" href="<?= asset('css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<div class="sr-shell">
    <aside class="sr-sidebar">
        <div class="sr-brand">
            <?= e($businessName) ?>
            <small>Management System</small>
        </div>
        <nav class="sr-nav">
            <?php foreach ($navItems as $item): ?>
                <?php $active = in_array($section, $item['sections'], true); ?>
                <a href="<?= url($item['route']) ?>" class="<?= $active ? 'active' : '' ?>">
                    <?= e($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sr-sidebar-footer">
            Signed in as<br><strong><?= e($user['name'] ?? '') ?></strong>
        </div>
    </aside>

    <div class="sr-main">
        <header class="sr-topbar">
            <div>
                <h1 class="page-title"><?= e($pageTitle) ?></h1>
                <?php if (!empty($pageSubtitle)): ?>
                    <div class="page-subtitle"><?= e($pageSubtitle) ?></div>
                <?php endif; ?>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="text-muted d-none d-sm-inline"><?= e($user['name'] ?? '') ?></span>
                <form method="post" action="<?= url('auth/logout') ?>" class="m-0">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Log out</button>
                </form>
            </div>
        </header>

        <main class="sr-content">
            <?php require BASE_PATH . '/app/views/partials/flash.php'; ?>
            <?php if (!empty($subnav)): ?>
                <?php require BASE_PATH . '/app/views/partials/subnav.php'; ?>
            <?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>

<?php require BASE_PATH . '/app/views/partials/confirm-modal.php'; ?>

<script src="<?= asset('js/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>

<?php
use App\Models\Setting;
$businessName = Setting::get('business_name', config('app.business_name')) ?: 'SR Prints';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'SR Prints') ?> · <?= e($businessName) ?></title>
    <link rel="stylesheet" href="<?= asset('css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<div class="sr-auth-wrap">
    <div class="sr-auth-card">
        <div class="text-center mb-4">
            <div class="sr-auth-brand fs-4"><?= e($businessName) ?></div>
            <div class="text-muted small">Management System</div>
        </div>
        <?php require BASE_PATH . '/app/views/partials/flash.php'; ?>
        <?= $content ?>
    </div>
</div>
<script src="<?= asset('js/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>

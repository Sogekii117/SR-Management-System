<?php
$reports = [
    ['label' => 'Sales summary', 'route' => 'reports/sales', 'hint' => 'Orders, collected and outstanding'],
    ['label' => 'Order summary', 'route' => 'reports/orders', 'hint' => 'Orders by status'],
    ['label' => 'Production summary', 'route' => 'reports/production', 'hint' => 'Production jobs and status'],
    ['label' => 'Material stock', 'route' => 'reports/stock', 'hint' => 'On hand, reserved, low stock'],
    ['label' => 'Income and expenses', 'route' => 'reports/income-expenses', 'hint' => 'Money in and out'],
    ['label' => 'Outstanding debts', 'route' => 'reports/debts', 'hint' => 'Open and overdue debts'],
];
?>
<div class="row g-3">
    <?php foreach ($reports as $report): ?>
        <div class="col-md-6 col-xl-4">
            <a href="<?= url($report['route']) ?>" class="text-decoration-none">
                <div class="stat-card h-100">
                    <div class="stat-value" style="font-size:1.1rem"><?= e($report['label']) ?></div>
                    <div class="stat-hint mt-1"><?= e($report['hint']) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<div class="form-text mt-3">Advanced charts and financial analysis will be added in later phases. Chart.js is already bundled locally for that work.</div>

<?php
use App\Services\FinanceService;

$receivable = (float) $unpaid['amount'] + (float) $partial['amount'];
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Active orders</div>
            <div class="stat-value"><?= (int) $activeOrders ?></div>
            <div class="stat-hint">Open or in progress</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Awaiting production</div>
            <div class="stat-value"><?= (int) $awaitingProduction ?></div>
            <div class="stat-hint">Jobs not started</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">In production</div>
            <div class="stat-value"><?= (int) $inProduction ?></div>
            <div class="stat-hint">Jobs in progress</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Unpaid balance</div>
            <div class="stat-value"><?= money($receivable) ?></div>
            <div class="stat-hint"><?= (int) $unpaid['cnt'] ?> unpaid · <?= (int) $partial['cnt'] ?> partial</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent orders</span>
                <a href="<?= url('orders') ?>" class="small">All orders</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Order</th><th>Customer</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($recentOrders)): ?>
                        <tr><td colspan="4" class="text-muted text-center py-4">No orders yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($recentOrders as $order): ?>
                        <tr>
                            <td>
                                <a href="<?= url('orders/view', ['id' => $order['id']]) ?>"><?= e($order['order_number']) ?></a>
                                <?php if (!empty($order['order_name'])): ?><div class="small text-muted"><?= e($order['order_name']) ?></div><?php endif; ?>
                            </td>
                            <td><?= e($order['customer_name'] ?? 'Walk-in') ?></td>
                            <td class="text-end amount"><?= money($order['total_amount']) ?></td>
                            <td>
                                <span class="badge bg-<?= badge_class(payment_status($order)) ?>"><?= e(status_label(payment_status($order))) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Material alerts</span>
                <a href="<?= url('materials') ?>" class="small">Materials</a>
            </div>
            <div class="card-body">
                <?php if (empty($lowStock)): ?>
                    <p class="text-muted mb-0 small">All materials are above their minimum stock level.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($lowStock as $material): ?>
                            <li class="d-flex justify-content-between border-bottom py-1">
                                <span><?= e($material['name']) ?></span>
                                <span class="text-danger small">
                                    <?= qty($material['on_hand']) ?> / min <?= qty($material['min_stock']) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent money activity</span>
                <a href="<?= url('finance/transactions') ?>" class="small">View all</a>
            </div>
            <div class="card-body">
                <?php if (empty($recentTransactions)): ?>
                    <p class="text-muted mb-0 small">No financial activity yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($recentTransactions as $tx): ?>
                            <?php $inflow = in_array($tx['transaction_type'], FinanceService::INFLOW_TYPES, true); ?>
                            <li class="d-flex justify-content-between border-bottom py-1">
                                <span class="small">
                                    <?= e(status_label($tx['transaction_type'])) ?>
                                    <span class="text-muted d-block"><?= e($tx['account_name']) ?></span>
                                </span>
                                <span class="amount <?= $inflow ? 'amount-pos' : 'amount-neg' ?>">
                                    <?= $inflow ? '+' : '−' ?><?= money($tx['amount'], false) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

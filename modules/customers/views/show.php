<?php
use App\Core\Csrf;
?>
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Orders</div>
            <div class="stat-value"><?= (int) $stats['order_count'] ?></div>
            <div class="stat-hint"><?= (int) $stats['cancelled_count'] ?> cancelled</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Total purchases</div>
            <div class="stat-value"><?= money($stats['total_purchase']) ?></div>
            <div class="stat-hint">Non-cancelled orders</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Outstanding balance</div>
            <div class="stat-value"><?= money($stats['outstanding']) ?></div>
            <div class="stat-hint">Unpaid on non-cancelled orders</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Last updated</div>
            <div class="stat-value" style="font-size:1.05rem"><?= e(human_date($customer['updated_at'] ?? $customer['created_at'])) ?></div>
            <div class="stat-hint">Created <?= e(human_date($customer['created_at'])) ?></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Customer details</span>
                <span class="badge bg-<?= $customer['is_active'] ? 'success' : 'secondary' ?>"><?= $customer['is_active'] ? 'Active' : 'Archived' ?></span>
            </div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="small text-muted">Name</dt><dd><?= e($customer['name']) ?></dd>
                    <dt class="small text-muted">Contact</dt><dd><?= e($customer['contact_number'] ?? '—') ?></dd>
                    <dt class="small text-muted">Email</dt><dd><?= e($customer['email'] ?? '—') ?></dd>
                    <dt class="small text-muted">Address</dt><dd><?= e($customer['address'] ?? '—') ?></dd>
                    <dt class="small text-muted">Notes</dt><dd><?= nl2br(e($customer['notes'] ?? '—')) ?></dd>
                </dl>
                <div class="d-flex gap-2 mt-3">
                    <a href="<?= url('customers/edit', ['id' => $customer['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                    <form method="post" action="<?= url('customers/archive') ?>" class="d-inline">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= (int) $customer['id'] ?>">
                        <button class="btn btn-sm btn-outline-<?= $customer['is_active'] ? 'danger' : 'success' ?>">
                            <?= $customer['is_active'] ? 'Archive' : 'Restore' ?>
                        </button>
                    </form>
                </div>
                <div class="form-text mt-2">Customers with order or payment history are archived, never deleted.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <span>Order history</span>
                <a href="<?= url('orders/create', ['customer_id' => (int) $customer['id']]) ?>" class="small">New order</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead><tr><th>Order</th><th>Date</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Balance</th></tr></thead>
                    <tbody>
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No orders for this customer.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>
                                <a href="<?= url('orders/view', ['id' => $order['id']]) ?>"><?= e($order['order_number']) ?></a>
                                <?php if (!empty($order['order_name'])): ?><div class="small text-muted"><?= e($order['order_name']) ?></div><?php endif; ?>
                            </td>
                            <td><?= e(human_date($order['order_date'])) ?></td>
                            <td><span class="badge bg-<?= badge_class($order['status']) ?>"><?= e(status_label($order['status'])) ?></span></td>
                            <td class="text-end amount"><?= money($order['total_amount']) ?></td>
                            <td class="text-end amount <?= balance_of($order) > 0 ? 'amount-neg' : '' ?>"><?= money(balance_of($order)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

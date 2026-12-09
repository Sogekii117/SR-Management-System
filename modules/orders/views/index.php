<?php
$isOverdue = static function (array $order): bool {
    return !empty($order['due_date'])
        && $order['due_date'] < today()
        && (float) $order['amount_paid'] < (float) $order['total_amount']
        && !in_array($order['status'], ['cancelled', 'completed'], true);
};
?>
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Active orders</div>
            <div class="stat-value"><?= (int) $summary['active_orders'] ?></div>
            <div class="stat-hint">Of <?= (int) $summary['total_orders'] ?> total orders</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Overdue</div>
            <div class="stat-value"><?= (int) $summary['overdue_orders'] ?></div>
            <div class="stat-hint">Past due with a balance</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Outstanding balance</div>
            <div class="stat-value"><?= money($summary['receivable']) ?></div>
            <div class="stat-hint">Across non-cancelled orders</div>
        </div>
    </div>
    <div class="col-6 col-lg-3 d-flex align-items-end justify-content-lg-end">
        <a href="<?= url('orders/create') ?>" class="btn btn-primary w-100">New order</a>
    </div>
</div>

<form method="get" action="<?= url('orders') ?>" class="card card-body mb-3">
    <input type="hidden" name="r" value="orders">
    <div class="row g-2 align-items-end">
        <div class="col-sm-4 col-md-3">
            <label class="form-label mb-1 small">Search</label>
            <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Order number, name or customer">
        </div>
        <div class="col-sm-4 col-md-2">
            <label class="form-label mb-1 small">Order status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(status_label($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-4 col-md-2">
            <label class="form-label mb-1 small">Payment</label>
            <select name="payment" class="form-select form-select-sm">
                <option value="">All</option>
                <option value="unpaid" <?= $payment === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                <option value="partial" <?= $payment === 'partial' ? 'selected' : '' ?>>Partially paid</option>
                <option value="paid" <?= $payment === 'paid' ? 'selected' : '' ?>>Paid</option>
            </select>
        </div>
        <div class="col-sm-4 col-md-2">
            <label class="form-label mb-1 small">Due date</label>
            <select name="due" class="form-select form-select-sm">
                <option value="">Any</option>
                <option value="overdue" <?= $due === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                <option value="week" <?= $due === 'week' ? 'selected' : '' ?>>Due this week</option>
                <option value="no_due" <?= $due === 'no_due' ? 'selected' : '' ?>>No due date</option>
            </select>
        </div>
        <div class="col-sm-4 col-md-2">
            <label class="form-label mb-1 small">Sort</label>
            <select name="sort" class="form-select form-select-sm">
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
                <option value="due" <?= $sort === 'due' ? 'selected' : '' ?>>Nearest due date</option>
            </select>
        </div>
        <div class="col-sm-4 col-md-1">
            <label class="form-label mb-1 small">Show</label>
            <select name="view" class="form-select form-select-sm">
                <option value="active" <?= $view === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="all" <?= $view === 'all' ? 'selected' : '' ?>>All</option>
            </select>
        </div>
        <div class="col-12 d-flex gap-2 mt-2">
            <button class="btn btn-sm btn-outline-secondary">Filter</button>
            <a href="<?= url('orders') ?>" class="btn btn-sm btn-link">Reset</a>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>Order</th><th>Customer</th><th>Order date</th><th>Due</th><th class="text-end">Total</th>
                <th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th><th>Payment</th><th></th>
            </tr></thead>
            <tbody>
            <?php if (empty($orders)): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No orders match.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $order): ?>
                <?php $ps = payment_status($order); $overdue = $isOverdue($order); ?>
                <tr class="<?= $order['status'] === 'cancelled' ? 'text-muted' : '' ?>">
                    <td class="fw-semibold">
                        <a href="<?= url('orders/view', ['id' => $order['id']]) ?>"><?= e($order['order_number']) ?></a>
                        <?php if (!empty($order['order_name'])): ?><div class="small text-muted fw-normal"><?= e($order['order_name']) ?></div><?php endif; ?>
                        <?php if ($overdue): ?><span class="badge bg-danger ms-1">Overdue</span><?php endif; ?>
                    </td>
                    <td><?= e($order['customer_name'] ?? 'Walk-in') ?></td>
                    <td class="text-nowrap"><?= e(human_date($order['order_date'])) ?></td>
                    <td class="text-nowrap <?= $overdue ? 'text-danger fw-semibold' : '' ?>"><?= e(human_date($order['due_date'])) ?></td>
                    <td class="text-end amount"><?= money($order['total_amount']) ?></td>
                    <td class="text-end amount"><?= money($order['amount_paid']) ?></td>
                    <td class="text-end amount <?= balance_of($order) > 0 ? 'amount-neg' : '' ?>"><?= money(balance_of($order)) ?></td>
                    <td><span class="badge bg-<?= badge_class($order['status']) ?>"><?= e(status_label($order['status'])) ?></span></td>
                    <td><span class="badge bg-<?= badge_class($ps) ?>"><?= e(status_label($ps)) ?></span></td>
                    <td class="text-end"><a href="<?= url('orders/view', ['id' => $order['id']]) ?>" class="btn btn-sm btn-outline-secondary">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

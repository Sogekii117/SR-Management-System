<?php
?>
<div class="row g-3 mb-3">
    <?php foreach ($statuses as $option): ?>
        <div class="col-6 col-lg-3">
            <a href="<?= url('production', ['status' => $option]) ?>" class="text-decoration-none">
                <div class="stat-card <?= $status === $option ? 'border-success' : '' ?>">
                    <div class="stat-label"><?= e(production_status_label($option)) ?></div>
                    <div class="stat-value"><?= (int) ($counts[$option] ?? 0) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form method="get" action="<?= url('production') ?>" class="d-flex gap-2 flex-wrap">
        <input type="hidden" name="r" value="production">
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search job, order, customer or product…" style="min-width:280px">
        <button class="btn btn-sm btn-outline-secondary">Search</button>
        <?php if ($search !== '' || $status !== ''): ?><a href="<?= url('production') ?>" class="btn btn-sm btn-link">Clear</a><?php endif; ?>
    </form>
    <div class="small text-muted">In-progress and pending jobs are listed first.</div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>Job</th><th>Order</th><th>Customer</th><th>Product</th><th class="text-end">Qty</th>
                <th>Expected</th><th>Status</th><th>Assigned</th><th></th>
            </tr></thead>
            <tbody>
            <?php if (empty($jobs)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No production jobs match.</td></tr>
            <?php endif; ?>
            <?php foreach ($jobs as $job): ?>
                <tr>
                    <td class="fw-semibold">
                        <a href="<?= url('production/view', ['id' => $job['id']]) ?>"><?= e($job['job_reference']) ?></a>
                        <?php if ($job['is_overdue']): ?><span class="badge bg-danger ms-1">Overdue</span><?php endif; ?>
                    </td>
                    <td><a href="<?= url('orders/view', ['id' => $job['order_id']]) ?>"><?= e($job['order_number']) ?></a></td>
                    <td><?= e($job['customer_name'] ?? 'Walk-in') ?></td>
                    <td>
                        <div><?= e($job['product_name']) ?></div>
                        <?php if ($job['variant_name']): ?><div class="small text-muted"><?= e($job['variant_name']) ?></div><?php endif; ?>
                    </td>
                    <td class="text-end"><?= qty($job['quantity']) ?></td>
                    <td class="text-nowrap <?= $job['is_overdue'] ? 'text-danger fw-semibold' : '' ?>">
                        <?= e(human_date($job['expected_date'])) ?>
                        <?php if ($job['order_due']): ?><div class="small text-muted">Order due <?= e(human_date($job['order_due'])) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge bg-<?= badge_class($job['status']) ?>"><?= e(production_status_label($job['status'])) ?></span></td>
                    <td class="small"><?= e($job['assigned_name'] ?? '—') ?></td>
                    <td class="text-end"><a href="<?= url('production/view', ['id' => $job['id']]) ?>" class="btn btn-sm btn-outline-secondary">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

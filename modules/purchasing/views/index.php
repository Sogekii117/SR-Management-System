<?php
$tabs = [
    ''          => 'All',
    'ordered'   => 'Ordered',
    'partial'   => 'Partially received',
    'received'  => 'Fully received',
    'draft'     => 'Draft',
    'cancelled' => 'Cancelled',
];
$cards = [
    ['key' => 'draft', 'label' => 'Draft', 'class' => 'secondary'],
    ['key' => 'ordered', 'label' => 'Ordered / awaiting', 'class' => 'warning'],
    ['key' => 'partial', 'label' => 'Partially received', 'class' => 'info'],
    ['key' => 'received', 'label' => 'Fully received', 'class' => 'success'],
    ['key' => 'cancelled', 'label' => 'Cancelled', 'class' => 'danger'],
];
?>
<div class="row g-3 mb-3">
    <?php foreach ($cards as $card): ?>
        <div class="col-6 col-md-4 col-xl">
            <a href="<?= url('purchasing', ['status' => $card['key']]) ?>" class="text-decoration-none">
                <div class="stat-card">
                    <div class="stat-label"><?= e($card['label']) ?></div>
                    <div class="stat-value"><?= (int) ($counts[$card['key']] ?? 0) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="sr-subnav mb-0">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= url('purchasing', array_filter(['status' => $key, 'q' => $search])) ?>" class="<?= $status === $key ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <a href="<?= url('purchasing/create') ?>" class="btn btn-primary btn-sm">New purchase order</a>
</div>

<form method="get" action="<?= e(BASE_URL . '/index.php') ?>" class="mb-3">
    <input type="hidden" name="r" value="purchasing">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="input-group" style="max-width:460px">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search PO number, supplier or material" value="<?= e($search) ?>">
        <button class="btn btn-outline-secondary btn-sm">Search</button>
        <?php if ($search !== ''): ?><a href="<?= url('purchasing', array_filter(['status' => $status])) ?>" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>PO #</th><th>Supplier</th><th>Ordered</th><th>Expected</th><th class="text-end">Total</th><th>Receiving</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($orders)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No purchase orders match.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $order): ?>
                <tr class="<?= $order['is_overdue'] ? 'table-danger' : '' ?>">
                    <td class="fw-semibold"><a href="<?= url('purchasing/view', ['id' => $order['id']]) ?>"><?= e($order['po_number']) ?></a></td>
                    <td><?= e($order['supplier_name'] ?? '—') ?></td>
                    <td><?= e(human_date($order['order_date'])) ?></td>
                    <td>
                        <?= e(human_date($order['expected_date'])) ?>
                        <?php if ($order['is_overdue']): ?><span class="badge bg-danger ms-1">Overdue</span><?php endif; ?>
                    </td>
                    <td class="text-end amount"><?= money($order['total_amount']) ?></td>
                    <td style="min-width:120px">
                        <div class="progress" style="height:6px">
                            <div class="progress-bar bg-success" style="width: <?= (float) $order['progress'] ?>%"></div>
                        </div>
                        <span class="small text-muted"><?= qty($order['received_qty']) ?> / <?= qty($order['ordered_qty']) ?></span>
                    </td>
                    <td><span class="badge bg-<?= badge_class($order['status']) ?>"><?= e(purchase_status_label($order['status'])) ?></span></td>
                    <td class="text-end"><a href="<?= url('purchasing/view', ['id' => $order['id']]) ?>" class="btn btn-sm btn-outline-secondary">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

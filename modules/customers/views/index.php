<?php
use App\Core\Csrf;
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form method="get" action="<?= url('customers') ?>" class="d-flex gap-2 flex-wrap">
        <input type="hidden" name="r" value="customers">
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search name, contact, email, address…" style="min-width:240px">
        <select name="status" class="form-select form-select-sm" style="width:auto">
            <option value="">All customers</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active only</option>
            <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Archived only</option>
        </select>
        <button class="btn btn-sm btn-outline-secondary">Search</button>
        <?php if ($search !== '' || $status !== ''): ?><a href="<?= url('customers') ?>" class="btn btn-sm btn-link">Clear</a><?php endif; ?>
    </form>
    <a href="<?= url('customers/create') ?>" class="btn btn-primary btn-sm">New customer</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Name</th><th>Contact</th><th class="text-end">Orders</th>
                    <th class="text-end">Purchases</th><th class="text-end">Outstanding</th>
                    <th>Status</th><th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($customers)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No customers found.</td></tr>
            <?php endif; ?>
            <?php foreach ($customers as $customer): ?>
                <tr>
                    <td>
                        <a href="<?= url('customers/view', ['id' => $customer['id']]) ?>" class="fw-semibold"><?= e($customer['name']) ?></a>
                        <?php if ($customer['email']): ?><div class="small text-muted"><?= e($customer['email']) ?></div><?php endif; ?>
                        <?php if ($customer['address']): ?><div class="small text-muted text-truncate" style="max-width:260px"><?= e($customer['address']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($customer['contact_number'] ?? '—') ?></td>
                    <td class="text-end"><?= (int) $customer['order_count'] ?></td>
                    <td class="text-end amount"><?= money($customer['total_purchase']) ?></td>
                    <td class="text-end amount <?= (float) $customer['outstanding'] > 0 ? 'amount-neg' : '' ?>"><?= money($customer['outstanding']) ?></td>
                    <td>
                        <span class="badge bg-<?= $customer['is_active'] ? 'success' : 'secondary' ?>">
                            <?= $customer['is_active'] ? 'Active' : 'Archived' ?>
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= url('customers/view', ['id' => $customer['id']]) ?>" class="btn btn-sm btn-outline-secondary">View</a>
                        <a href="<?= url('customers/edit', ['id' => $customer['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="post" action="<?= url('customers/archive') ?>" class="d-inline">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $customer['id'] ?>">
                            <button class="btn btn-sm btn-outline-<?= $customer['is_active'] ? 'danger' : 'success' ?>">
                                <?= $customer['is_active'] ? 'Archive' : 'Restore' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

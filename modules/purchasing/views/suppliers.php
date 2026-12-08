<?php
use App\Core\Csrf;
$tabs = ['active' => 'Active (' . (int) ($counts['active'] ?? 0) . ')', 'archived' => 'Archived (' . (int) ($counts['archived'] ?? 0) . ')', 'all' => 'All'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="sr-subnav mb-0">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= url('suppliers', array_filter(['status' => $key, 'q' => $search])) ?>" class="<?= $status === $key ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <a href="<?= url('suppliers/create') ?>" class="btn btn-primary btn-sm">New supplier</a>
</div>

<form method="get" action="<?= e(BASE_URL . '/index.php') ?>" class="mb-3">
    <input type="hidden" name="r" value="suppliers">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="input-group" style="max-width:420px">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name, contact, phone or email" value="<?= e($search) ?>">
        <button class="btn btn-outline-secondary btn-sm">Search</button>
        <?php if ($search !== ''): ?><a href="<?= url('suppliers', ['status' => $status]) ?>" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Name</th><th>Contact</th><th>Phone</th><th>Email</th><th>Online shops</th><th class="text-end">POs</th><th class="text-end">Open</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($suppliers)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No suppliers found.</td></tr>
            <?php endif; ?>
            <?php foreach ($suppliers as $supplier): ?>
                <?php $hasLinks = $supplier['shopee_url'] || $supplier['tiktok_url'] || $supplier['website_url']; ?>
                <tr>
                    <td class="fw-semibold"><a href="<?= url('suppliers/view', ['id' => $supplier['id']]) ?>"><?= e($supplier['name']) ?></a></td>
                    <td><?= e($supplier['contact_person'] ?? '—') ?></td>
                    <td><?= e($supplier['phone'] ?? '—') ?></td>
                    <td><?= e($supplier['email'] ?? '—') ?></td>
                    <td class="text-nowrap">
                        <?php if ($supplier['shopee_url']): ?><a href="<?= e($supplier['shopee_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">Shopee</a><?php endif; ?>
                        <?php if ($supplier['tiktok_url']): ?><a href="<?= e($supplier['tiktok_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">TikTok</a><?php endif; ?>
                        <?php if ($supplier['website_url']): ?><a href="<?= e($supplier['website_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">Website</a><?php endif; ?>
                        <?php if (!$hasLinks): ?><span class="text-muted">—</span><?php endif; ?>
                    </td>
                    <td class="text-end"><?= (int) $supplier['po_count'] ?></td>
                    <td class="text-end"><?= (int) $supplier['open_count'] ?></td>
                    <td><span class="badge bg-<?= $supplier['is_active'] ? 'success' : 'secondary' ?>"><?= $supplier['is_active'] ? 'Active' : 'Archived' ?></span></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= url('suppliers/view', ['id' => $supplier['id']]) ?>" class="btn btn-sm btn-outline-secondary">View</a>
                        <a href="<?= url('suppliers/edit', ['id' => $supplier['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

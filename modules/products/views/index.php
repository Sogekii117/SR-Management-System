<?php
use App\Core\Csrf;
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form method="get" action="<?= url('products') ?>" class="d-flex gap-2 flex-wrap">
        <input type="hidden" name="r" value="products">
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search name or code…" style="min-width:220px">
        <select name="category_id" class="form-select form-select-sm" style="width:auto">
            <option value="0">All categories</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int) $category['id'] ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="form-select form-select-sm" style="width:auto">
            <option value="">All statuses</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
        <button class="btn btn-sm btn-outline-secondary">Filter</button>
        <?php if ($search !== '' || $categoryId || $status !== ''): ?><a href="<?= url('products') ?>" class="btn btn-sm btn-link">Clear</a><?php endif; ?>
    </form>
    <a href="<?= url('products/create') ?>" class="btn btn-primary btn-sm">New product</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Product</th><th>Category</th><th>Pricing</th><th class="text-end">Base price</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php if (empty($products)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No products match.</td></tr>
            <?php endif; ?>
            <?php foreach ($products as $product): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><a href="<?= url('products/view', ['id' => $product['id']]) ?>"><?= e($product['name']) ?></a></div>
                        <?php if ($product['product_code']): ?><div class="small text-muted">Code: <?= e($product['product_code']) ?></div><?php endif; ?>
                        <?php if ($product['description']): ?><div class="small text-muted text-truncate" style="max-width:280px"><?= e($product['description']) ?></div><?php endif; ?>
                        <div class="small text-muted"><?= (int) $product['variant_count'] ?> variant(s)</div>
                    </td>
                    <td><?= e($product['category_name'] ?? '—') ?></td>
                    <td><?= e(status_label($product['pricing_method'])) ?></td>
                    <td class="text-end amount"><?= money($product['base_price']) ?></td>
                    <td><span class="badge bg-<?= $product['is_active'] ? 'success' : 'secondary' ?>"><?= $product['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= url('products/view', ['id' => $product['id']]) ?>" class="btn btn-sm btn-outline-secondary">View</a>
                        <a href="<?= url('products/edit', ['id' => $product['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="post" action="<?= url('products/toggle') ?>" class="d-inline">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                            <button class="btn btn-sm btn-outline-<?= $product['is_active'] ? 'danger' : 'success' ?>"><?= $product['is_active'] ? 'Archive' : 'Restore' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
use App\Core\Csrf;
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form method="get" action="<?= url('materials') ?>" class="d-flex gap-2 flex-wrap">
        <input type="hidden" name="r" value="materials">
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search materials…" style="min-width:220px">
        <select name="flag" class="form-select form-select-sm" style="width:auto">
            <option value="">All stock states</option>
            <option value="low" <?= $flag === 'low' ? 'selected' : '' ?>>Low stock</option>
            <option value="out" <?= $flag === 'out' ? 'selected' : '' ?>>Out of stock</option>
            <option value="short" <?= $flag === 'short' ? 'selected' : '' ?>>Short for orders</option>
        </select>
        <button class="btn btn-sm btn-outline-secondary">Filter</button>
        <?php if ($search !== '' || $flag !== ''): ?><a href="<?= url('materials') ?>" class="btn btn-sm btn-link">Clear</a><?php endif; ?>
    </form>
    <a href="<?= url('materials/create') ?>" class="btn btn-primary btn-sm">New material</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>Material</th><th>Category</th><th>Unit</th>
                <th class="text-end">Physical stock</th><th class="text-end">Reserved</th><th class="text-end">Available</th>
                <th class="text-end">Issued</th><th class="text-end">On order</th>
                <th class="text-end">Min</th><th class="text-end">Cost/unit</th><th>Status</th><th class="text-end">Actions</th>
            </tr></thead>
            <tbody>
            <?php if (empty($materials)): ?>
                <tr><td colspan="12" class="text-center text-muted py-4">No materials match.</td></tr>
            <?php endif; ?>
            <?php foreach ($materials as $material): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($material['name']) ?></div>
                        <?php if ($material['is_out']): ?><span class="badge bg-danger">Out of stock</span>
                        <?php elseif ($material['is_low']): ?><span class="badge bg-warning text-dark">Low stock</span><?php endif; ?>
                        <?php if ($material['is_short']): ?><span class="badge bg-danger">Short <?= qty($material['shortage']) ?></span><?php endif; ?>
                        <?php if ($material['incoming_missing']): ?><span class="badge bg-secondary">On order (no conversion)</span><?php endif; ?>
                    </td>
                    <td><?= e($material['category_name'] ?? '—') ?></td>
                    <td><?= e($material['unit_abbr'] ?? '') ?></td>
                    <td class="text-end"><?= qty($material['physical']) ?></td>
                    <td class="text-end text-muted"><?= qty($material['reserved']) ?></td>
                    <td class="text-end <?= $material['available'] < 0 ? 'text-danger fw-semibold' : '' ?>"><?= qty($material['available']) ?></td>
                    <td class="text-end text-muted"><?= qty($material['issued']) ?></td>
                    <td class="text-end text-muted"><?= qty($material['incoming']) ?></td>
                    <td class="text-end text-muted"><?= qty($material['min_stock']) ?></td>
                    <td class="text-end amount"><?= money($material['cost_per_unit']) ?></td>
                    <td><span class="badge bg-<?= $material['is_active'] ? 'success' : 'secondary' ?>"><?= $material['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= url('materials/ledger', ['id' => $material['id']]) ?>" class="btn btn-sm btn-outline-secondary">Ledger</a>
                        <a href="<?= url('materials/edit', ['id' => $material['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="post" action="<?= url('materials/toggle') ?>" class="d-inline">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $material['id'] ?>">
                            <button class="btn btn-sm btn-outline-<?= $material['is_active'] ? 'danger' : 'success' ?>"><?= $material['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                        </form>
                        <?php if (!$material['is_active']): ?>
                            <form method="post" action="<?= url('materials/delete') ?>" class="d-inline"
                                  data-confirm="Delete material “<?= e($material['name']) ?>” permanently? This cannot be undone.">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $material['id'] ?>">
                                <button class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="form-text mt-2">
    Physical stock comes from recorded movements. Reserved reduces available but not physical stock.
    Issued is material already given to production and not yet reconciled. On order is the outstanding quantity on open purchase orders.
</div>

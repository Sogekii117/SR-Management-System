<?php
use App\Core\Csrf;

$scopeParams = ['product_id' => $product['id'], 'variant_id' => $variant['id'] ?? null];
?>
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <div class="text-muted small">
            <a href="<?= url('products/view', ['id' => $product['id']]) ?>"><?= e($product['name']) ?></a>
            <?= $variant ? ' / ' . e($variant['name']) : ' / default' ?>
        </div>
        <h2 class="fs-5 fw-semibold mb-0">Required materials</h2>
    </div>
    <a href="<?= url('products/view', ['id' => $product['id']]) ?>" class="btn btn-sm btn-outline-secondary">Back to product</a>
</div>

<?php if (!empty($materialSummary['missing_conversion']) || !empty($materialSummary['missing_cost'])): ?>
    <div class="alert alert-warning py-2 small">
        <?php if (!empty($materialSummary['missing_conversion'])): ?>
            <div><strong>Missing unit conversion:</strong> <?= e(implode(', ', $materialSummary['missing_conversion'])) ?>.
                Add it in <a href="<?= url('settings/conversions') ?>">Settings → Unit conversions</a>.</div>
        <?php endif; ?>
        <?php if (!empty($materialSummary['missing_cost'])): ?>
            <div><strong>No recorded material cost:</strong> <?= e(implode(', ', $materialSummary['missing_cost'])) ?>.
                Update the material cost; it is not treated as free.</div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Material usage per unit</span>
                <span class="small text-muted">Estimated material cost: <strong><?= money($materialSummary['material_cost']) ?></strong></span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Material</th><th class="text-end">Qty / unit</th><th>Unit</th><th class="text-end">Wastage</th><th>Conversion</th><th class="text-end">Est. cost</th><th>Notes</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No materials in this recipe yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($item['material_name']) ?> <span class="small text-muted">(stock: <?= e($item['material_unit_abbr'] ?? '') ?>)</span></td>
                            <td class="text-end"><?= qty($item['quantity_per_unit']) ?></td>
                            <td><?= e($item['unit_abbr'] ?? '') ?></td>
                            <td class="text-end"><?= qty($item['wastage_percent']) ?>%</td>
                            <td>
                                <?php if ($item['conversion_ok']): ?>
                                    <span class="badge bg-success">OK</span>
                                    <?php if ($item['converted_quantity'] !== null): ?><div class="small text-muted"><?= qty($item['converted_quantity']) ?> stock unit</div><?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-danger">Needs conversion</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end amount">
                                <?= $item['line_cost'] !== null ? money($item['line_cost']) : '—' ?>
                                <?php if ($item['line_cost'] !== null && !$item['cost_known']): ?><div class="small text-danger">No cost</div><?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($item['notes'] ?? '') ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= url('products/recipe-item-edit', ['id' => (int) $item['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form method="post" action="<?= url('products/recipe-item-delete') ?>" class="d-inline" data-confirm="Remove this material?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Add a material</div>
            <div class="card-body">
                <form method="post" action="<?= url('products/recipe-item-store') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                    <input type="hidden" name="variant_id" value="<?= (int) ($variant['id'] ?? 0) ?>">
                    <div class="mb-2">
                        <label class="form-label">Material</label>
                        <select name="material_id" id="recipe-material" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($materials as $material): ?>
                                <option value="<?= (int) $material['id'] ?>" data-unit="<?= (int) ($material['unit_id'] ?? 0) ?>" data-unit-label="<?= e($material['unit_abbr'] ?? '') ?>">
                                    <?= e($material['name']) ?><?= $material['unit_abbr'] ? ' (' . e($material['unit_abbr']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label">Qty per unit</label>
                            <input type="number" step="0.0001" min="0.0001" name="quantity_per_unit" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Unit</label>
                            <select name="unit_id" id="recipe-unit" class="form-select" required>
                                <?php foreach ($units as $unit): ?><option value="<?= (int) $unit['id'] ?>"><?= e($unit['abbreviation']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2 mt-2">
                        <label class="form-label">Wastage allowance (%)</label>
                        <input type="number" step="0.001" min="0" name="wastage_percent" class="form-control" value="0">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" class="form-control">
                    </div>
                    <button class="btn btn-primary w-100">Add to recipe</button>
                </form>
                <div class="form-text mt-2">
                    Only <strong>materials</strong> appear above, not categories.
                    <a href="<?= url('materials/create') ?>">Add a material</a> ·
                    <a href="<?= url('materials') ?>">Manage materials</a>
                </div>
                <div class="form-text">If the unit differs from the material's stock unit, a conversion must exist in
                    <a href="<?= url('settings/conversions') ?>">Settings → Unit conversions</a>.</div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
  const material = document.getElementById('recipe-material');
  const unit = document.getElementById('recipe-unit');
  if (!material || !unit) return;
  material.addEventListener('change', function () {
    const option = material.selectedOptions[0];
    if (option && option.dataset.unit) unit.value = option.dataset.unit;
  });
})();
</script>

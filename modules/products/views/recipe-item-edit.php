<?php
use App\Core\Csrf;
use App\Services\UnitConverter;

$conversion = UnitConverter::factor((int) $item['material_id'], (int) $item['unit_id'], (int) $item['stock_unit_id']);
?>
<div class="mb-3">
    <a href="<?= url('products/recipe', ['product_id' => (int) $item['product_id'], 'variant_id' => (int) ($item['product_variant_id'] ?? 0)]) ?>" class="small">← Back to materials used</a>
</div>

<div class="card" style="max-width:680px">
    <div class="card-header">Edit material usage · <?= e($item['material_name']) ?></div>
    <div class="card-body">
        <p class="text-muted small">How much of this material one finished item uses.</p>
        <form method="post" action="<?= url('products/recipe-item-update') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label">Quantity per item</label>
                    <input type="number" step="0.0001" min="0.0001" name="quantity_per_unit" class="form-control" value="<?= e((string) $item['quantity_per_unit']) ?>" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Recipe unit</label>
                    <select name="unit_id" class="form-select">
                        <?php foreach ($units as $unit): ?>
                            <option value="<?= (int) $unit['id'] ?>" <?= (int) $item['unit_id'] === (int) $unit['id'] ? 'selected' : '' ?>><?= e($unit['name']) ?> (<?= e($unit['abbreviation']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">The unit you measure this material in for this recipe. The material's stock unit (<?= e($item['stock_unit_abbr'] ?? '') ?>) is used when stock is reserved.</div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Wastage allowance (%)</label>
                    <input type="number" step="0.001" min="0" name="wastage_percent" class="form-control" value="<?= e((string) $item['wastage_percent']) ?>">
                    <div class="form-text">Extra material to allow for spoilage, misprints or offcuts.</div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Conversion to stock unit</label>
                    <div class="form-control-plaintext">
                        <?php if ($conversion === null): ?>
                            <span class="badge bg-danger">Missing</span>
                            <div class="small text-muted mt-1">
                                1 <?= e($item['unit_abbr'] ?? '') ?> → <?= e($item['stock_unit_abbr'] ?? '') ?> is not set up.
                                <a href="<?= url('settings/conversions', ['material_id' => (int) $item['material_id'], 'from_unit_id' => (int) $item['unit_id'], 'to_unit_id' => (int) $item['stock_unit_id']]) ?>">Add conversion</a>
                            </div>
                        <?php else: ?>
                            <span class="badge bg-success">× <?= qty($conversion) ?></span> to <?= e($item['stock_unit_abbr'] ?? '') ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($item['notes'] ?? '') ?>">
                </div>
            </div>
            <div class="d-flex gap-2 mt-3">
                <button class="btn btn-primary">Save usage</button>
                <a href="<?= url('products/recipe', ['product_id' => (int) $item['product_id'], 'variant_id' => (int) ($item['product_variant_id'] ?? 0)]) ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

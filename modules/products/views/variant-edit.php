<?php
use App\Core\Csrf;
?>
<div class="mb-3">
    <a href="<?= url('products/view', ['id' => (int) $product['id']]) ?>" class="small">← Back to <?= e($product['name']) ?></a>
</div>

<div class="card" style="max-width:760px">
    <div class="card-header">Edit size / variant</div>
    <div class="card-body">
        <form method="post" action="<?= url('products/variant-update') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int) $variant['id'] ?>">
            <div class="row g-3">
                <div class="col-sm-8">
                    <label class="form-label required">Variant name</label>
                    <input type="text" name="name" class="form-control" value="<?= e($variant['name']) ?>" required>
                </div>
                <div class="col-sm-4">
                    <label class="form-label">SKU / internal code</label>
                    <input type="text" name="sku" class="form-control" maxlength="60" value="<?= e($variant['sku'] ?? '') ?>">
                </div>
                <div class="col-sm-7">
                    <label class="form-label">Dimensions</label>
                    <input type="text" name="dimensions" class="form-control" maxlength="120" value="<?= e($variant['dimensions'] ?? '') ?>">
                </div>
                <div class="col-sm-5">
                    <label class="form-label">Dimension unit</label>
                    <select name="unit_id" class="form-select">
                        <option value="">None</option>
                        <?php foreach ($units as $unit): ?>
                            <option value="<?= (int) $unit['id'] ?>" <?= (int) $variant['unit_id'] === (int) $unit['id'] ? 'selected' : '' ?>><?= e($unit['name']) ?> (<?= e($unit['abbreviation']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-3">
                    <label class="form-label">Width</label>
                    <input type="number" step="0.001" min="0" name="width" class="form-control" value="<?= e($variant['width'] ?? '') ?>">
                </div>
                <div class="col-sm-3">
                    <label class="form-label">Height</label>
                    <input type="number" step="0.001" min="0" name="height" class="form-control" value="<?= e($variant['height'] ?? '') ?>">
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Selling price</label>
                    <div class="input-group"><span class="input-group-text">₱</span>
                        <input type="number" step="0.01" min="0" name="selling_price" class="form-control" value="<?= e($variant['selling_price'] ?? '') ?>" placeholder="Uses product price if blank">
                    </div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Rate (sheet / sq unit)</label>
                    <input type="number" step="0.0001" min="0" name="pricing_rate" class="form-control" value="<?= e($variant['pricing_rate'] ?? '') ?>">
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Billable units</label>
                    <input type="number" step="0.001" min="0" name="pricing_units" class="form-control" value="<?= e($variant['pricing_units'] ?? '') ?>">
                </div>
            </div>
            <div class="alert alert-light border small mt-3 mb-3">
                Variants are independent: each has its own price, rate and material recipe. Existing orders are not changed.
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary">Save variant</button>
                <a href="<?= url('products/view', ['id' => (int) $product['id']]) ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

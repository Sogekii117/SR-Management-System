<?php
use App\Core\Csrf;
$isEdit = !empty($material['id']);
$value = fn (string $key, string $default = ''): string => e($material[$key] ?? $default);
$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
?>
<div class="card" style="max-width:720px">
    <div class="card-body">
        <form method="post" action="<?= url($isEdit ? 'materials/update' : 'materials/store') ?>">
            <?= Csrf::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $material['id'] ?>"><?php endif; ?>

            <div class="mb-3">
                <label class="form-label required">Material name</label>
                <input type="text" name="name" class="form-control" value="<?= $value('name') ?>" required>
                <?= $fieldError('name') ?>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label">Category</label>
                    <select name="category_id" class="form-select">
                        <option value="">Uncategorized</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= (string) ($material['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Stock unit (unit of measurement)</label>
                    <select name="unit_id" class="form-select">
                        <option value="">No unit</option>
                        <?php foreach ($units as $unit): ?>
                            <option value="<?= (int) $unit['id'] ?>" <?= (string) ($material['unit_id'] ?? '') === (string) $unit['id'] ? 'selected' : '' ?>><?= e($unit['name']) ?> (<?= e($unit['abbreviation']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        This is the unit your stock is counted in. Cost and opening stock below use this same unit.
                        Buying in another unit? Set up a
                        <a href="<?= url('settings/conversions', array_filter(['material_id' => $material['id'] ?? null])) ?>">unit conversion</a>.
                    </div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Minimum stock level</label>
                    <input type="number" step="0.001" min="0" name="min_stock" class="form-control" value="<?= $value('min_stock', '0') ?>">
                    <div class="form-text">Used for low-stock warnings, in the stock unit.</div>
                    <?= $fieldError('min_stock') ?>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Cost per stock unit</label>
                    <div class="input-group">
                        <span class="input-group-text">₱</span>
                        <input type="number" step="0.01" min="0" name="cost_per_unit" class="form-control" value="<?= $value('cost_per_unit', '0.00') ?>">
                    </div>
                    <div class="form-text">The price of one stock unit. Recipes use this to estimate material cost.</div>
                    <?= $fieldError('cost_per_unit') ?>
                </div>
                <?php if (!$isEdit): ?>
                    <div class="col-sm-6">
                        <label class="form-label">Opening stock (already on hand)</label>
                        <input type="number" step="0.001" min="0" name="initial_stock" class="form-control" value="0">
                        <div class="form-text">
                            How much you already have right now, in the stock unit. It is recorded once as an initial
                            stock movement. Later changes go through the stock ledger, not this form.
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add material' ?></button>
                <a href="<?= url('materials') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

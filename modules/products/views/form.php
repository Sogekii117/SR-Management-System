<?php
use App\Core\Csrf;
$isEdit = !empty($product['id']);
$value = fn (string $key, string $default = ''): string => e($product[$key] ?? $default);
$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';

$methodLabels = [
    'fixed'     => 'Fixed price',
    'per_piece' => 'Per piece',
    'per_sheet' => 'Per sheet',
    'dimension' => 'Per size / dimension',
    'custom'    => 'Calculated price',
];
$modeLabels = [
    'manual'        => 'Enter the price myself',
    'markup_fixed'  => 'Cost plus a fixed markup',
    'markup_percent'=> 'Cost plus a percentage markup',
];
$currentMethod = $product['pricing_method'] ?? 'fixed';
$currentMode = $product['price_mode'] ?? 'manual';
?>
<div class="card" style="max-width:820px">
    <div class="card-body">
        <form method="post" action="<?= url($isEdit ? 'products/update' : 'products/store') ?>" enctype="multipart/form-data">
            <?= Csrf::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><?php endif; ?>

            <h2 class="h6 text-uppercase text-muted mb-3">Product information</h2>
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label required">Product name</label>
                    <input type="text" name="name" class="form-control" value="<?= $value('name') ?>" required>
                    <?= $fieldError('name') ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Product code</label>
                    <input type="text" name="product_code" class="form-control" maxlength="50" value="<?= $value('product_code') ?>" placeholder="Optional internal code">
                    <?= $fieldError('product_code') ?>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Category</label>
                    <select name="category_id" class="form-select">
                        <option value="">Uncategorized</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= (string) ($product['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                                <?= e($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" rows="3" class="form-control" placeholder="What is this product?"><?= $value('description') ?></textarea>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Product image</label>
                    <?php if (!empty($product['image_path'])): ?>
                        <div class="mb-2"><img src="<?= url('products/image', ['id' => $product['id']]) ?>" alt="" class="rounded" style="max-height:80px"></div>
                    <?php endif; ?>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control">
                    <div class="form-text">JPG, PNG or WebP, up to 5 MB.</div>
                </div>
            </div>

            <hr class="my-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Pricing</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="pricing-method">How is this product priced?</label>
                    <select name="pricing_method" id="pricing-method" class="form-select">
                        <?php foreach ($pricingMethods as $method): ?>
                            <option value="<?= e($method) ?>" <?= $currentMethod === $method ? 'selected' : '' ?>><?= e($methodLabels[$method] ?? status_label($method)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6" id="price-field">
                    <label class="form-label" id="price-label">Selling price</label>
                    <div class="input-group"><span class="input-group-text">₱</span>
                        <input type="number" step="0.01" min="0" name="base_price" class="form-control" value="<?= $value('base_price', '0.00') ?>">
                    </div>
                    <?= $fieldError('base_price') ?>
                    <div class="form-text" id="price-hint">The amount customers pay for this product.</div>
                </div>

                <div class="col-md-6 d-none" id="rate-field">
                    <label class="form-label" id="rate-label">Price per sheet</label>
                    <div class="input-group"><span class="input-group-text">₱</span>
                        <input type="number" step="0.0001" min="0" name="pricing_rate" class="form-control" value="<?= $value('pricing_rate') ?>">
                    </div>
                    <?= $fieldError('pricing_rate') ?>
                    <div class="form-text" id="rate-hint"></div>
                </div>

                <div class="col-md-6 d-none" id="units-field">
                    <label class="form-label">Default quantity</label>
                    <input type="number" step="0.001" min="0" name="pricing_units" class="form-control" value="<?= $value('pricing_units') ?>">
                    <?= $fieldError('pricing_units') ?>
                    <div class="form-text">Used when no specific quantity is provided.</div>
                </div>
            </div>

            <div class="mt-3">
                <a class="small" data-bs-toggle="collapse" href="#advanced-pricing" role="button">Advanced pricing settings</a>
                <div class="collapse mt-2" id="advanced-pricing">
                    <div class="border rounded p-3">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label">How do you set the price?</label>
                                <select name="price_mode" class="form-select">
                                    <?php foreach ($priceModes as $mode): ?>
                                        <option value="<?= e($mode) ?>" <?= $currentMode === $mode ? 'selected' : '' ?>><?= e($modeLabels[$mode] ?? status_label($mode)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Markup</label>
                                <input type="number" step="0.01" min="0" name="markup_value" class="form-control" value="<?= $value('markup_value', '0.00') ?>">
                                <div class="form-text">The additional amount added to the product cost.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add product' ?></button>
                <a href="<?= url($isEdit ? 'products/view' : 'products', $isEdit ? ['id' => $product['id']] : []) ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>

            <?php if ($isEdit): ?>
                <div class="form-text mt-3">
                    Sizes, required materials and production costs are managed on the product page after saving.
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<script>
(function () {
    const method = document.getElementById('pricing-method');
    const priceField = document.getElementById('price-field');
    const rateField = document.getElementById('rate-field');
    const unitsField = document.getElementById('units-field');
    const priceLabel = document.getElementById('price-label');
    const priceHint = document.getElementById('price-hint');
    const rateLabel = document.getElementById('rate-label');
    const rateHint = document.getElementById('rate-hint');
    const advanced = document.getElementById('advanced-pricing');
    if (!method || !priceField || !rateField || !unitsField) return;

    function update() {
        const value = method.value;
        const usesRate = value === 'per_sheet' || value === 'dimension';
        priceField.classList.toggle('d-none', value === 'per_sheet');
        rateField.classList.toggle('d-none', !usesRate);
        unitsField.classList.toggle('d-none', !usesRate);

        priceLabel.textContent = value === 'per_piece'
            ? 'Price per piece'
            : (value === 'custom' ? 'Selling price (fallback)' : 'Selling price');
        priceHint.textContent = value === 'per_piece'
            ? 'The amount customers pay for each piece.'
            : 'The amount customers pay for this product.';
        rateLabel.textContent = value === 'dimension' ? 'Price per unit or area' : 'Price per sheet';
        if (rateHint) {
            rateHint.textContent = value === 'dimension'
                ? 'Width and height come from each size / variant.'
                : 'Multiplied by the default quantity.';
        }

        if (value === 'custom' && advanced) {
            advanced.classList.add('show');
        }
    }

    method.addEventListener('change', update);
    update();
})();
</script>

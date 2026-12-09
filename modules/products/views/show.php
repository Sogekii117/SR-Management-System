<?php
use App\Core\Csrf;

$marginBadge = static function (?float $margin): string {
    if ($margin === null) {
        return '<span class="text-muted">—</span>';
    }
    $class = $margin >= 30 ? 'success' : ($margin >= 0 ? 'warning' : 'danger');
    return '<span class="badge bg-' . $class . '">' . number_format($margin, 2) . '%</span>';
};
$quoteWarnings = static function (array $quote): string {
    if (empty($quote['warnings'])) {
        return '';
    }
    return '<div class="small text-danger mt-1">' . e(implode(' ', $quote['warnings'])) . '</div>';
};
$hasSizes = !empty($variants);
$hasDefaultRecipe = (bool) $productRecipe;
?>
<?php if (!$hasSizes || !$hasDefaultRecipe): ?>
    <div class="card mb-3 border-success-subtle">
        <div class="card-header">Set up this product</div>
        <div class="card-body">
            <ol class="small mb-2 ps-3">
                <li class="mb-1">
                    <strong>Add sizes / variants</strong> if this product comes in different sizes.
                    <?php if ($hasSizes): ?><span class="badge bg-success">Done</span><?php else: ?>Use the “Add a size / variant” form on this page.<?php endif; ?>
                </li>
                <li class="mb-1">
                    <strong>Set up the default recipe</strong>: the materials used for one finished item.
                    <?php if ($hasDefaultRecipe): ?><span class="badge bg-success">Done</span>
                    <?php else: ?><a href="<?= url('products/recipe', ['product_id' => $product['id']]) ?>">Create default recipe</a><?php endif; ?>
                </li>
                <li><strong>Add a size-specific recipe only when needed</strong> · when one size uses different materials than the default.</li>
            </ol>
            <div class="form-text">Advanced pricing is under “Edit”; optional production costs are further down this page.</div>
        </div>
    </div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Product</span>
                <a href="<?= url('products/edit', ['id' => $product['id']]) ?>" class="small">Edit</a>
            </div>
            <div class="card-body">
                <?php if (!empty($product['image_path'])): ?>
                    <img src="<?= url('products/image', ['id' => $product['id']]) ?>" alt="" class="img-fluid rounded mb-3" style="max-height:180px">
                <?php endif; ?>
                <dl class="mb-0">
                    <dt class="small text-muted">Name</dt><dd class="fw-semibold"><?= e($product['name']) ?></dd>
                    <?php if ($product['product_code']): ?><dt class="small text-muted">Product code</dt><dd><?= e($product['product_code']) ?></dd><?php endif; ?>
                    <dt class="small text-muted">Pricing method</dt><dd><?= e(status_label($product['pricing_method'])) ?></dd>
                    <dt class="small text-muted">Base / manual price</dt><dd class="amount"><?= money($product['base_price']) ?></dd>
                    <dt class="small text-muted">Price mode</dt><dd><?= e(status_label($product['price_mode'])) ?><?= $product['price_mode'] !== 'manual' ? ' · ' . e((string) $product['markup_value']) : '' ?></dd>
                    <?php if ($product['pricing_rate'] !== null): ?><dt class="small text-muted">Rate</dt><dd><?= e((string) $product['pricing_rate']) ?> × <?= e((string) ($product['pricing_units'] ?? 1)) ?></dd><?php endif; ?>
                    <dt class="small text-muted">Description</dt><dd><?= nl2br(e($product['description'] ?? '—')) ?></dd>
                    <dt class="small text-muted">Status</dt>
                    <dd><span class="badge bg-<?= $product['is_active'] ? 'success' : 'secondary' ?>"><?= $product['is_active'] ? 'Active' : 'Inactive' ?></span></dd>
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Product pricing preview</div>
            <div class="card-body">
                <div class="d-flex justify-content-between"><span class="text-muted">Material cost</span><span class="amount"><?= money($productQuote['breakdown']['material_cost']) ?></span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Other costs</span><span class="amount"><?= money($productQuote['breakdown']['other_cost']) ?></span></div>
                <div class="d-flex justify-content-between fw-semibold"><span>Estimated cost</span><span class="amount"><?= money($productQuote['cost']) ?></span></div>
                <hr class="my-2">
                <div class="d-flex justify-content-between"><span class="text-muted">Suggested price</span><span class="amount fw-semibold"><?= money($productQuote['calculated_price']) ?></span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Est. profit</span><span class="amount"><?= money($productQuote['profit']) ?></span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Est. margin</span><span><?= $marginBadge($productQuote['margin']) ?></span></div>
                <?= $quoteWarnings($productQuote) ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Add a size / variant</div>
            <div class="card-body">
                <form method="post" action="<?= url('products/variant-store') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                    <div class="row g-2">
                        <div class="col-8">
                            <label class="form-label">Variant name</label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. A4, A3, Large" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label">SKU</label>
                            <input type="text" name="sku" class="form-control" maxlength="60">
                        </div>
                        <div class="col-7">
                            <label class="form-label">Dimensions</label>
                            <input type="text" name="dimensions" class="form-control" placeholder="e.g. 8.27 × 11.69 in">
                        </div>
                        <div class="col-5">
                            <label class="form-label">Dimension unit</label>
                            <select name="unit_id" class="form-select">
                                <option value="">None</option>
                                <?php foreach ($units as $unit): ?><option value="<?= (int) $unit['id'] ?>"><?= e($unit['abbreviation']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Width</label>
                            <input type="number" step="0.001" min="0" name="width" class="form-control" placeholder="For dimension pricing">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Height</label>
                            <input type="number" step="0.001" min="0" name="height" class="form-control">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Selling price</label>
                            <input type="number" step="0.01" min="0" name="selling_price" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Rate (sheet / sq unit)</label>
                            <input type="number" step="0.0001" min="0" name="pricing_rate" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Billable units</label>
                            <input type="number" step="0.001" min="0" name="pricing_units" class="form-control" placeholder="Sheets or square units">
                        </div>
                    </div>
                    <button class="btn btn-primary w-100 mt-3">Add variant</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header">Sizes / variants</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Variant</th><th>Dimensions</th><th class="text-end">Price</th><th class="text-end">Est. cost</th><th>Margin</th><th class="text-end">Materials</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($variants)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">No variants. This product uses its default recipe and price.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($variants as $variant): ?>
                        <?php $variantQuote = $variant['quote']; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($variant['name']) ?></div>
                                <?php if ($variant['sku']): ?><div class="small text-muted">SKU: <?= e($variant['sku']) ?></div><?php endif; ?>
                                <?= $quoteWarnings($variantQuote) ?>
                            </td>
                            <td class="text-muted small">
                                <?= e($variant['dimensions'] ?? '—') ?>
                                <?php if ($variant['width'] && $variant['height']): ?><div><?= qty($variant['width']) ?> × <?= qty($variant['height']) ?> <?= e($variant['unit_abbr'] ?? '') ?></div><?php endif; ?>
                            </td>
                            <td class="text-end amount"><?= money($variantQuote['calculated_price']) ?></td>
                            <td class="text-end amount"><?= money($variantQuote['cost']) ?></td>
                            <td><?= $marginBadge($variantQuote['margin']) ?></td>
                            <td class="text-end">
                                <?php if ((int) $variant['recipe_item_count'] > 0): ?>
                                    <span class="badge bg-light text-dark border"><?= (int) $variant['recipe_item_count'] ?> item(s)</span>
                                <?php elseif ($hasDefaultRecipe): ?>
                                    <span class="small text-muted">Uses default recipe</span>
                                <?php else: ?>
                                    <span class="small text-muted">No recipe</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-<?= $variant['is_active'] ? 'success' : 'secondary' ?>"><?= $variant['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= url('products/recipe', ['product_id' => $product['id'], 'variant_id' => $variant['id']]) ?>" class="btn btn-sm btn-outline-primary">Materials</a>
                                <a href="<?= url('products/variant-edit', ['id' => $variant['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form method="post" action="<?= url('products/variant-toggle') ?>" class="d-inline">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $variant['id'] ?>">
                                    <button class="btn btn-sm btn-outline-<?= $variant['is_active'] ? 'danger' : 'success' ?>"><?= $variant['is_active'] ? 'Off' : 'On' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Default recipe</div>
            <div class="card-body">
                <?php if ($productRecipe): ?>
                    <p class="mb-2">This product has a default recipe with <strong><?= (int) $productRecipe['item_count'] ?></strong> material(s): the materials used for one finished item. Sizes without their own recipe use this one.</p>
                    <a href="<?= url('products/recipe', ['product_id' => $product['id']]) ?>" class="btn btn-sm btn-outline-primary">Edit default recipe</a>
                <?php else: ?>
                    <p class="text-muted small mb-2">No default recipe yet. Materials are only calculated when a product or size has a recipe.</p>
                    <a href="<?= url('products/recipe', ['product_id' => $product['id']]) ?>" class="btn btn-sm btn-outline-primary">Create default recipe</a>
                <?php endif; ?>
                <div class="form-text mt-3">
                    Recipes define how much raw material each finished item uses. Changing a recipe does not change existing orders.
                    Add a size-specific recipe only when a size uses different materials.
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Production cost components <span class="text-muted fw-normal small">· advanced, optional</span></span>
                <a class="small" data-bs-toggle="collapse" href="#production-costs" role="button" aria-expanded="<?= empty($costItems) ? 'false' : 'true' ?>">Show / hide</a>
            </div>
            <div class="collapse<?= empty($costItems) ? '' : ' show' ?>" id="production-costs">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Name</th><th>Applies to</th><th>Type</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($costItems)): ?><tr><td colspan="6" class="text-center text-muted py-3">No extra cost components. Only material cost is used.</td></tr><?php endif; ?>
                    <?php foreach ($costItems as $item): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($item['name']) ?><?php if ($item['notes']): ?><div class="small text-muted"><?= e($item['notes']) ?></div><?php endif; ?></td>
                            <td class="small"><?= e($item['variant_name'] ?? 'All variants') ?></td>
                            <td class="small"><?= $item['cost_type'] === 'percent_material' ? '% of material' : 'Fixed' ?></td>
                            <td class="text-end amount"><?= $item['cost_type'] === 'percent_material' ? e((string) $item['amount']) . '%' : money($item['amount']) ?></td>
                            <td><span class="badge bg-<?= $item['is_active'] ? 'success' : 'secondary' ?>"><?= $item['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end text-nowrap">
                                <form method="post" action="<?= url('products/cost-item-toggle') ?>" class="d-inline">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-sm btn-outline-secondary"><?= $item['is_active'] ? 'Off' : 'On' ?></button>
                                </form>
                                <form method="post" action="<?= url('products/cost-item-delete') ?>" class="d-inline" data-confirm="Remove this cost component?">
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
            <div class="card-body border-top">
                <form method="post" action="<?= url('products/cost-item-store') ?>" class="row g-2 align-items-end">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                    <div class="col-md-3">
                        <label class="form-label mb-0 small">Cost name</label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Labor, electricity, packaging…" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Applies to</label>
                        <select name="product_variant_id" class="form-select form-select-sm">
                            <option value="">All variants</option>
                            <?php foreach ($variants as $variant): ?><option value="<?= (int) $variant['id'] ?>"><?= e($variant['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Type</label>
                        <select name="cost_type" class="form-select form-select-sm">
                            <?php foreach ($costTypes as $type): ?><option value="<?= e($type) ?>"><?= $type === 'fixed' ? 'Fixed amount' : '% of material' ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Amount</label>
                        <input type="number" step="0.01" min="0" name="amount" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Notes</label>
                        <input type="text" name="notes" class="form-control form-control-sm" maxlength="255">
                    </div>
                    <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Add</button></div>
                </form>
            </div>
            </div>
        </div>
    </div>
</div>

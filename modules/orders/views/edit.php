<?php
use App\Core\Csrf;
$value = fn (string $key, string $default = ''): string => e($order[$key] ?? $default);
$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
$canManageItems = in_array($order['status'], ['pending', 'confirmed'], true);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <span class="badge bg-<?= badge_class($order['status']) ?>"><?= e(status_label($order['status'])) ?></span>
        <span class="text-muted small ms-1"><?= e($order['order_number']) ?><?= !empty($order['order_name']) ? ' · ' . e($order['order_name']) : '' ?></span>
    </div>
    <a href="<?= url('orders/view', ['id' => $order['id']]) ?>" class="btn btn-sm btn-outline-secondary">Back to order</a>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header">Order details</div>
            <div class="card-body">
                <form method="post" action="<?= url('orders/update') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer</label>
                            <select name="customer_id" class="form-select">
                                <option value="">Walk-in / no customer</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?= (int) $customer['id'] ?>" <?= (string) $order['customer_id'] === (string) $customer['id'] ? 'selected' : '' ?>><?= e($customer['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sales channel</label>
                            <select name="sales_channel_id" class="form-select">
                                <option value="">Not specified</option>
                                <?php foreach ($channels as $channel): ?>
                                    <option value="<?= (int) $channel['id'] ?>" <?= (string) $order['sales_channel_id'] === (string) $channel['id'] ? 'selected' : '' ?>><?= e($channel['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Order name <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" name="order_name" class="form-control" maxlength="150" placeholder="e.g. Garcia wedding invites" value="<?= $value('order_name') ?>">
                            <div class="form-text">Shown with the order number and included in order search.</div>
                            <?= $fieldError('order_name') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label required">Order date</label>
                            <input type="date" name="order_date" class="form-control" value="<?= $value('order_date') ?>" required>
                            <?= $fieldError('order_date') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Due date</label>
                            <input type="date" name="due_date" class="form-control" value="<?= $value('due_date') ?>">
                            <?= $fieldError('due_date') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Order discount</label>
                            <input type="number" step="0.01" min="0" name="discount" class="form-control" value="<?= $value('discount', '0.00') ?>">
                            <?= $fieldError('discount') ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="2" class="form-control"><?= $value('notes') ?></textarea>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-3 small mb-3">
                        Subtotal from items: <strong><?= money($order['subtotal']) ?></strong>. The total is recalculated as subtotal − discount.
                        Order status is changed from the order page so transitions are validated.
                    </div>

                    <div class="d-flex gap-2">
                        <button class="btn btn-primary">Save details</button>
                        <a href="<?= url('orders/view', ['id' => $order['id']]) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Order items</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Discount</th><th class="text-end">Line total</th><th>Production</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                                <?php if ($item['variant_name']): ?><div class="small text-muted"><?= e($item['variant_name']) ?></div><?php endif; ?>
                                <?php if ($item['notes']): ?><div class="small text-muted">Specs: <?= e($item['notes']) ?></div><?php endif; ?>
                            </td>
                            <td class="text-end"><?= qty($item['quantity']) ?></td>
                            <td class="text-end amount"><?= money($item['final_unit_price']) ?></td>
                            <td class="text-end amount"><?= money($item['line_discount']) ?></td>
                            <td class="text-end amount"><?= money($item['line_total']) ?></td>
                            <td>
                                <?php if ($item['production_status']): ?><span class="badge bg-<?= badge_class($item['production_status']) ?>"><?= e(status_label($item['production_status'])) ?></span><?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($canManageItems): ?>
                                    <a href="<?= url('orders/item-edit', ['id' => $item['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                    <form method="post" action="<?= url('orders/item-remove') ?>" class="d-inline" data-confirm="Remove this item from the order?">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger">Remove</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canManageItems): ?>
            <div class="card">
                <div class="card-header">Add item</div>
                <div class="card-body">
                    <form method="post" action="<?= url('orders/item-add') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label mb-0 small">Product</label>
                                <select name="product_id" id="add-item-product" class="form-select form-select-sm" required>
                                    <option value="">Select product…</option>
                                    <?php foreach ($products as $product): ?><option value="<?= (int) $product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label mb-0 small">Size / variant</label>
                                <select name="product_variant_id" id="add-item-variant" class="form-select form-select-sm">
                                    <option value="">No size / default</option>
                                </select>
                            </div>
                            <div class="col-4 col-md-1">
                                <label class="form-label mb-0 small">Qty</label>
                                <input type="number" step="0.001" min="0.001" name="quantity" class="form-control form-control-sm" value="1">
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label mb-0 small">Unit price</label>
                                <input type="number" step="0.01" min="0" name="unit_price" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-4 col-md-1">
                                <label class="form-label mb-0 small">Discount</label>
                                <input type="number" step="0.01" min="0" name="line_discount" class="form-control form-control-sm" value="0">
                            </div>
                            <div class="col-md-2">
                                <button class="btn btn-sm btn-primary w-100">Add item</button>
                            </div>
                            <div class="col-12">
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Custom specifications / instructions (dimensions, image, shirt color, finishing…)">
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const variants = <?= json_encode(array_map(
        static fn ($list) => array_map(static fn ($v) => [
            'id' => (int) $v['id'],
            'name' => $v['name'],
            'price' => isset($v['quote']) && $v['quote'] ? (float) $v['quote']['calculated_price'] : ($v['selling_price'] !== null ? (float) $v['selling_price'] : null),
        ], $list),
        $variantsByProduct
    )) ?>;
    const product = document.getElementById('add-item-product');
    const variant = document.getElementById('add-item-variant');
    if (!product || !variant) return;
    product.addEventListener('change', function () {
        variant.innerHTML = '<option value="">No size / default</option>';
        (variants[product.value] || []).forEach(function (v) {
            const option = document.createElement('option');
            option.value = v.id;
            option.textContent = v.name;
            if (v.price !== null) option.dataset.price = v.price;
            variant.appendChild(option);
        });
    });
    variant.addEventListener('change', function () {
        const price = variant.selectedOptions[0]?.dataset.price;
        if (price) document.querySelector('#add-item-product').closest('form').querySelector('[name="unit_price"]').value = Number(price).toFixed(2);
    });
})();
</script>

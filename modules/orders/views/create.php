<?php
use App\Core\Csrf;

$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
$orderValue = fn (string $key, string $default = ''): string => e($order[$key] ?? $default);

$runningSubtotal = 0.0;
foreach ($items as $row) {
    $runningSubtotal += max(0, ((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_price'] ?? 0)) - ((float) ($row['line_discount'] ?? 0)));
}
$runningDiscount = (float) ($order['discount'] ?? 0);
$runningTotal = max(0, $runningSubtotal - $runningDiscount);
$newCustomerOpen = !empty($order['new_customer_name']) || !empty($order['new_customer_contact'])
    || !empty($order['new_customer_email']) || !empty($order['new_customer_address'])
    || isset($errors['new_customer_name']) || isset($errors['new_customer_email'])
    || isset($errors['new_customer_contact']) || isset($errors['new_customer_address']);

$variantOptions = function (string $productId, string $selectedId = '') use ($variantsByProduct): string {
    $html = '<option value="">No size / default</option>';
    foreach ($variantsByProduct[(int) $productId] ?? [] as $variant) {
        $price = $variant['selling_price'] !== null ? (float) $variant['selling_price'] : '';
        $html .= '<option value="' . (int) $variant['id'] . '" data-price="' . e($price) . '" '
            . ($selectedId === (string) $variant['id'] ? 'selected' : '') . '>' . e($variant['name']) . '</option>';
    }
    return $html;
};
?>
<form method="post" action="<?= url('orders/store') ?>">
    <?= Csrf::field() ?>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header">Order details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer</label>
                            <input type="text" id="customer-search" class="form-control form-control-sm mb-1" placeholder="Search customers…">
                            <select name="customer_id" id="customer-select" class="form-select">
                                <option value="">Walk-in / no customer</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?= (int) $customer['id'] ?>" <?= (string) ($order['customer_id'] ?? '') === (string) $customer['id'] ? 'selected' : '' ?>>
                                        <?= e($customer['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Choose an existing customer, or leave it as a walk-in.</div>
                            <button class="btn btn-link btn-sm px-0" type="button" data-bs-toggle="collapse" data-bs-target="#new-customer-box">
                                + Add a new customer instead
                            </button>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sales channel</label>
                            <select name="sales_channel_id" class="form-select">
                                <option value="">Not specified</option>
                                <?php foreach ($channels as $channel): ?>
                                    <option value="<?= (int) $channel['id'] ?>" <?= (string) ($order['sales_channel_id'] ?? '') === (string) $channel['id'] ? 'selected' : '' ?>>
                                        <?= e($channel['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="collapse <?= $newCustomerOpen ? 'show' : '' ?>" id="new-customer-box">
                                <div class="border rounded p-3 bg-light">
                                    <div class="fw-semibold mb-2">New customer</div>
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label mb-0 small">Name</label>
                                            <input type="text" name="new_customer_name" class="form-control form-control-sm" value="<?= e($order['new_customer_name'] ?? '') ?>">
                                            <?= $fieldError('new_customer_name') ?>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label mb-0 small">Contact number</label>
                                            <input type="text" name="new_customer_contact" class="form-control form-control-sm" value="<?= e($order['new_customer_contact'] ?? '') ?>">
                                            <?= $fieldError('new_customer_contact') ?>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label mb-0 small">Email</label>
                                            <input type="email" name="new_customer_email" class="form-control form-control-sm" value="<?= e($order['new_customer_email'] ?? '') ?>">
                                            <?= $fieldError('new_customer_email') ?>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label mb-0 small">Address</label>
                                            <input type="text" name="new_customer_address" class="form-control form-control-sm" value="<?= e($order['new_customer_address'] ?? '') ?>">
                                            <?= $fieldError('new_customer_address') ?>
                                        </div>
                                    </div>
                                    <div class="form-text">If filled in, this customer is created with the order in the same transaction and the selection above is ignored.</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Order name <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" name="order_name" class="form-control" maxlength="150" placeholder="e.g. Garcia wedding invites" value="<?= $orderValue('order_name') ?>">
                            <div class="form-text">A short name to recognise this order. It is shown with the order number and can be searched.</div>
                            <?= $fieldError('order_name') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label required">Order date</label>
                            <input type="date" name="order_date" class="form-control" value="<?= $orderValue('order_date', today()) ?>" required>
                            <?= $fieldError('order_date') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Due date</label>
                            <input type="date" name="due_date" class="form-control" value="<?= $orderValue('due_date') ?>">
                            <?= $fieldError('due_date') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Order status</label>
                            <select name="status" class="form-select">
                                <?php foreach (['pending', 'confirmed'] as $option): ?>
                                    <option value="<?= e($option) ?>" <?= ($order['status'] ?? 'pending') === $option ? 'selected' : '' ?>><?= e(status_label($option)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $fieldError('status') ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="2" class="form-control"><?= $orderValue('notes') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Products</span>
                    <button type="button" id="add-order-item" class="btn btn-sm btn-outline-primary">Add item</button>
                </div>
                <div class="card-body">
                    <?php if (isset($errors['items'])): ?><div class="alert alert-danger py-2 small"><?= e($errors['items']) ?></div><?php endif; ?>

                    <div id="order-items">
                        <?php foreach ($items as $index => $row): ?>
                            <div class="order-item-row border rounded p-2 mb-2">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-3">
                                        <label class="form-label mb-0 small">Product</label>
                                        <select data-name="product_id" name="items[<?= $index ?>][product_id]" class="form-select form-select-sm">
                                            <option value="">Select product…</option>
                                            <?php foreach ($products as $product): ?>
                                                <option value="<?= (int) $product['id'] ?>" <?= (string) ($row['product_id'] ?? '') === (string) $product['id'] ? 'selected' : '' ?>>
                                                    <?= e($product['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-0 small">Size / variant</label>
                                        <select data-name="product_variant_id" name="items[<?= $index ?>][product_variant_id]" class="form-select form-select-sm">
                                            <?= $variantOptions((string) ($row['product_id'] ?? ''), (string) ($row['product_variant_id'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="col-4 col-md-1">
                                        <label class="form-label mb-0 small">Qty</label>
                                        <input type="number" step="0.001" min="0.001" data-name="quantity" name="items[<?= $index ?>][quantity]" class="form-control form-control-sm" value="<?= e($row['quantity'] ?? '1') ?>">
                                    </div>
                                    <div class="col-4 col-md-2">
                                        <label class="form-label mb-0 small">Unit price <span class="text-muted fw-normal">(editable)</span></label>
                                        <input type="number" step="0.01" min="0" data-name="unit_price" name="items[<?= $index ?>][unit_price]" class="form-control form-control-sm" value="<?= e($row['unit_price'] ?? '') ?>">
                                        <div class="form-text small">Suggested from the product setup; you can change it for this order.</div>
                                    </div>
                                    <div class="col-4 col-md-2">
                                        <label class="form-label mb-0 small">Line discount</label>
                                        <input type="number" step="0.01" min="0" data-name="line_discount" name="items[<?= $index ?>][line_discount]" class="form-control form-control-sm" value="<?= e($row['line_discount'] ?? '0') ?>">
                                    </div>
                                    <div class="col-12">
                                        <input type="text" data-name="notes" name="items[<?= $index ?>][notes]" class="form-control form-control-sm" placeholder="Custom specifications / instructions (dimensions, image, shirt color, finishing…)" value="<?= e($row['notes'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" data-name="price_adjustment_reason" name="items[<?= $index ?>][price_adjustment_reason]" class="form-control form-control-sm" placeholder="Price adjustment reason (optional)" value="<?= e($row['price_adjustment_reason'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6 d-flex align-items-center">
                                        <div class="pricing-summary small text-muted"></div>
                                    </div>
                                    <div class="col-md-2 d-flex align-items-center justify-content-between">
                                        <div>
                                            <div class="small text-muted">Line total</div>
                                            <div class="fw-semibold line-total">0.00</div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-item" title="Remove">×</button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <template id="order-item-template">
                        <div class="order-item-row border rounded p-2 mb-2">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label mb-0 small">Product</label>
                                    <select data-name="product_id" class="form-select form-select-sm"></select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-0 small">Size / variant</label>
                                    <select data-name="product_variant_id" class="form-select form-select-sm">
                                        <option value="">No size / default</option>
                                    </select>
                                </div>
                                <div class="col-4 col-md-1">
                                    <label class="form-label mb-0 small">Qty</label>
                                    <input type="number" step="0.001" min="0.001" data-name="quantity" class="form-control form-control-sm" value="1">
                                </div>
                                <div class="col-4 col-md-2">
                                    <label class="form-label mb-0 small">Unit price <span class="text-muted fw-normal">(editable)</span></label>
                                    <input type="number" step="0.01" min="0" data-name="unit_price" class="form-control form-control-sm" value="">
                                    <div class="form-text small">Suggested from the product setup; you can change it for this order.</div>
                                </div>
                                    <div class="col-4 col-md-2">
                                        <label class="form-label mb-0 small">Line discount</label>
                                        <input type="number" step="0.01" min="0" data-name="line_discount" class="form-control form-control-sm" value="0">
                                    </div>
                                    <div class="col-12">
                                        <input type="text" data-name="notes" class="form-control form-control-sm" placeholder="Custom specifications / instructions (dimensions, image, shirt color, finishing…)">
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" data-name="price_adjustment_reason" class="form-control form-control-sm" placeholder="Price adjustment reason (optional)">
                                    </div>
                                    <div class="col-md-6 d-flex align-items-center">
                                        <div class="pricing-summary small text-muted"></div>
                                    </div>
                                    <div class="col-md-2 d-flex align-items-center justify-content-between">
                                    <div>
                                        <div class="small text-muted">Line total</div>
                                        <div class="fw-semibold line-total">0.00</div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger remove-item" title="Remove">×</button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-top mt-2 pt-2 small">
                        <span class="text-muted">Running total</span>
                        <span>
                            Subtotal <span class="amount">₱ <span class="js-subtotal"><?= number_format($runningSubtotal, 2) ?></span></span>
                            <span class="text-muted mx-1">·</span>
                            Discount <span class="amount">₱ <span class="js-discount"><?= number_format($runningDiscount, 2) ?></span></span>
                            <span class="text-muted mx-1">·</span>
                            <strong>Total <span class="amount">₱ <span class="js-total"><?= number_format($runningTotal, 2) ?></span></span></strong>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 sr-summary-col">
            <div class="card mb-3">
                <div class="card-header">Totals</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Subtotal <span class="small">(items − line discounts)</span></span>
                        <span class="amount">₱ <span id="order-subtotal" class="js-subtotal"><?= number_format($runningSubtotal, 2) ?></span></span>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Order discount</label>
                        <input type="number" step="0.01" min="0" id="order-discount" name="discount" class="form-control" value="<?= $orderValue('discount', '0.00') ?>">
                        <div class="form-text">Taken off the subtotal to get the total.</div>
                        <?= $fieldError('discount') ?>
                    </div>
                    <div class="d-flex justify-content-between border-top pt-2">
                        <span class="fw-semibold">Total</span>
                        <span class="amount fw-bold">₱ <span id="order-total" class="js-total"><?= number_format($runningTotal, 2) ?></span></span>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Initial payment <span class="text-muted fw-normal small">(optional)</span></div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" min="0" id="initial-payment" name="initial_payment" class="form-control" value="<?= $orderValue('initial_payment', '0.00') ?>">
                        <div class="form-text">Leave at 0 if the customer is not paying yet.</div>
                        <?= $fieldError('initial_payment') ?>
                    </div>
                    <div class="d-flex justify-content-between small border-top pt-2 mb-2">
                        <span class="text-muted">Balance after this payment</span>
                        <span class="amount fw-semibold">₱ <span id="order-balance"><?= number_format(max(0, $runningTotal - (float) ($order['initial_payment'] ?? 0)), 2) ?></span></span>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Received into account</label>
                        <select name="account_id" class="form-select">
                            <option value="">Select account…</option>
                            <?php foreach ($accounts as $account): ?>
                                <option value="<?= (int) $account['id'] ?>" <?= (string) ($order['account_id'] ?? '') === (string) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Payment method</label>
                        <select name="payment_method" class="form-select">
                            <?php foreach ($methods as $method): ?>
                                <option value="<?= e($method) ?>" <?= ($order['payment_method'] ?? 'cash') === $method ? 'selected' : '' ?>><?= e(status_label($method)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="alert alert-light border small">
                Material requirements are calculated from each product's recipe when the order is saved, and shown on the order page before production.
            </div>

            <div class="d-grid gap-2">
                <button class="btn btn-primary">Create order</button>
                <a href="<?= url('orders') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </div>
    </div>
</form>

<script type="application/json" id="product-data">
<?php
$productData = [];
foreach ($products as $product) {
    $productQuote = $product['quote'] ?? null;
    $variants = [];
    foreach ($variantsByProduct[(int) $product['id']] ?? [] as $variant) {
        $variantQuote = $variant['quote'] ?? null;
        $variants[] = [
            'id'       => (int) $variant['id'],
            'name'     => $variant['name'],
            'price'    => $variantQuote ? $variantQuote['calculated_price'] : ($variant['selling_price'] !== null ? (float) $variant['selling_price'] : (float) $product['base_price']),
            'cost'     => $variantQuote['cost'] ?? 0,
            'margin'   => $variantQuote['margin'] ?? null,
            'warnings' => $variantQuote['warnings'] ?? [],
        ];
    }
    $productData[] = [
        'id'         => (int) $product['id'],
        'name'       => $product['name'],
        'base_price' => (float) $product['base_price'],
        'price'      => $productQuote ? $productQuote['calculated_price'] : (float) $product['base_price'],
        'cost'       => $productQuote['cost'] ?? 0,
        'margin'     => $productQuote['margin'] ?? null,
        'warnings'   => $productQuote['warnings'] ?? [],
        'variants'   => $variants,
    ];
}
echo json_encode($productData);
?>
</script>

<script>
(function () {
    const search = document.getElementById('customer-search');
    const select = document.getElementById('customer-select');
    if (!search || !select) return;
    const options = Array.from(select.options);
    search.addEventListener('input', function () {
        const query = search.value.trim().toLowerCase();
        const current = select.value;
        select.innerHTML = '';
        options
            .filter(function (option) { return option.textContent.toLowerCase().includes(query); })
            .forEach(function (option) { select.add(option); });
        if (options.some(function (option) { return option.value === current; })) {
            select.value = current;
        }
    });
})();
</script>

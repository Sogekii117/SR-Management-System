<?php
use App\Core\Csrf;
$hasRemaining = false;
foreach ($items as $item) {
    if ((float) $item['quantity_received'] < (float) $item['quantity_ordered']) { $hasRemaining = true; break; }
}
$canReceive = $hasRemaining && in_array($order['status'], ['ordered', 'partial'], true);
$canPlace = $order['status'] === 'draft' && !empty($items);
$canCancel = in_array($order['status'], ['draft', 'ordered', 'partial'], true);
$canEditItems = in_array($order['status'], ['draft', 'ordered', 'partial'], true);
$progress = (float) $orderedQty > 0 ? min(100, round($receivedQty / $orderedQty * 100)) : 0;
$isOverdue = !empty($order['expected_date']) && $order['expected_date'] < today() && in_array($order['status'], ['ordered', 'partial'], true);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= url('purchasing') ?>" class="small text-decoration-none">&larr; All purchase orders</a>
        <h2 class="h5 mb-0 mt-1"><?= e($order['po_number']) ?> <span class="badge bg-<?= badge_class($order['status']) ?> align-middle"><?= e(purchase_status_label($order['status'])) ?></span>
            <?php if ($isOverdue): ?><span class="badge bg-danger align-middle">Overdue</span><?php endif; ?>
        </h2>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canPlace): ?>
            <form method="post" action="<?= url('purchasing/place') ?>" class="d-inline">
                <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                <button class="btn btn-primary btn-sm">Place order</button>
            </form>
        <?php endif; ?>
        <?php if ($canCancel): ?>
            <details class="d-inline-block">
                <summary class="btn btn-outline-danger btn-sm">Cancel order</summary>
                <form method="post" action="<?= url('purchasing/cancel') ?>" class="mt-2 d-flex gap-2" style="max-width:360px" data-confirm="Cancel this purchase order? Received materials are kept.">
                    <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" required>
                    <button class="btn btn-danger btn-sm">Confirm</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Materials</span>
                <span class="small text-muted">Received <?= qty($receivedQty) ?> of <?= qty($orderedQty) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Material</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Remaining</th><th class="text-end">Unit price</th><th class="text-end">Line total</th></tr></thead>
                    <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No materials yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($item['material_name_snapshot'] ?: $item['material_name']) ?></td>
                            <td class="text-end"><?= qty($item['quantity_ordered']) ?> <span class="text-muted small"><?= e($item['order_unit_abbr'] ?? $item['material_unit_abbr'] ?? '') ?></span></td>
                            <td class="text-end"><?= qty($item['quantity_received']) ?> <span class="text-muted small"><?= e($item['order_unit_abbr'] ?? '') ?></span></td>
                            <td class="text-end"><?= qty($item['remaining']) ?> <span class="text-muted small"><?= e($item['order_unit_abbr'] ?? '') ?></span>
                                <?php if ($item['stock_remaining'] !== null && (int) ($item['unit_id'] ?? 0) !== (int) $item['material_unit_id']): ?>
                                    <div class="small text-muted">= <?= qty($item['stock_remaining']) ?> <?= e($item['material_unit_abbr'] ?? '') ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end amount"><?= money($item['unit_cost']) ?></td>
                            <td class="text-end amount"><?= money($item['line_total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="5" class="text-end">Subtotal</td><td class="text-end amount"><?= money($order['subtotal']) ?></td></tr>
                        <?php if ((float) $order['shipping_cost'] > 0): ?><tr><td colspan="5" class="text-end">Shipping / other</td><td class="text-end amount"><?= money($order['shipping_cost']) ?></td></tr><?php endif; ?>
                        <?php if ((float) $order['discount_amount'] > 0): ?><tr><td colspan="5" class="text-end">Discount</td><td class="text-end amount text-danger">- <?= money($order['discount_amount']) ?></td></tr><?php endif; ?>
                        <tr class="fw-semibold"><td colspan="5" class="text-end">Order total</td><td class="text-end amount"><?= money($order['total_amount']) ?></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <?php if ($canReceive): ?>
            <div class="card mb-3">
                <div class="card-header">Receive delivery</div>
                <div class="card-body">
                    <form method="post" action="<?= url('purchasing/receive-store') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="purchase_order_id" value="<?= (int) $order['id'] ?>">
                        <input type="hidden" name="submission_token" value="<?= e($receiptToken) ?>">
                        <div class="row g-2 mb-2">
                            <div class="col-sm-4">
                                <label class="form-label small mb-0">Received date</label>
                                <input type="date" name="received_date" class="form-control form-control-sm" value="<?= today() ?>">
                            </div>
                            <div class="col-sm-8">
                                <label class="form-label small mb-0">Notes</label>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Delivery reference, partial delivery, etc.">
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead><tr><th>Material</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Remaining</th><th style="width:130px">Receive now</th></tr></thead>
                                <tbody>
                                <?php foreach ($items as $item): ?>
                                    <?php if ($item['remaining'] > 0): ?>
                                        <tr>
                                            <td><?= e($item['material_name']) ?></td>
                                            <td class="text-end"><?= qty($item['quantity_ordered']) ?></td>
                                            <td class="text-end"><?= qty($item['quantity_received']) ?></td>
                                            <td class="text-end">
                                                <?= qty($item['remaining']) ?> <span class="text-muted small"><?= e($item['order_unit_abbr'] ?? '') ?></span>
                                                <?php if ($item['stock_remaining'] !== null && (int) ($item['unit_id'] ?? 0) !== (int) $item['material_unit_id']): ?>
                                                    <div class="small text-muted">= <?= qty($item['stock_remaining']) ?> <?= e($item['material_unit_abbr'] ?? '') ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($item['conversion_ok']): ?>
                                                    <input type="number" step="0.001" min="0" max="<?= e($item['remaining']) ?>" name="received[<?= (int) $item['id'] ?>]" class="form-control form-control-sm" value="0">
                                                <?php else: ?>
                                                    <span class="badge bg-danger">No conversion</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button class="btn btn-primary btn-sm">Record receipt</button>
                        <div class="form-text">Recording a receipt adds stock movements to the materials ledger and increases inventory once.</div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canEditItems && $hasRemaining): ?>
            <div class="card mb-3">
                <div class="card-header">Edit outstanding lines</div>
                <div class="card-body">
                    <p class="small text-muted">You can change the quantity and price of what has not been received yet. Already received quantities are locked.</p>
                    <?php foreach ($items as $item): ?>
                        <?php if ($item['remaining'] > 0): ?>
                            <div class="border rounded p-2 mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong><?= e($item['material_name']) ?></strong>
                                    <span class="small text-muted">Received <?= qty($item['quantity_received']) ?> <?= e($item['order_unit_abbr'] ?? '') ?></span>
                                </div>
                                <form method="post" action="<?= url('purchasing/item-update') ?>" class="row g-2 align-items-end">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <input type="hidden" name="purchase_order_id" value="<?= (int) $order['id'] ?>">
                                    <div class="col-6 col-sm-3">
                                        <label class="form-label small mb-0">Quantity</label>
                                        <input type="number" step="0.001" min="<?= e($item['quantity_received']) ?>" name="quantity" class="form-control form-control-sm" value="<?= e($item['quantity_ordered']) ?>">
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <label class="form-label small mb-0">Unit price</label>
                                        <input type="number" step="0.01" min="0" name="unit_cost" class="form-control form-control-sm" value="<?= number_format((float) $item['unit_cost'], 2, '.', '') ?>">
                                    </div>
                                    <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Save</button></div>
                                </form>
                                <?php if ((float) $item['quantity_received'] <= 0): ?>
                                    <form method="post" action="<?= url('purchasing/item-delete') ?>" class="mt-2" data-confirm="Remove this line?">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="purchase_order_id" value="<?= (int) $order['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger">Remove line</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-header">Receiving history</div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead><tr><th>Date</th><th>Received</th><th>By</th><th>Notes</th></tr></thead>
                    <tbody>
                    <?php if (empty($receipts)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No deliveries received yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($receipts as $receipt): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($receipt['received_date'])) ?><div class="small text-muted">#<?= (int) $receipt['id'] ?></div></td>
                            <td>
                                <?php foreach ($receipt['items'] as $line): ?>
                                    <div class="small"><?= e($line['material_name']) ?>:
                                        <?= qty($line['input_quantity'] ?? $line['quantity']) ?> <?= e($line['unit_abbr'] ?? '') ?>
                                        <?php if ($line['stock_unit_abbr'] && ($line['unit_abbr'] ?? '') !== $line['stock_unit_abbr']): ?>
                                            <span class="text-muted">= <?= qty($line['quantity']) ?> <?= e($line['stock_unit_abbr']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td class="small"><?= e($receipt['user_name'] ?? '—') ?></td>
                            <td class="small text-muted"><?= e($receipt['notes'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header">Purchase order</div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="small text-muted">Supplier</dt>
                    <dd>
                        <?php if ($supplier): ?>
                            <a href="<?= url('suppliers/view', ['id' => $supplier['id']]) ?>"><?= e($supplier['name']) ?></a>
                            <?php if ($supplier['contact_person'] || $supplier['phone']): ?>
                                <div class="small text-muted"><?= e(trim(($supplier['contact_person'] ?? '') . ' ' . ($supplier['phone'] ?? ''))) ?></div>
                            <?php endif; ?>
                            <?php if ($supplier['shopee_url'] || $supplier['tiktok_url'] || $supplier['website_url']): ?>
                                <div class="mt-1 text-nowrap">
                                    <?php if ($supplier['shopee_url']): ?><a href="<?= e($supplier['shopee_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">Shopee</a><?php endif; ?>
                                    <?php if ($supplier['tiktok_url']): ?><a href="<?= e($supplier['tiktok_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">TikTok</a><?php endif; ?>
                                    <?php if ($supplier['website_url']): ?><a href="<?= e($supplier['website_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">Website</a><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="small text-muted">Order date</dt><dd><?= e(human_date($order['order_date'])) ?></dd>
                    <dt class="small text-muted">Expected delivery</dt><dd><?= e(human_date($order['expected_date'])) ?></dd>
                    <?php if ($order['placed_at']): ?><dt class="small text-muted">Placed</dt><dd><?= e(human_date($order['placed_at'])) ?></dd><?php endif; ?>
                    <?php if ($order['status'] === 'cancelled'): ?>
                        <dt class="small text-muted">Cancelled</dt><dd><?= e(human_date($order['cancelled_at'])) ?><?= $order['cancelled_reason'] ? ' · ' . e($order['cancelled_reason']) : '' ?></dd>
                    <?php endif; ?>
                    <dt class="small text-muted">Notes</dt><dd><?= nl2br(e($order['notes'] ?? '—')) ?></dd>
                </dl>
            </div>
            <?php if ($order['status'] !== 'cancelled'): ?>
                <div class="card-body border-top">
                    <details>
                        <summary class="fw-semibold">Edit order details</summary>
                        <form method="post" action="<?= url('purchasing/update-header') ?>" class="row g-2 mt-2">
                            <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                            <div class="col-12">
                                <label class="form-label small mb-0">Supplier</label>
                                <select name="supplier_id" class="form-select form-select-sm">
                                    <option value="">Not specified</option>
                                    <?php foreach ($suppliers as $option): ?>
                                        <option value="<?= (int) $option['id'] ?>" <?= (int) $option['id'] === (int) $order['supplier_id'] ? 'selected' : '' ?>><?= e($option['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6"><label class="form-label small mb-0">Order date</label><input type="date" name="order_date" class="form-control form-control-sm" value="<?= e($order['order_date']) ?>"></div>
                            <div class="col-6"><label class="form-label small mb-0">Expected</label><input type="date" name="expected_date" class="form-control form-control-sm" value="<?= e($order['expected_date']) ?>"></div>
                            <div class="col-6"><label class="form-label small mb-0">Shipping</label><input type="number" step="0.01" min="0" name="shipping_cost" class="form-control form-control-sm" value="<?= number_format((float) $order['shipping_cost'], 2, '.', '') ?>"></div>
                            <div class="col-6"><label class="form-label small mb-0">Discount</label><input type="number" step="0.01" min="0" name="discount_amount" class="form-control form-control-sm" value="<?= number_format((float) $order['discount_amount'], 2, '.', '') ?>"></div>
                            <div class="col-12"><label class="form-label small mb-0">Notes</label><textarea name="notes" rows="2" class="form-control form-control-sm"><?= e($order['notes'] ?? '') ?></textarea></div>
                            <div class="col-12"><button class="btn btn-sm btn-primary">Save details</button></div>
                        </form>
                    </details>
                </div>
            <?php endif; ?>
        </div>

        <div class="card mb-3">
            <div class="card-header">Payments</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-6 text-muted">Order total</dt><dd class="col-6 text-end amount"><?= money($order['total_amount']) ?></dd>
                    <dt class="col-6 text-muted">Amount paid</dt><dd class="col-6 text-end amount"><?= money($paid) ?></dd>
                    <dt class="col-6 fw-semibold"><?= (float) $outstanding < -0.005 ? 'Credit' : 'Outstanding' ?></dt><dd class="col-6 text-end amount fw-semibold"><?= money(abs((float) $outstanding)) ?></dd>
                </dl>
            </div>
            <?php if ($supplier): ?>
                <div class="card-body border-top">
                    <form method="post" action="<?= url('purchasing/payment-store') ?>" class="row g-2">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="purchase_order_id" value="<?= (int) $order['id'] ?>">
                        <input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
                        <input type="hidden" name="submission_token" value="<?= e($paymentToken) ?>">
                        <div class="col-6"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small mb-0">Date</label><input type="date" name="payment_date" class="form-control form-control-sm" value="<?= today() ?>"></div>
                        <div class="col-6"><label class="form-label small mb-0">Account</label>
                            <select name="account_id" class="form-select form-select-sm" required>
                                <option value="">Select…</option>
                                <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6"><label class="form-label small mb-0">Method</label><input type="text" name="payment_method" class="form-control form-control-sm" placeholder="Cash, GCash…"></div>
                        <div class="col-12"><input type="text" name="reference" class="form-control form-control-sm" placeholder="Reference (optional)"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary w-100">Record payment</button></div>
                    </form>
                    <div class="form-text">A payment is recorded once in the money ledger. Receiving stock does not create an expense.</div>
                </div>
            <?php endif; ?>
            <?php if (!empty($payments)): ?>
                <div class="table-responsive border-top">
                    <table class="table table-sm mb-0">
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr class="<?= $payment['is_void'] ? 'text-decoration-line-through text-muted' : '' ?>">
                                <td>
                                    <div><?= money($payment['amount']) ?> · <?= e(human_date($payment['payment_date'])) ?></div>
                                    <div class="small text-muted"><?= e($payment['account_name'] ?? '') ?><?= $payment['payment_method'] ? ' · ' . e($payment['payment_method']) : '' ?><?= $payment['reference'] ? ' · ' . e($payment['reference']) : '' ?></div>
                                </td>
                                <td class="text-end">
                                    <?php if ($payment['is_void']): ?>
                                        <span class="badge bg-secondary">Void</span>
                                    <?php else: ?>
                                        <details>
                                            <summary class="small text-danger">Void</summary>
                                            <form method="post" action="<?= url('purchasing/payment-void') ?>" class="mt-1 d-flex gap-1">
                                                <?= Csrf::field() ?>
                                                <input type="hidden" name="id" value="<?= (int) $payment['id'] ?>">
                                                <input type="hidden" name="purchase_order_id" value="<?= (int) $order['id'] ?>">
                                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" required style="min-width:90px">
                                                <button class="btn btn-sm btn-outline-danger">OK</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($canEditItems): ?>
            <div class="card">
                <div class="card-header">Add a material</div>
                <div class="card-body">
                    <form method="post" action="<?= url('purchasing/item-store') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="purchase_order_id" value="<?= (int) $order['id'] ?>">
                        <div class="mb-2">
                            <label class="form-label small mb-0">Material</label>
                            <select name="material_id" id="po-material" class="form-select form-select-sm" required>
                                <option value="">Select…</option>
                                <?php foreach ($materials as $material): ?>
                                    <option value="<?= (int) $material['id'] ?>" data-unit="<?= (int) ($material['unit_id'] ?? 0) ?>"><?= e($material['name']) ?><?= $material['unit_abbr'] ? ' (' . e($material['unit_abbr']) . ')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="small text-muted" id="po-material-hint"></div>
                        </div>
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label small mb-0">Quantity</label><input type="number" step="0.001" min="0.001" name="quantity" class="form-control form-control-sm" required></div>
                            <div class="col-6"><label class="form-label small mb-0">Unit</label>
                                <select name="unit_id" id="po-unit" class="form-select form-select-sm">
                                    <?php foreach ($units as $unit): ?><option value="<?= (int) $unit['id'] ?>"><?= e($unit['abbreviation']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12"><label class="form-label small mb-0">Unit price</label><input type="number" step="0.01" min="0" name="unit_cost" class="form-control form-control-sm" value="0.00"></div>
                        </div>
                        <button class="btn btn-sm btn-primary w-100 mt-2">Add material</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const meta = <?= json_encode($materialMeta, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const material = document.getElementById('po-material');
    const unit = document.getElementById('po-unit');
    const hint = document.getElementById('po-material-hint');
    if (!material || !unit) return;
    material.addEventListener('change', function () {
        const info = meta[material.value];
        if (!info) { hint.textContent = ''; return; }
        unit.value = info.unit_id;
        hint.textContent = info.suppliers && info.suppliers.length
            ? 'Previously from: ' + info.suppliers.map(function (s) { return s.supplier_name; }).join(', ')
            : '';
    });
})();
</script>

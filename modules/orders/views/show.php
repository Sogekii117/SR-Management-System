<?php
use App\Core\Csrf;
$ps = payment_status($order);
$balance = balance_of($order);
$cancelled = $order['status'] === 'cancelled';
$overdue = !empty($order['due_date']) && $order['due_date'] < today() && $balance > 0 && !in_array($order['status'], ['cancelled', 'completed'], true);
$canManageItems = in_array($order['status'], ['pending', 'confirmed'], true);
$reasonRequired = static fn (string $target): bool => $target === 'cancelled'
    || ($target === 'confirmed' && $order['status'] === 'completed')
    || ($target === 'pending' && $order['status'] === 'cancelled');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <span class="me-1">
            <strong><?= e($order['order_number']) ?></strong>
            <?php if (!empty($order['order_name'])): ?><span class="text-muted">· <?= e($order['order_name']) ?></span><?php endif; ?>
        </span>
        <span class="badge bg-<?= badge_class($order['status']) ?>"><?= e(status_label($order['status'])) ?></span>
        <span class="badge bg-<?= badge_class($ps) ?>">Payment: <?= e(status_label($ps)) ?></span>
        <?php if ($overdue): ?><span class="badge bg-danger">Overdue</span><?php endif; ?>
        <?php if (($productionSummary['total'] ?? 0) > 0): ?>
            <span class="badge bg-<?= $productionSummary['is_complete'] ? 'success' : 'info' ?>">
                Production: <?= (int) $productionSummary['completed'] ?>/<?= (int) $productionSummary['total'] ?><?= $productionSummary['is_complete'] ? ' complete' : '' ?>
            </span>
        <?php endif; ?>
        <?php if ($order['channel_name']): ?><span class="badge bg-light text-dark border"><?= e($order['channel_name']) ?></span><?php endif; ?>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= url('orders/edit', ['id' => $order['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit order</a>
        <?php if ($transitions): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#status-box">Change status</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($cancelled): ?>
    <div class="alert alert-danger py-2 small">
        Cancelled <?= e(human_date($order['cancelled_at'])) ?> · <?= e($order['cancel_reason'] ?? '') ?>.
        Records and payments are kept for history.
    </div>
<?php endif; ?>

<?php if ($transitions): ?>
    <div class="collapse mb-3" id="status-box">
        <form method="post" action="<?= url('orders/status') ?>" class="card card-body" data-confirm="Change this order's status?">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
            <div class="row g-2 align-items-end">
                <div class="col-sm-4">
                    <label class="form-label">New status</label>
                    <select name="status" class="form-select form-select-sm">
                        <?php foreach ($transitions as $target): ?>
                            <option value="<?= e($target) ?>"><?= e(status_label($target)) ?><?= $reasonRequired($target) ? ' (reason required)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Reason / note</label>
                    <input type="text" name="reason" class="form-control form-control-sm" maxlength="255" placeholder="Required when cancelling or reopening">
                </div>
                <div class="col-sm-2"><button class="btn btn-sm btn-primary w-100">Apply</button></div>
            </div>
            <div class="form-text mt-2">
                Allowed now from <?= e(status_label($order['status'])) ?>:
                <?= e(implode(', ', array_map('status_label', $transitions))) ?>.
                Production status is managed in the Production module.
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Order items</span>
                <?php if ($canManageItems): ?><a href="<?= url('orders/edit', ['id' => $order['id']]) ?>" class="small">Add / edit items</a><?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Discount</th><th class="text-end">Line total</th><th>Production</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                                <?php if (!empty($item['variant_name'])): ?><div class="small text-muted">Variant: <?= e($item['variant_name']) ?></div><?php endif; ?>
                                <?php if (!empty($item['notes'])): ?><div class="small text-muted">Specs: <?= e($item['notes']) ?></div><?php endif; ?>
                                <div class="small text-muted">List price at time: <?= money($item['calculated_unit_price']) ?></div>
                                <?php if ($item['estimated_unit_cost'] !== null): ?>
                                    <?php $itemMargin = (float) $item['final_unit_price'] > 0 && (float) $item['estimated_unit_cost'] > 0
                                        ? (((float) $item['final_unit_price'] - (float) $item['estimated_unit_cost']) / (float) $item['final_unit_price'] * 100)
                                        : null; ?>
                                    <div class="small text-muted">Est. cost: <?= money($item['estimated_unit_cost']) ?><?= $itemMargin !== null ? ' · margin ' . number_format($itemMargin, 1) . '%' : '' ?></div>
                                <?php endif; ?>
                                <?php if (!empty($item['price_adjustment_reason'])): ?><div class="small text-muted">Price note: <?= e($item['price_adjustment_reason']) ?></div><?php endif; ?>
                            </td>
                            <td class="text-end"><?= qty($item['quantity']) ?></td>
                            <td class="text-end amount"><?= money($item['final_unit_price']) ?></td>
                            <td class="text-end amount"><?= money($item['line_discount']) ?></td>
                            <td class="text-end amount fw-semibold"><?= money($item['line_total']) ?></td>
                            <td>
                                <?php if ($item['job_reference']): ?>
                                    <a href="<?= url('production/view', ['id' => $item['production_id']]) ?>" class="small"><?= e($item['job_reference']) ?></a>
                                    <div><span class="badge bg-<?= badge_class($item['production_status']) ?>"><?= e(status_label($item['production_status'])) ?></span></div>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                                <?php if ($canManageItems): ?>
                                    <div><a href="<?= url('orders/item-edit', ['id' => $item['id']]) ?>" class="small">Edit item</a></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Estimated material requirements</div>
            <?php
                $shortage = max(0.0, (float) $requiredTotal - (float) $reservedTotal);
            ?>
            <?php if (!empty($requirements)): ?>
                <div class="card-body border-bottom">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small">
                            Reserved <strong><?= qty($reservedTotal) ?></strong> of <strong><?= qty($requiredTotal) ?></strong> required.
                            <?php if ($shortage > 0.0001): ?>
                                <span class="text-danger">Short <?= qty($shortage) ?>.</span>
                            <?php else: ?>
                                <span class="text-success">Fully reserved.</span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <?php if (!$cancelled): ?>
                                <form method="post" action="<?= url('orders/reserve') ?>" class="m-0">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                                    <button class="btn btn-sm btn-outline-primary">Reserve / sync materials</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($reservedTotal > 0): ?>
                                <form method="post" action="<?= url('orders/release-reservations') ?>" class="d-flex gap-1" data-confirm="Release active reservations for this order?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="Release reason" style="max-width:170px">
                                    <button class="btn btn-sm btn-outline-warning">Release</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (empty($requirements)): ?>
                <div class="card-body text-muted small">
                    No recipe is defined for the ordered products, so no material requirements were calculated.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr>
                            <th>Item</th><th>Material</th><th class="text-end">Required</th>
                            <th class="text-end">Reserved</th><th class="text-end">Issued</th>
                            <th class="text-end">On hand</th><th class="text-end">Available</th><th>Status</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($requirements as $req): ?>
                            <?php
                                $shortage = max(0, (float) $req['outstanding'] - (float) $req['available']);
                                if ((int) $req['conversion_missing'] === 1) { $state = ['danger', 'Needs unit conversion']; }
                                elseif ((float) $req['issued_quantity'] + 0.0001 >= (float) $req['required_quantity']) { $state = ['success', 'Issued']; }
                                elseif ((float) $req['reserved_quantity'] + 0.0001 >= (float) $req['required_quantity']) { $state = ['info', 'Reserved']; }
                                elseif ((float) $req['reserved_quantity'] > 0) { $state = ['warning', 'Partially reserved']; }
                                else { $state = ['secondary', 'Not reserved']; }
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= e($req['product_name']) ?></div>
                                    <?php if ($req['variant_name']): ?><div class="small text-muted"><?= e($req['variant_name']) ?></div><?php endif; ?>
                                </td>
                                <td>
                                    <?= e($req['material_name']) ?>
                                    <?php if ((float) $req['recipe_quantity'] > 0): ?>
                                        <div class="small text-muted"><?= qty($req['recipe_quantity']) ?> <?= e($req['recipe_unit_abbr'] ?? '') ?> / unit</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= qty($req['required_quantity']) ?> <span class="text-muted small"><?= e($req['stock_unit_abbr'] ?? '') ?></span></td>
                                <td class="text-end"><?= qty($req['reserved_quantity']) ?></td>
                                <td class="text-end"><?= qty($req['issued_quantity']) ?></td>
                                <td class="text-end text-muted"><?= qty($req['on_hand']) ?></td>
                                <td class="text-end"><?= qty($req['available']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $state[0] ?>"><?= e($state[1]) ?></span>
                                    <?php if ($shortage > 0): ?><div class="small text-danger">Short <?= qty($shortage) ?></div><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Payments</span>
                <span class="small text-muted">Balance: <strong><?= money($balance) ?></strong></span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Date</th><th>Account</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No payments yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($payments as $payment): ?>
                        <tr class="<?= $payment['is_void'] ? 'text-muted' : '' ?>">
                            <td class="text-nowrap"><?= e(human_date($payment['paid_at'])) ?></td>
                            <td><?= e($payment['account_name'] ?? '—') ?></td>
                            <td><?= e(status_label($payment['method'])) ?></td>
                            <td class="small"><?= e($payment['reference_number'] ?? '—') ?></td>
                            <td class="text-end amount <?= $payment['is_void'] ? 'text-decoration-line-through' : '' ?>"><?= money($payment['amount']) ?></td>
                            <td>
                                <?php if ($payment['is_void']): ?>
                                    <span class="badge bg-secondary">Void</span>
                                    <div class="small text-muted"><?= e($payment['void_reason'] ?? '') ?></div>
                                <?php else: ?>
                                    <span class="badge bg-success">Posted</span>
                                    <details class="small mt-1">
                                        <summary class="text-danger" style="cursor:pointer">Void / refund</summary>
                                        <form method="post" action="<?= url('orders/payment-void') ?>" class="mt-1" data-confirm="Void this payment and reverse its financial transaction?">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $payment['id'] ?>">
                                            <input type="text" name="void_reason" class="form-control form-control-sm mb-1" placeholder="Reason" required>
                                            <button class="btn btn-sm btn-outline-danger">Confirm void</button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                                <?php if ($payment['notes']): ?><div class="small text-muted"><?= e($payment['notes']) ?></div><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!$cancelled && $balance > 0.004): ?>
                <div class="card-body border-top">
                    <form method="post" action="<?= url('orders/payment-store') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <input type="hidden" name="submission_token" value="<?= e($paymentToken) ?>">
                        <div class="row g-2 align-items-end">
                            <div class="col-sm-2">
                                <label class="form-label small mb-0">Amount</label>
                                <input type="number" step="0.01" min="0.01" max="<?= e((string) $balance) ?>" name="amount" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-sm-3">
                                <label class="form-label small mb-0">Account</label>
                                <select name="account_id" class="form-select form-select-sm" required>
                                    <option value="">Select…</option>
                                    <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-2">
                                <label class="form-label small mb-0">Method</label>
                                <select name="method" class="form-select form-select-sm">
                                    <?php foreach ($methods as $method): ?><option value="<?= e($method) ?>"><?= e(status_label($method)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-2">
                                <label class="form-label small mb-0">Date</label>
                                <input type="date" name="paid_at" class="form-control form-control-sm" value="<?= today() ?>">
                            </div>
                            <div class="col-sm-3">
                                <label class="form-label small mb-0">Reference no. <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="text" name="reference_number" class="form-control form-control-sm" maxlength="100">
                            </div>
                            <div class="col-sm-9">
                                <label class="form-label small mb-0">Notes</label>
                                <input type="text" name="notes" class="form-control form-control-sm" maxlength="255">
                            </div>
                            <div class="col-sm-3">
                                <button class="btn btn-sm btn-primary w-100">Add payment</button>
                            </div>
                        </div>
                        <div class="form-text mt-2">This creates the payment, its financial transaction and triggers money allocation atomically.</div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Customer</span>
                <?php if ($order['customer_id']): ?><a href="<?= url('customers/view', ['id' => $order['customer_id']]) ?>" class="small">Open</a><?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($order['customer_id']): ?>
                    <div class="fw-semibold"><?= e($order['customer_name']) ?></div>
                    <div class="small text-muted"><?= e($order['customer_contact'] ?? 'No contact number') ?></div>
                    <?php if (!empty($order['customer_email'])): ?><div class="small text-muted"><?= e($order['customer_email']) ?></div><?php endif; ?>
                    <?php if (!empty($order['customer_address'])): ?><div class="small text-muted"><?= e($order['customer_address']) ?></div><?php endif; ?>
                <?php else: ?>
                    <span class="text-muted">Walk-in / no customer</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">Summary</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-1"><span class="text-muted">Order date</span><span><?= e(human_date($order['order_date'])) ?></span></div>
                <div class="d-flex justify-content-between mb-1"><span class="text-muted">Due date</span><span class="<?= $overdue ? 'text-danger fw-semibold' : '' ?>"><?= e(human_date($order['due_date'])) ?></span></div>
                <hr>
                <div class="d-flex justify-content-between mb-1"><span class="text-muted">Subtotal</span><span class="amount"><?= money($order['subtotal']) ?></span></div>
                <div class="d-flex justify-content-between mb-1"><span class="text-muted">Discount</span><span class="amount">− <?= money($order['discount']) ?></span></div>
                <div class="d-flex justify-content-between mb-1 fw-semibold"><span>Total</span><span class="amount"><?= money($order['total_amount']) ?></span></div>
                <div class="d-flex justify-content-between mb-1"><span class="text-muted">Paid</span><span class="amount"><?= money($order['amount_paid']) ?></span></div>
                <div class="d-flex justify-content-between fw-semibold"><span>Balance</span><span class="amount"><?= money($balance) ?></span></div>
                <?php if ($order['notes']): ?><hr><div class="small text-muted">Notes</div><div class="small"><?= nl2br(e($order['notes'])) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-header">Order history</div>
            <div class="card-body">
                <?php if (empty($history)): ?>
                    <p class="text-muted small mb-0">No activity recorded for this order yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-0">
                        <?php foreach ($history as $entry): ?>
                            <li class="mb-2 pb-2 border-bottom">
                                <div class="fw-semibold"><?= e(ucfirst(str_replace('_', ' ', $entry['action']))) ?></div>
                                <?php if ($entry['details']): ?><div class="text-muted"><?= e($entry['details']) ?></div><?php endif; ?>
                                <div class="text-muted"><?= e(date('M j, Y g:i A', strtotime($entry['created_at']))) ?><?= $entry['user_name'] ? ' · ' . e($entry['user_name']) : '' ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

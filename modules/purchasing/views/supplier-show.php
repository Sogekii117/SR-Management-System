<?php
use App\Core\Csrf;
$hasLinks = $supplier['shopee_url'] || $supplier['tiktok_url'] || $supplier['website_url'];
$balanceIsCredit = (float) $balance < -0.005;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= url('suppliers') ?>" class="small text-decoration-none">&larr; All suppliers</a>
        <h2 class="h5 mb-0 mt-1">
            <?= e($supplier['name']) ?>
            <span class="badge bg-<?= $supplier['is_active'] ? 'success' : 'secondary' ?> align-middle"><?= $supplier['is_active'] ? 'Active' : 'Archived' ?></span>
        </h2>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('suppliers/edit', ['id' => $supplier['id']]) ?>" class="btn btn-outline-secondary btn-sm">Edit</a>
        <form method="post" action="<?= url('suppliers/archive') ?>" class="d-inline" data-confirm="<?= $supplier['is_active'] ? 'Archive this supplier? Purchase history is kept.' : 'Restore this supplier?' ?>">
            <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $supplier['id'] ?>">
            <button class="btn btn-sm btn-outline-<?= $supplier['is_active'] ? 'danger' : 'success' ?>"><?= $supplier['is_active'] ? 'Archive' : 'Restore' ?></button>
        </form>
    </div>
</div>

<div class="row g-3 mb-1">
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-label">Purchase orders</div><div class="stat-value"><?= count($orders) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-label">Outstanding POs</div><div class="stat-value"><?= (int) $openOrders ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-label">Received value</div><div class="stat-value"><?= money($receivedValue) ?></div><div class="stat-hint">Actual received materials</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-label"><?= $balanceIsCredit ? 'Credit' : 'Balance' ?></div><div class="stat-value"><?= money(abs((float) $balance)) ?></div><div class="stat-hint"><?= $balanceIsCredit ? 'Payments exceed received value (supplier credit)' : 'Received value − payments' ?></div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header">Supplier information</div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="small text-muted">Contact person</dt><dd><?= e($supplier['contact_person'] ?? '—') ?></dd>
                    <dt class="small text-muted">Phone</dt><dd><?= e($supplier['phone'] ?? '—') ?></dd>
                    <dt class="small text-muted">Email</dt><dd><?= e($supplier['email'] ?? '—') ?></dd>
                    <dt class="small text-muted">Address</dt><dd><?= nl2br(e($supplier['address'] ?? '—')) ?></dd>
                    <dt class="small text-muted">Notes</dt><dd><?= nl2br(e($supplier['notes'] ?? '—')) ?></dd>
                </dl>
                <?php if ($hasLinks): ?>
                    <div class="mt-2 text-nowrap">
                        <?php if ($supplier['shopee_url']): ?><a href="<?= e($supplier['shopee_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">Shopee</a><?php endif; ?>
                        <?php if ($supplier['tiktok_url']): ?><a href="<?= e($supplier['tiktok_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">TikTok</a><?php endif; ?>
                        <?php if ($supplier['website_url']): ?><a href="<?= e($supplier['website_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary me-1">Website</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Materials supplied</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <tbody>
                    <?php if (empty($supplierMaterials)): ?>
                        <tr><td class="text-center text-muted py-3">No materials linked yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($supplierMaterials as $link): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($link['material_name']) ?></div>
                                <?php if ($link['supplier_material_name']): ?><div class="small text-muted">Their name: <?= e($link['supplier_material_name']) ?></div><?php endif; ?>
                                <div class="small text-muted">
                                    <?= $link['last_price'] !== null ? 'Last price ' . money($link['last_price']) : 'No price yet' ?>
                                    <?= $link['purchase_unit_abbr'] ? ' / ' . e($link['purchase_unit_abbr']) : '' ?>
                                </div>
                            </td>
                            <td class="text-end">
                                <form method="post" action="<?= url('suppliers/material-delete') ?>" data-confirm="Remove this link?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $link['id'] ?>">
                                    <input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">×</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-body border-top">
                <details>
                    <summary class="fw-semibold">Link a material</summary>
                    <form method="post" action="<?= url('suppliers/material-store') ?>" class="row g-2 mt-2">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
                        <div class="col-12">
                            <label class="form-label small mb-0">Material</label>
                            <select name="material_id" class="form-select form-select-sm" required>
                                <option value="">Select…</option>
                                <?php foreach ($materials as $material): ?><option value="<?= (int) $material['id'] ?>"><?= e($material['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label small mb-0">Their material name (optional)</label><input type="text" name="supplier_material_name" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small mb-0">Last price</label><input type="number" step="0.01" min="0" name="last_price" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small mb-0">Purchase unit</label>
                            <select name="purchase_unit_id" class="form-select form-select-sm">
                                <option value="">Stock unit</option>
                                <?php foreach ($units as $unit): ?><option value="<?= (int) $unit['id'] ?>"><?= e($unit['abbreviation']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Notes (optional)"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save link</button></div>
                    </form>
                </details>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Purchase orders</span>
                <a href="<?= url('purchasing/create') ?>" class="btn btn-sm btn-outline-secondary">New purchase order</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>PO #</th><th>Ordered</th><th>Expected</th><th class="text-end">Total</th><th class="text-end">Received</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No purchase orders yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><a href="<?= url('purchasing/view', ['id' => $order['id']]) ?>"><?= e($order['po_number']) ?></a></td>
                            <td><?= e(human_date($order['order_date'])) ?></td>
                            <td><?= e(human_date($order['expected_date'])) ?></td>
                            <td class="text-end amount"><?= money($order['total_amount']) ?></td>
                            <td class="text-end"><?= qty($order['received_qty']) ?> / <?= qty($order['ordered_qty']) ?></td>
                            <td><span class="badge bg-<?= badge_class($order['status']) ?>"><?= e(purchase_status_label($order['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Recent purchases</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Date</th><th>PO #</th><th>Material</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Received</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($recentPurchases)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">No purchases yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($recentPurchases as $row): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($row['order_date'])) ?></td>
                            <td><a href="<?= url('purchasing/view', ['id' => $row['purchase_order_id']]) ?>"><?= e($row['po_number']) ?></a></td>
                            <td><?= e($row['material_name_snapshot'] ?: $row['current_material_name']) ?></td>
                            <td class="text-end"><?= qty($row['quantity_ordered']) ?> <span class="text-muted small"><?= e($row['order_unit_abbr'] ?? '') ?></span></td>
                            <td class="text-end amount"><?= money($row['unit_cost']) ?></td>
                            <td class="text-end"><?= qty($row['quantity_received']) ?></td>
                            <td><span class="badge bg-<?= badge_class($row['po_status']) ?>"><?= e(purchase_status_label($row['po_status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Payments</span>
                <span class="small text-muted">Paid <?= money($paidTotal) ?></span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= url('purchasing/payment-store') ?>" class="row g-2">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
                    <input type="hidden" name="submission_token" value="<?= e($paymentToken) ?>">
                    <div class="col-sm-6">
                        <label class="form-label small mb-0">Purchase order (optional)</label>
                        <select name="purchase_order_id" class="form-select form-select-sm">
                            <option value="">General supplier payment</option>
                            <?php foreach ($orders as $order): ?>
                                <option value="<?= (int) $order['id'] ?>"><?= e($order['po_number']) ?> · <?= money($order['total_amount']) ?> · <?= e(purchase_status_label($order['status'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-3"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required></div>
                    <div class="col-sm-3"><label class="form-label small mb-0">Date</label><input type="date" name="payment_date" class="form-control form-control-sm" value="<?= today() ?>"></div>
                    <div class="col-sm-6"><label class="form-label small mb-0">Account</label>
                        <select name="account_id" class="form-select form-select-sm" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-3"><label class="form-label small mb-0">Method</label><input type="text" name="payment_method" class="form-control form-control-sm" placeholder="Cash, GCash…"></div>
                    <div class="col-sm-3"><label class="form-label small mb-0">Reference</label><input type="text" name="reference" class="form-control form-control-sm"></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary">Record payment</button></div>
                </form>
            </div>
            <?php if (!empty($payments)): ?>
                <div class="table-responsive border-top">
                    <table class="table table-sm mb-0">
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr class="<?= $payment['is_void'] ? 'text-decoration-line-through text-muted' : '' ?>">
                                <td>
                                    <div><?= money($payment['amount']) ?> · <?= e(human_date($payment['payment_date'])) ?></div>
                                    <div class="small text-muted"><?= e($payment['account_name'] ?? '') ?><?= $payment['po_number'] ? ' · ' . e($payment['po_number']) : '' ?><?= $payment['payment_method'] ? ' · ' . e($payment['payment_method']) : '' ?></div>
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
                                                <input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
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
    </div>
</div>

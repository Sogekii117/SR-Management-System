<?php
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <span class="text-muted small">What you actually bought, per material. Prices in different purchase units are compared per stock unit.</span>
</div>

<form method="get" action="<?= e(BASE_URL . '/index.php') ?>" class="mb-3">
    <input type="hidden" name="r" value="purchasing/history">
    <div class="d-flex gap-2" style="max-width:520px">
        <select name="material_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="0">All materials</option>
            <?php foreach ($materials as $material): ?>
                <option value="<?= (int) $material['id'] ?>" <?= (int) $materialId === (int) $material['id'] ? 'selected' : '' ?>><?= e($material['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($materialId > 0): ?><a href="<?= url('purchasing/history') ?>" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
    </div>
</form>

<?php if (!empty($stats)): ?>
    <div class="row g-3 mb-4">
        <?php foreach ($stats as $stat): ?>
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="fw-semibold mb-2"><?= e($stat['material_name']) ?> <span class="small text-muted">per <?= e($stat['stock_unit_abbr'] ?: 'stock unit') ?></span></div>
                        <div class="row g-2 small">
                            <div class="col-6"><span class="text-muted d-block">Last</span><span class="amount fw-semibold"><?= $stat['last'] !== null ? money($stat['last']) : '—' ?></span></div>
                            <div class="col-6"><span class="text-muted d-block">Previous</span><span class="amount"><?= $stat['previous'] !== null ? money($stat['previous']) : '—' ?></span></div>
                            <div class="col-6"><span class="text-muted d-block">Lowest</span><span class="amount amount-pos"><?= $stat['lowest'] !== null ? money($stat['lowest']) : '—' ?></span></div>
                            <div class="col-6"><span class="text-muted d-block">Highest</span><span class="amount amount-neg"><?= $stat['highest'] !== null ? money($stat['highest']) : '—' ?></span></div>
                        </div>
                        <div class="small text-muted mt-2"><?= (int) $stat['count'] ?> priced purchase line(s).</div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Supplier</th><th>PO #</th><th>Material</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Per stock unit</th><th class="text-end">Total</th><th class="text-end">Received</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No purchase records yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="text-nowrap"><?= e(human_date($row['order_date'])) ?></td>
                    <td><?= e($row['supplier_name'] ?? '—') ?></td>
                    <td><a href="<?= url('purchasing/view', ['id' => $row['purchase_order_id']]) ?>"><?= e($row['po_number']) ?></a></td>
                    <td><?= e($row['material_name']) ?></td>
                    <td class="text-end"><?= qty($row['quantity_ordered']) ?> <span class="text-muted small"><?= e($row['order_unit_abbr'] ?? '') ?></span></td>
                    <td class="text-end amount"><?= money($row['unit_cost']) ?></td>
                    <td class="text-end amount">
                        <?= $row['normalized_price'] !== null ? money($row['normalized_price']) : '—' ?>
                        <span class="text-muted small">/ <?= e($row['material_unit_abbr'] ?? '') ?></span>
                    </td>
                    <td class="text-end amount"><?= money($row['line_total']) ?></td>
                    <td class="text-end"><?= qty($row['quantity_received']) ?></td>
                    <td><span class="badge bg-<?= badge_class($row['po_status']) ?>"><?= e(purchase_status_label($row['po_status'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="form-text mt-2">"Per stock unit" divides the price by the material-specific conversion so a price per pack and a price per sheet can be compared fairly. Rows without a configured conversion show "—".</div>

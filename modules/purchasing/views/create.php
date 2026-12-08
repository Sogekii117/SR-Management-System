<?php
use App\Core\Csrf;
$initialRows = $prefillItems ?: [[]];
?>
<div class="card">
    <div class="card-body">
        <form method="post" action="<?= url('purchasing/store') ?>" id="po-form">
            <?= Csrf::field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Supplier</label>
                    <select name="supplier_id" class="form-select" id="po-supplier">
                        <option value="">Not specified</option>
                        <?php foreach ($suppliers as $supplier): ?>
                            <option value="<?= (int) $supplier['id'] ?>"
                                data-shopee="<?= e($supplier['shopee_url'] ?? '') ?>"
                                data-tiktok="<?= e($supplier['tiktok_url'] ?? '') ?>"
                                data-website="<?= e($supplier['website_url'] ?? '') ?>"><?= e($supplier['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="mt-1" id="supplier-links"></div>
                    <div class="form-text">You can still order without a supplier, but it is recommended.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label required">Order date</label>
                    <input type="date" name="order_date" class="form-control" value="<?= today() ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Expected delivery</label>
                    <input type="date" name="expected_date" class="form-control">
                </div>
            </div>

            <hr class="my-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 mb-0">Materials</h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="add-row">Add material</button>
            </div>
            <div class="table-responsive">
                <table class="table align-middle" id="items-table">
                    <thead><tr><th style="min-width:220px">Material</th><th style="width:110px">Unit</th><th style="width:120px">Quantity</th><th style="width:140px">Unit price</th><th class="text-end" style="width:120px">Line total</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($initialRows as $row): ?>
                        <tr class="item-row">
                            <td>
                                <select name="material_id[]" class="form-select form-select-sm material-select">
                                    <option value="">Select…</option>
                                    <?php foreach ($materials as $material): ?>
                                        <option value="<?= (int) $material['id'] ?>" <?= (int) ($row['material_id'] ?? 0) === (int) $material['id'] ? 'selected' : '' ?>><?= e($material['name']) ?><?= $material['unit_abbr'] ? ' (' . e($material['unit_abbr']) . ')' : '' ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="small text-muted supplier-hint"></div>
                            </td>
                            <td>
                                <select name="unit_id[]" class="form-select form-select-sm unit-select">
                                    <?php foreach ($units as $unit): ?>
                                        <option value="<?= (int) $unit['id'] ?>" <?= (int) ($row['unit_id'] ?? 0) === (int) $unit['id'] ? 'selected' : '' ?>><?= e($unit['abbreviation']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="number" step="0.001" min="0" name="quantity[]" class="form-control form-control-sm qty-input" value="<?= $row ? e(qty($row['quantity'] ?? 0)) : '' ?>"></td>
                            <td><input type="number" step="0.01" min="0" name="unit_cost[]" class="form-control form-control-sm price-input" value="<?= $row ? number_format((float) ($row['unit_cost'] ?? 0), 2, '.', '') : '0.00' ?>"></td>
                            <td class="text-end amount line-total">0.00</td>
                            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-row">×</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-4">
                    <label class="form-label">Shipping / other charges</label>
                    <input type="number" step="0.01" min="0" name="shipping_cost" class="form-control" value="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Discount</label>
                    <input type="number" step="0.01" min="0" name="discount_amount" class="form-control" value="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optional">
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <button name="action" value="draft" class="btn btn-outline-secondary">Save as draft</button>
                <button name="action" value="place" class="btn btn-primary">Place order</button>
                <a href="<?= url('purchasing') ?>" class="btn btn-link">Cancel</a>
                <div class="ms-auto text-end">
                    <div class="small text-muted">Order total</div>
                    <div class="fs-5 fw-bold" id="order-total">0.00</div>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const meta = <?= json_encode($materialMeta, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const table = document.querySelector('#items-table tbody');
    const money = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function recalc() {
        let subtotal = 0;
        table.querySelectorAll('.item-row').forEach(function (row) {
            const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
            const price = parseFloat(row.querySelector('.price-input').value) || 0;
            const total = qty * price;
            subtotal += total;
            row.querySelector('.line-total').textContent = money.format(total);
        });
        const shipping = parseFloat(document.querySelector('[name="shipping_cost"]').value) || 0;
        const discount = parseFloat(document.querySelector('[name="discount_amount"]').value) || 0;
        document.getElementById('order-total').textContent = money.format(Math.max(0, subtotal + shipping - discount));
    }

    function applyMaterial(row) {
        const select = row.querySelector('.material-select');
        const info = meta[select.value];
        const hint = row.querySelector('.supplier-hint');
        if (!info) { hint.textContent = ''; return; }
        row.querySelector('.unit-select').value = info.unit_id;
        if (info.suppliers && info.suppliers.length) {
            hint.textContent = 'From: ' + info.suppliers.map(function (s) {
                return s.supplier_name + (s.last_price !== null ? ' (' + money.format(s.last_price) + (s.unit_abbr ? ' / ' + s.unit_abbr : '') + ')' : '');
            }).join(', ');
        } else {
            hint.textContent = '';
        }
    }

    table.addEventListener('input', recalc);
    table.addEventListener('change', function (event) {
        if (event.target.classList.contains('material-select')) {
            applyMaterial(event.target.closest('.item-row'));
        }
    });
    table.addEventListener('click', function (event) {
        if (event.target.classList.contains('remove-row')) {
            if (table.querySelectorAll('.item-row').length > 1) {
                event.target.closest('.item-row').remove();
                recalc();
            }
        }
    });
    document.getElementById('add-row').addEventListener('click', function () {
        const last = table.querySelector('.item-row:last-child');
        const clone = last.cloneNode(true);
        clone.querySelectorAll('input').forEach(function (input) {
            input.value = input.classList.contains('price-input') ? '0.00' : '';
        });
        clone.querySelector('.material-select').value = '';
        clone.querySelector('.supplier-hint').textContent = '';
        table.appendChild(clone);
    });
    document.querySelector('[name="shipping_cost"]').addEventListener('input', recalc);
    document.querySelector('[name="discount_amount"]').addEventListener('input', recalc);

    table.querySelectorAll('.item-row').forEach(function (row) {
        if (row.querySelector('.material-select').value) applyMaterial(row);
    });
    recalc();
})();
</script>

<script>
(function () {
    const supplier = document.getElementById('po-supplier');
    const container = document.getElementById('supplier-links');
    if (!supplier || !container) return;
    const sources = [['Shopee', 'data-shopee'], ['TikTok', 'data-tiktok'], ['Website', 'data-website']];
    function render() {
        container.innerHTML = '';
        const option = supplier.selectedOptions[0];
        if (!option) return;
        sources.forEach(function (pair) {
            const href = option.getAttribute(pair[1]);
            if (!href) return;
            const link = document.createElement('a');
            link.href = href;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.className = 'btn btn-sm btn-outline-secondary me-1';
            link.textContent = pair[0];
            container.appendChild(link);
        });
    }
    supplier.addEventListener('change', render);
    render();
})();
</script>

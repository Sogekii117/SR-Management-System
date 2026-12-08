<?php
use App\Core\Csrf;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <span class="text-muted small">Materials that are low, short for confirmed orders, or below their minimum. Outstanding purchases are shown so you do not double-order.</span>
</div>

<form method="post" action="<?= url('purchasing/replenish') ?>">
    <?= Csrf::field() ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th style="width:36px"></th><th>Material</th><th class="text-end">Physical</th><th class="text-end">Reserved</th><th class="text-end">Available</th><th class="text-end">Min</th><th class="text-end">Shortage</th><th class="text-end">On purchase orders</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($materials)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No active materials.</td></tr>
                <?php endif; ?>
                <?php foreach ($materials as $material): ?>
                    <tr class="<?= $material['is_short'] ? 'table-warning' : ($material['is_low'] ? 'table-danger' : '') ?>">
                        <td><input type="checkbox" class="form-check-input" name="material_ids[]" value="<?= (int) $material['id'] ?>" <?= $material['needs'] ? 'data-needs="1"' : '' ?>></td>
                        <td class="fw-semibold">
                            <?= e($material['name']) ?>
                            <span class="text-muted small"><?= e($material['unit_abbr'] ?? '') ?></span>
                            <?php if ($material['is_short']): ?><span class="badge bg-warning text-dark ms-1">Short</span><?php endif; ?>
                            <?php if ($material['is_low']): ?><span class="badge bg-danger ms-1">Low</span><?php endif; ?>
                            <?php if ($material['is_out']): ?><span class="badge bg-dark ms-1">Out</span><?php endif; ?>
                        </td>
                        <td class="text-end"><?= qty($material['physical']) ?></td>
                        <td class="text-end"><?= qty($material['reserved']) ?></td>
                        <td class="text-end"><?= qty($material['available']) ?></td>
                        <td class="text-end"><?= qty($material['min_stock']) ?></td>
                        <td class="text-end"><?= qty($material['shortage']) ?></td>
                        <td class="text-end">
                            <?= qty($material['incoming']) ?>
                            <?php if ($material['incoming_missing']): ?><span class="badge bg-danger ms-1" title="A purchase unit has no conversion">!</span><?php endif; ?>
                        </td>
                        <td class="text-end"><a href="<?= url('materials/ledger', ['id' => $material['id']]) ?>" class="btn btn-sm btn-outline-secondary">Ledger</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <button class="btn btn-primary btn-sm">Add selected to a purchase order</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="select-needed">Select materials that need replenishment</button>
        <span class="text-muted small align-self-center">You choose the supplier, quantity, unit and price on the next screen. Nothing is ordered automatically.</span>
    </div>
</form>

<script>
(function () {
    const button = document.getElementById('select-needed');
    if (!button) return;
    button.addEventListener('click', function () {
        document.querySelectorAll('input[name="material_ids[]"][data-needs="1"]').forEach(function (box) { box.checked = true; });
    });
})();
</script>

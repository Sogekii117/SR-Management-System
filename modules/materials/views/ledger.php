<?php
use App\Core\Csrf;

$movementLabel = static function (array $movement): string {
    if ($movement['reference_type'] === 'production_reconciliation') {
        return 'Reconciled return';
    }
    if ($movement['reference_type'] === 'reconciliation_reversal') {
        return 'Reconciliation reversal';
    }
    return status_label($movement['movement_type']);
};
$referenceLabel = static function (array $movement): string {
    $type = $movement['reference_type'];
    $id = $movement['reference_id'];
    if (!$type) {
        return '—';
    }
    $label = match ($type) {
        'material' => 'Opening stock',
        'manual' => 'Manual adjustment',
        'purchase_receipt' => 'Purchase receipt',
        'production_issue' => 'Production issue',
        'production_reconciliation' => 'Reconciliation',
        'reconciliation_reversal' => 'Reconciliation reversal',
        default => status_label($type),
    };
    return $label . ($id ? ' #' . (int) $id : '');
};
$statusClass = static fn (string $status): string => match ($status) {
    'reserved', 'applied' => 'info',
    'consumed' => 'success',
    'released', 'reversed' => 'secondary',
    default => 'secondary',
};
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <a href="<?= url('materials') ?>" class="small">← Materials</a>
        <h2 class="h5 mb-0 mt-1"><?= e($material['name']) ?></h2>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="small text-muted">Base unit: <strong><?= e($material['unit_abbr'] ?? '') ?></strong> · Minimum: <?= qty($material['min_stock']) ?></div>
        <a href="<?= url('purchasing/history', ['material_id' => $material['id']]) ?>" class="btn btn-sm btn-outline-secondary">Purchase history</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-2"><div class="stat-card"><div class="stat-label">Physical stock</div><div class="stat-value"><?= qty($summary['physical']) ?></div></div></div>
    <div class="col-6 col-lg-2"><div class="stat-card"><div class="stat-label">Reserved</div><div class="stat-value"><?= qty($summary['reserved']) ?></div></div></div>
    <div class="col-6 col-lg-2"><div class="stat-card"><div class="stat-label">Available</div><div class="stat-value <?= $summary['available'] < 0 ? 'text-danger' : '' ?>"><?= qty($summary['available']) ?></div></div></div>
    <div class="col-6 col-lg-2"><div class="stat-card"><div class="stat-label">Issued</div><div class="stat-value"><?= qty($summary['issued']) ?></div></div></div>
    <div class="col-6 col-lg-2"><div class="stat-card"><div class="stat-label">On order</div><div class="stat-value"><?= qty($summary['incoming']) ?></div></div></div>
    <div class="col-6 col-lg-2"><div class="stat-card"><div class="stat-label">Minimum</div><div class="stat-value"><?= qty($summary['min_stock']) ?></div></div></div>
</div>

<?php if ($summary['is_short']): ?>
    <div class="alert alert-danger py-2 small">Reserved quantity exceeds physical stock by <?= qty($summary['shortage']) ?> <?= e($material['unit_abbr'] ?? '') ?>. Receive or adjust stock.</div>
<?php elseif ($summary['is_low']): ?>
    <div class="alert alert-warning py-2 small">Physical stock is below the configured minimum.</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header">Movement history</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Previous</th><th class="text-end">Balance</th><th>Notes</th><th>By</th></tr></thead>
                    <tbody>
                    <?php if (empty($movements)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No movements recorded.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($movements as $movement): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($movement['created_at'])) ?></td>
                            <td><?= e($movementLabel($movement)) ?></td>
                            <td class="small text-muted"><?= e($referenceLabel($movement)) ?></td>
                            <td class="text-end amount-pos"><?= $movement['direction'] === 'in' ? qty($movement['quantity']) : '' ?></td>
                            <td class="text-end amount-neg"><?= $movement['direction'] === 'out' ? qty($movement['quantity']) : '' ?></td>
                            <td class="text-end text-muted"><?= qty($movement['previous']) ?></td>
                            <td class="text-end fw-semibold"><?= qty($movement['running']) ?></td>
                            <td class="small text-muted"><?= e($movement['notes'] ?? '') ?></td>
                            <td class="small text-muted"><?= e($movement['user_name'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Reservation history <span class="text-muted fw-normal small">· does not change physical stock</span></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Date</th><th class="text-end">Quantity</th><th>Status</th><th>Order / job</th><th>Notes</th><th>By</th></tr></thead>
                    <tbody>
                    <?php if (empty($reservations)): ?><tr><td colspan="6" class="text-center text-muted py-3">No reservations recorded.</td></tr><?php endif; ?>
                    <?php foreach ($reservations as $reservation): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($reservation['created_at'])) ?></td>
                            <td class="text-end"><?= qty($reservation['quantity']) ?></td>
                            <td><span class="badge bg-<?= $statusClass($reservation['status']) ?>"><?= e(status_label($reservation['status'])) ?></span></td>
                            <td class="small">
                                <?php if ($reservation['order_number']): ?><a href="<?= url('orders/view', ['id' => (int) $reservation['order_id']]) ?>"><?= e($reservation['order_number']) ?></a><?php endif; ?>
                                <?php if ($reservation['job_reference']): ?><div class="text-muted"><?= e($reservation['job_reference']) ?></div><?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($reservation['notes'] ?? '') ?></td>
                            <td class="small text-muted"><?= e($reservation['user_name'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Reconciliation history</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Date</th><th>Job</th><th class="text-end">Issued</th><th class="text-end">Used</th><th class="text-end">Returned</th><th class="text-end">Wasted</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($reconciliations)): ?><tr><td colspan="8" class="text-center text-muted py-3">No reconciliations recorded.</td></tr><?php endif; ?>
                    <?php foreach ($reconciliations as $row): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($row['created_at'])) ?></td>
                            <td class="small"><a href="<?= url('production/view', ['id' => (int) $row['production_job_id']]) ?>"><?= e($row['job_reference']) ?></a></td>
                            <td class="text-end"><?= qty($row['issued_quantity']) ?></td>
                            <td class="text-end"><?= qty($row['consumed_quantity']) ?></td>
                            <td class="text-end"><?= qty($row['returned_quantity']) ?></td>
                            <td class="text-end"><?= qty($row['wastage_quantity']) ?></td>
                            <td>
                                <span class="badge bg-<?= $statusClass($row['status']) ?>"><?= e(status_label($row['status'])) ?></span>
                                <?php if ($row['status'] === 'reversed'): ?><div class="small text-muted">by <?= e($row['reversed_by_name'] ?? '') ?></div><?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($row['status'] === 'applied'): ?>
                                    <form method="post" action="<?= url('materials/reverse-reconciliation') ?>" class="d-flex gap-1" data-confirm="Reverse this reconciliation? A correcting stock movement will be recorded.">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" style="max-width:130px" required>
                                        <button class="btn btn-sm btn-outline-danger">Reverse</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Adjust stock</div>
            <div class="card-body">
                <form method="post" action="<?= url('materials/adjust') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="material_id" value="<?= (int) $material['id'] ?>">
                    <div class="mb-2">
                        <label class="form-label">Physical count</label>
                        <div class="input-group">
                            <input type="number" step="0.001" min="0" name="physical_count" class="form-control" placeholder="Counted quantity">
                            <span class="input-group-text"><?= e($material['unit_abbr'] ?? '') ?></span>
                        </div>
                        <div class="form-text">System quantity: <strong><?= qty($summary['physical']) ?></strong>. The difference is recorded as a movement.</div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Reason</label>
                        <input type="text" name="notes" class="form-control" placeholder="Damaged, missing, count correction…">
                    </div>
                    <button class="btn btn-primary w-100">Record count adjustment</button>
                </form>

                <hr>
                <div class="small text-muted mb-2">Or record a typed movement without a count:</div>
                <form method="post" action="<?= url('materials/adjust') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="material_id" value="<?= (int) $material['id'] ?>">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-0">Type</label>
                            <select name="movement_type" class="form-select form-select-sm">
                                <?php foreach ($adjustTypes as $type): ?><option value="<?= e($type) ?>"><?= e(status_label($type)) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-0">Direction</label>
                            <select name="direction" class="form-select form-select-sm">
                                <option value="in">Add stock</option>
                                <option value="out">Remove stock</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-0">Quantity</label>
                            <input type="number" step="0.001" min="0.001" name="quantity" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-0">Notes</label>
                            <input type="text" name="notes" class="form-control form-control-sm">
                        </div>
                    </div>
                    <button class="btn btn-outline-secondary w-100 mt-2">Record movement</button>
                </form>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Unit conversions</span>
                <a href="<?= url('settings/conversions') ?>" class="small">Manage</a>
            </div>
            <div class="card-body">
                <?php if (empty($conversions)): ?>
                    <p class="text-muted small mb-0">No conversions for this material yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0 small">
                        <?php foreach ($conversions as $conversion): ?>
                            <li class="d-flex justify-content-between border-bottom py-1">
                                <span>1 <?= e($conversion['from_abbr']) ?> = <?= e($conversion['factor']) ?> <?= e($conversion['to_abbr']) ?></span>
                                <span class="badge bg-<?= $conversion['is_active'] ? 'success' : 'secondary' ?>"><?= $conversion['is_active'] ? 'Active' : 'Inactive' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

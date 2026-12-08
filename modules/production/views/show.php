<?php
use App\Core\Csrf;

$ps = payment_status($job);
$overdue = !empty($job['expected_date']) && $job['expected_date'] < today() && $job['status'] !== 'completed';
$statusOptions = array_values(array_unique(array_merge([$job['status']], $transitions)));
$historyLabels = [
    'production_created'      => 'Job created',
    'production_started'      => 'Production started',
    'production_held'         => 'Placed on hold',
    'production_resumed'      => 'Production resumed',
    'production_completed'    => 'Job completed',
    'production_reopened'     => 'Job reopened',
    'production_updated'      => 'Job details updated',
    'production_status'       => 'Status changed',
    'production_note'         => 'Note added',
    'production_instructions' => 'Instructions updated',
    'production_issue'        => 'Materials issued',
    'production_reconcile'    => 'Usage reconciled',
];
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <a href="<?= url('production') ?>" class="small">← Production</a>
        <h2 class="h5 mb-1 mt-1">Job <?= e($job['job_reference']) ?></h2>
        <div class="d-flex gap-2 flex-wrap">
            <span class="badge bg-<?= badge_class($job['status']) ?>"><?= e(production_status_label($job['status'])) ?></span>
            <?php if ($overdue): ?><span class="badge bg-danger">Overdue</span><?php endif; ?>
            <?php if ($summary['is_complete']): ?><span class="badge bg-success">Order production complete</span><?php endif; ?>
            <span class="badge bg-<?= badge_class($ps) ?>">Payment: <?= e(status_label($ps)) ?></span>
        </div>
    </div>
    <a href="<?= url('orders/view', ['id' => $job['order_id']]) ?>" class="btn btn-sm btn-outline-secondary">Open order</a>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header">Product information</div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-muted">Product</dt><dd class="col-sm-8 fw-semibold"><?= e($job['product_name']) ?></dd>
                    <dt class="col-sm-4 text-muted">Variant</dt><dd class="col-sm-8"><?= e($job['variant_name'] ?? 'Default') ?></dd>
                    <dt class="col-sm-4 text-muted">Quantity</dt><dd class="col-sm-8"><?= qty($job['quantity']) ?></dd>
                    <dt class="col-sm-4 text-muted">Custom specifications</dt><dd class="col-sm-8"><?= $job['item_specs'] ? nl2br(e($job['item_specs'])) : '—' ?></dd>
                    <dt class="col-sm-4 text-muted">Customer instructions</dt><dd class="col-sm-8"><?= $job['order_notes'] ? nl2br(e($job['order_notes'])) : '—' ?></dd>
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Order information</div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-muted">Order</dt><dd class="col-sm-8"><a href="<?= url('orders/view', ['id' => $job['order_id']]) ?>"><?= e($job['order_number']) ?></a></dd>
                    <dt class="col-sm-4 text-muted">Customer</dt><dd class="col-sm-8"><?= e($job['customer_name'] ?? 'Walk-in') ?><?= $job['customer_contact'] ? ' · ' . e($job['customer_contact']) : '' ?></dd>
                    <dt class="col-sm-4 text-muted">Order date</dt><dd class="col-sm-8"><?= e(human_date($job['order_date'])) ?></dd>
                    <dt class="col-sm-4 text-muted">Order due date</dt><dd class="col-sm-8"><?= e(human_date($job['due_date'])) ?></dd>
                    <dt class="col-sm-4 text-muted">Order status</dt><dd class="col-sm-8"><span class="badge bg-<?= badge_class($job['order_status']) ?>"><?= e(status_label($job['order_status'])) ?></span></dd>
                    <dt class="col-sm-4 text-muted">Payment status</dt><dd class="col-sm-8"><span class="badge bg-<?= badge_class($ps) ?>"><?= e(status_label($ps)) ?></span> <span class="text-muted"><?= money((float) $job['amount_paid']) ?> of <?= money((float) $job['total_amount']) ?></span></dd>
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Update production</div>
            <div class="card-body">
                <form method="post" action="<?= url('production/update-status') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <?php foreach ($statusOptions as $option): ?>
                                    <option value="<?= e($option) ?>" <?= $job['status'] === $option ? 'selected' : '' ?>><?= e(production_status_label($option)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Allowed now: <?= e(implode(', ', array_map('production_status_label', $transitions))) ?: 'none (reopen not allowed)' ?>.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Assigned person</label>
                            <select name="assigned_to" class="form-select">
                                <option value="">Unassigned</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?= (int) $user['id'] ?>" <?= (int) ($job['assigned_to'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>><?= e($user['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Start date</label>
                            <input type="date" name="start_date" class="form-control" value="<?= e($job['start_date'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Expected completion</label>
                            <input type="date" name="expected_date" class="form-control" value="<?= e($job['expected_date'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Actual completion</label>
                            <input type="date" name="completion_date" class="form-control" value="<?= e($job['completion_date'] ?? '') ?>">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-3">Save production update</button>
                    <div class="form-text mt-2">Changing status never changes the order status, payment status, or material stock.</div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">Order production progress</div>
            <div class="card-body">
                <div class="d-flex justify-content-between small mb-1">
                    <span><?= (int) $summary['completed'] ?> of <?= (int) $summary['total'] ?> job(s) complete</span>
                    <span><?= number_format((float) $summary['percent'], 1) ?>%</span>
                </div>
                <div class="progress" style="height:8px">
                    <div class="progress-bar bg-success" style="width: <?= (float) $summary['percent'] ?>%"></div>
                </div>
                <?php if ($summary['is_complete']): ?>
                    <div class="small text-success mt-2">All products for this order are produced. The order still needs its own release/completion action.</div>
                <?php else: ?>
                    <div class="small text-muted mt-2">This order is only production-complete when every job is completed.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Production instructions</div>
            <div class="card-body">
                <div class="small mb-2"><?= $job['notes'] ? nl2br(e($job['notes'])) : '<span class="text-muted">No instructions yet.</span>' ?></div>
                <form method="post" action="<?= url('production/instructions') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                    <textarea name="instructions" rows="2" class="form-control form-control-sm" placeholder="Production instructions for this job…"><?= e($job['notes'] ?? '') ?></textarea>
                    <button class="btn btn-sm btn-outline-secondary mt-2">Save instructions</button>
                </form>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Notes</div>
            <div class="card-body">
                <form method="post" action="<?= url('production/add-note') ?>" class="mb-3">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                    <textarea name="note" rows="2" class="form-control form-control-sm" maxlength="2000" placeholder="Customer requested a darker print, waiting for approval, reprint required…" required></textarea>
                    <button class="btn btn-sm btn-primary mt-2">Add note</button>
                </form>
                <?php if (empty($notes)): ?>
                    <p class="text-muted small mb-0">No notes yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-0">
                        <?php foreach ($notes as $note): ?>
                            <li class="mb-2 pb-2 border-bottom">
                                <div><?= nl2br(e($note['note'])) ?></div>
                                <div class="text-muted"><?= e(date('M j, Y g:i A', strtotime($note['created_at']))) ?><?= $note['user_name'] ? ' · ' . e($note['user_name']) : '' ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Production history</div>
            <div class="card-body">
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($history as $entry): ?>
                        <li class="mb-2 pb-2 border-bottom">
                            <div class="fw-semibold"><?= e($historyLabels[$entry['action']] ?? ucfirst(str_replace('_', ' ', $entry['action']))) ?></div>
                            <?php if (!empty($entry['details'])): ?><div class="text-muted"><?= e($entry['details']) ?></div><?php endif; ?>
                            <div class="text-muted"><?= e(date('M j, Y g:i A', strtotime($entry['created_at']))) ?><?= !empty($entry['user_name']) ? ' · ' . e($entry['user_name']) : '' ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php
    $hasOutstanding = false;
    $hasIssuedOutstanding = false;
    foreach ($requirements as $requirement) {
        if ((float) $requirement['required_quantity'] - (float) $requirement['issued_quantity'] > 0.0001 && !(int) $requirement['conversion_missing']) {
            $hasOutstanding = true;
        }
        if ((float) $requirement['outstanding_issued'] > 0.0001) {
            $hasIssuedOutstanding = true;
        }
    }
?>
<div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Estimated material requirements</span>
        <?php if ($hasOutstanding && $job['status'] !== 'completed'): ?>
            <form method="post" action="<?= url('production/issue') ?>" class="m-0">
                <?= Csrf::field() ?>
                <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                <input type="hidden" name="submission_token" value="<?= bin2hex(random_bytes(16)) ?>">
                <button class="btn btn-sm btn-outline-primary">Issue all remaining</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if (empty($requirements)): ?>
        <div class="card-body small text-muted">This order item has no recipe materials.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr>
                    <th>Material</th><th class="text-end">Required</th><th class="text-end">Reserved</th>
                    <th class="text-end">Issued</th><th class="text-end">Remaining</th>
                    <th class="text-end">Outstanding issued</th><th>State</th><th>Issue</th>
                </tr></thead>
                <tbody>
                <?php foreach ($requirements as $requirement): ?>
                    <?php
                        $remaining = max(0.0, (float) $requirement['required_quantity'] - (float) $requirement['issued_quantity']);
                    ?>
                    <tr>
                        <td><?= e($requirement['material_name']) ?></td>
                        <td class="text-end"><?= qty($requirement['required_quantity']) ?> <span class="text-muted small"><?= e($requirement['stock_unit_abbr'] ?? '') ?></span></td>
                        <td class="text-end"><?= qty($requirement['reserved_quantity']) ?></td>
                        <td class="text-end"><?= qty($requirement['issued_quantity']) ?></td>
                        <td class="text-end"><?= qty($remaining) ?></td>
                        <td class="text-end"><?= qty($requirement['outstanding_issued']) ?></td>
                        <td>
                            <?php if ((int) $requirement['conversion_missing']): ?>
                                <span class="badge bg-danger">Needs conversion</span>
                            <?php elseif ((float) $requirement['outstanding_issued'] > 0.0001): ?>
                                <span class="badge bg-info">Issued</span>
                            <?php elseif ((int) $requirement['is_reconciled']): ?>
                                <span class="badge bg-success">Reconciled</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Pending</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($remaining > 0.0001 && !(int) $requirement['conversion_missing'] && $job['status'] !== 'completed'): ?>
                                <form method="post" action="<?= url('production/issue') ?>" class="d-flex gap-1">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                                    <input type="hidden" name="submission_token" value="<?= bin2hex(random_bytes(16)) ?>">
                                    <input type="number" step="0.001" min="0.001" max="<?= e((string) $remaining) ?>" name="issue[<?= (int) $requirement['id'] ?>]" value="<?= e((string) $remaining) ?>" class="form-control form-control-sm" style="max-width:110px">
                                    <button class="btn btn-sm btn-outline-primary">Issue</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-body border-top small text-muted">
            Starting or completing a job does not deduct stock. Stock only moves when materials are explicitly issued or reconciled.
        </div>

        <?php if ($hasIssuedOutstanding): ?>
            <div class="card-body border-top">
                <form method="post" action="<?= url('production/reconcile') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                    <div class="fw-semibold mb-2 small">Reconcile issued materials</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-2">
                            <thead><tr><th>Material</th><th class="text-end">Outstanding</th><th style="width:110px">Consumed</th><th style="width:110px">Returned</th><th style="width:110px">Wasted</th><th>Notes</th></tr></thead>
                            <tbody>
                            <?php foreach ($requirements as $requirement): ?>
                                <?php if ((float) $requirement['outstanding_issued'] > 0.0001): ?>
                                    <tr>
                                        <td><?= e($requirement['material_name']) ?></td>
                                        <td class="text-end"><?= qty($requirement['outstanding_issued']) ?></td>
                                        <td><input type="number" step="0.001" min="0" name="consumed[<?= (int) $requirement['id'] ?>]" class="form-control form-control-sm" value="<?= e((string) $requirement['outstanding_issued']) ?>"></td>
                                        <td><input type="number" step="0.001" min="0" name="returned[<?= (int) $requirement['id'] ?>]" class="form-control form-control-sm" value="0"></td>
                                        <td><input type="number" step="0.001" min="0" name="wasted[<?= (int) $requirement['id'] ?>]" class="form-control form-control-sm" value="0"></td>
                                        <td><input type="text" name="reconcile_notes[<?= (int) $requirement['id'] ?>]" class="form-control form-control-sm" placeholder="Optional explanation"></td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <button class="btn btn-sm btn-primary">Save reconciliation</button>
                    <div class="form-text">Consumed + returned + wasted must equal the outstanding issued quantity. Consumed and wasted are not deducted again; returned material goes back to stock.</div>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!empty($reconciliations)): ?>
            <div class="card-body border-top">
                <div class="fw-semibold mb-2 small">Reconciliation history</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Date</th><th>Material</th><th class="text-end">Issued</th><th class="text-end">Used</th><th class="text-end">Returned</th><th class="text-end">Wasted</th><th>Status</th><th>By</th></tr></thead>
                        <tbody>
                        <?php foreach ($reconciliations as $row): ?>
                            <tr>
                                <td class="text-nowrap"><?= e(human_date($row['created_at'])) ?></td>
                                <td><?= e($row['material_name']) ?></td>
                                <td class="text-end"><?= qty($row['issued_quantity']) ?></td>
                                <td class="text-end"><?= qty($row['consumed_quantity']) ?></td>
                                <td class="text-end"><?= qty($row['returned_quantity']) ?></td>
                                <td class="text-end"><?= qty($row['wastage_quantity']) ?></td>
                                <td><span class="badge bg-<?= $row['status'] === 'applied' ? 'info' : 'secondary' ?>"><?= e(status_label($row['status'])) ?></span></td>
                                <td class="small text-muted"><?= e($row['user_name'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="form-text">Corrections are made from the material ledger, which reverses a reconciliation with a traceable stock adjustment.</div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if (!empty($issues)): ?>
    <div class="card mt-3">
        <div class="card-header">Material issues</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Date</th><th class="text-end">Lines</th><th class="text-end">Quantity</th><th>Notes</th></tr></thead>
                <tbody>
                <?php foreach ($issues as $issueRow): ?>
                    <tr>
                        <td><?= e(human_date($issueRow['issued_date'])) ?></td>
                        <td class="text-end"><?= (int) $issueRow['line_count'] ?></td>
                        <td class="text-end"><?= qty($issueRow['total_qty']) ?></td>
                        <td class="small text-muted"><?= e($issueRow['notes'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

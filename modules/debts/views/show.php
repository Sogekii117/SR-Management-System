<?php
use App\Core\Csrf;
$closed = in_array($debt['status'], ['paid', 'cancelled'], true);
?>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Debt details</span>
                <span class="badge bg-<?= badge_class($debt['status']) ?>"><?= e(status_label($debt['status'])) ?></span>
            </div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="small text-muted">Creditor</dt><dd class="fw-semibold"><?= e($debt['creditor_name']) ?></dd>
                    <dt class="small text-muted">Original amount</dt><dd class="amount"><?= money($debt['original_amount']) ?></dd>
                    <dt class="small text-muted">Outstanding</dt><dd class="amount fw-semibold"><?= money($debt['outstanding_balance']) ?></dd>
                    <dt class="small text-muted">Debt date</dt><dd><?= e(human_date($debt['debt_date'])) ?></dd>
                    <dt class="small text-muted">Due date</dt><dd><?= e(human_date($debt['due_date'])) ?></dd>
                    <?php if (!empty($debt['po_number'])): ?>
                        <dt class="small text-muted">Purchase order</dt>
                        <dd><a href="<?= url('purchasing/view', ['id' => (int) $debt['purchase_order_id']]) ?>"><?= e($debt['po_number']) ?></a></dd>
                    <?php endif; ?>
                    <dt class="small text-muted">Notes</dt><dd><?= nl2br(e($debt['notes'] ?? '—')) ?></dd>
                </dl>
            </div>
        </div>

        <?php if (!$closed): ?>
            <div class="card mb-3">
                <div class="card-header">Record a payment</div>
                <div class="card-body">
                    <form method="post" action="<?= url('debts/payment-store') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                        <input type="hidden" name="debt_id" value="<?= (int) $debt['id'] ?>">
                        <div class="mb-2">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" min="0.01" max="<?= e($debt['outstanding_balance']) ?>" name="amount" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Paid from account</label>
                            <select name="account_id" class="form-select" required>
                                <option value="">Select…</option>
                                <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Date</label>
                            <input type="date" name="paid_at" class="form-control" value="<?= today() ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <input type="text" name="notes" class="form-control">
                        </div>
                        <button class="btn btn-primary w-100">Record payment</button>
                        <div class="form-text mt-2">This also records an expense in the money ledger.</div>
                    </form>
                </div>
            </div>
            <form method="post" action="<?= url('debts/cancel') ?>" data-confirm="Cancel this debt?">
                <?= Csrf::field() ?>
                <input type="hidden" name="id" value="<?= (int) $debt['id'] ?>">
                <button class="btn btn-outline-danger btn-sm">Cancel debt</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Payment history</div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Date</th><th>Account</th><th>Notes</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($payments)): ?><tr><td colspan="6" class="text-center text-muted py-4">No payments yet.</td></tr><?php endif; ?>
                    <?php foreach ($payments as $payment): ?>
                        <?php $isVoid = !empty($payment['tx_void']); ?>
                        <tr class="<?= $isVoid ? 'text-muted' : '' ?>">
                            <td class="text-nowrap"><?= e(human_date($payment['paid_at'])) ?></td>
                            <td><?= e($payment['account_name'] ?? '—') ?></td>
                            <td class="small text-muted"><?= e($payment['notes'] ?? '') ?></td>
                            <td class="text-end amount"><?= money($payment['amount']) ?></td>
                            <td class="small">
                                <?php if ($isVoid): ?>
                                    <span class="badge bg-secondary">Void</span>
                                    <div><?= e($payment['void_reason'] ?? 'No reason recorded') ?></div>
                                    <?php if (!empty($payment['voided_by_name'])): ?><div>by <?= e($payment['voided_by_name']) ?></div><?php endif; ?>
                                <?php elseif ($payment['financial_transaction_id']): ?>
                                    <span class="badge bg-success">Posted</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">No ledger link</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canVoid && !$isVoid && $payment['financial_transaction_id']): ?>
                                    <form method="post" action="<?= url('debts/payment-void') ?>" class="d-flex gap-1"
                                          data-confirm="Void this debt payment? The debt balance will be restored and the ledger entry kept.">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $payment['id'] ?>">
                                        <input type="text" name="void_reason" class="form-control form-control-sm" placeholder="Reason" style="max-width:120px" required>
                                        <button class="btn btn-sm btn-outline-danger">Void</button>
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
</div>

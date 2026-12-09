<?php
use App\Core\Csrf;
?>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Transfer between accounts</div>
            <div class="card-body">
                <form method="post" action="<?= url('finance/transfer-store') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <div class="mb-2">
                        <label class="form-label">From account</label>
                        <select name="from_account_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?> · <?= money($account['balance']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">To account</label>
                        <select name="to_account_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?> · <?= money($account['balance']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="transfer_date" class="form-control" value="<?= today() ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" class="form-control" maxlength="255">
                    </div>
                    <button class="btn btn-primary w-100">Record transfer</button>
                </form>
                <div class="form-text mt-2">Transfers move money between accounts and are never counted as income or expense. They create one outgoing and one incoming ledger entry.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Recent transfers</div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Date</th><th>From</th><th>To</th><th class="text-end">Amount</th><th>Status</th><th>Notes</th></tr></thead>
                    <tbody>
                    <?php if (empty($transfers)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No transfers yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($transfers as $transfer): ?>
                        <?php $isVoid = (int) $transfer['active_entries'] === 0; ?>
                        <tr class="<?= $isVoid ? 'text-muted' : '' ?>">
                            <td class="text-nowrap"><?= e(human_date($transfer['transfer_date'])) ?></td>
                            <td><?= e($transfer['from_name']) ?></td>
                            <td><?= e($transfer['to_name']) ?></td>
                            <td class="text-end amount"><?= money($transfer['amount']) ?></td>
                            <td>
                                <?php if ($isVoid): ?>
                                    <span class="badge bg-secondary">Void</span>
                                    <?php if (!empty($transfer['void_reason'])): ?><div class="small text-muted"><?= e($transfer['void_reason']) ?></div><?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-success">Posted</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($transfer['notes'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

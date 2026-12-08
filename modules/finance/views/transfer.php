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
                    <div class="mb-2">
                        <label class="form-label">From account</label>
                        <select name="from_account_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">To account</label>
                        <select name="to_account_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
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
                        <input type="text" name="notes" class="form-control">
                    </div>
                    <button class="btn btn-primary w-100">Record transfer</button>
                </form>
                <div class="form-text mt-2">Transfers move money between accounts and are never counted as income or expense.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Recent transfers</div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Date</th><th>From</th><th>To</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    <?php if (empty($transfers)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">No transfers yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($transfers as $transfer): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($transfer['transfer_date'])) ?></td>
                            <td><?= e($transfer['from_name']) ?></td>
                            <td><?= e($transfer['to_name']) ?></td>
                            <td class="text-end amount"><?= money($transfer['amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

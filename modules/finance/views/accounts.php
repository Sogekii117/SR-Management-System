<?php
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <span class="text-muted small">Where your money physically sits. Total across accounts: <strong><?= money($total) ?></strong></span>
    <a href="<?= url('accounts/create') ?>" class="btn btn-primary btn-sm">New account</a>
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Account</th><th>Type</th><th class="text-end">Opening balance</th><th class="text-end">Current balance</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($accounts)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No accounts.</td></tr>
            <?php endif; ?>
            <?php foreach ($accounts as $account): ?>
                <tr>
                    <td class="fw-semibold"><?= e($account['name']) ?></td>
                    <td><?= e(status_label($account['type'])) ?></td>
                    <td class="text-end amount"><?= money($account['opening_balance']) ?></td>
                    <td class="text-end amount fw-semibold"><?= money($account['balance']) ?></td>
                    <td><span class="badge bg-<?= $account['is_active'] ? 'success' : 'secondary' ?>"><?= $account['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= url('finance/transactions', ['account_id' => $account['id']]) ?>" class="btn btn-sm btn-outline-secondary">Transactions</a>
                        <a href="<?= url('accounts/edit', ['id' => $account['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

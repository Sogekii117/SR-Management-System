<?php
use App\Services\FinanceService;
?>
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="stat-card"><div class="stat-label">Total money</div><div class="stat-value"><?= money($total) ?></div><div class="stat-hint">Across all accounts</div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card"><div class="stat-label">Designated to funds</div><div class="stat-value"><?= money($allocated) ?></div><div class="stat-hint">Not extra cash · unallocated: <?= money($unallocated) ?></div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card"><div class="stat-label">Debt outstanding</div><div class="stat-value"><?= money($debtOutstanding) ?></div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card"><div class="stat-label">Accounts</div><div class="stat-value"><?= count($accounts) ?></div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Accounts</span>
                <a href="<?= url('accounts') ?>" class="small">Manage</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Account</th><th>Type</th><th class="text-end">Balance</th></tr></thead>
                    <tbody>
                    <?php foreach ($accounts as $account): ?>
                        <tr>
                            <td class="fw-semibold"><a href="<?= url('finance/transactions', ['account_id' => $account['id']]) ?>"><?= e($account['name']) ?></a></td>
                            <td class="text-muted"><?= e(status_label($account['type'])) ?></td>
                            <td class="text-end amount"><?= money($account['balance']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($accounts)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">No accounts.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent activity</span>
                <a href="<?= url('finance/transactions') ?>" class="small">All transactions</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Date</th><th>Type</th><th>Account</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $tx): ?>
                        <?php $inflow = in_array($tx['transaction_type'], FinanceService::INFLOW_TYPES, true); ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($tx['transaction_date'])) ?></td>
                            <td><?= e(status_label($tx['transaction_type'])) ?></td>
                            <td><?= e($tx['account_name']) ?></td>
                            <td class="text-end amount <?= $inflow ? 'amount-pos' : 'amount-neg' ?>"><?= $inflow ? '+' : '−' ?><?= money($tx['amount'], false) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recent)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No transactions yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

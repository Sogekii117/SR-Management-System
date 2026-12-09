<?php
use App\Core\Csrf;
use App\Services\AllocationService;
use App\Services\FinanceService;

$net = (float) $summary['money_in'] - (float) $summary['money_out'];
?>
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Money in</div>
            <div class="stat-value amount-pos"><?= money($summary['money_in']) ?></div>
            <div class="stat-hint">Posted entries, selected period</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Money out</div>
            <div class="stat-value amount-neg"><?= money($summary['money_out']) ?></div>
            <div class="stat-hint">Posted entries, selected period</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Net change</div>
            <div class="stat-value <?= $net < 0 ? 'amount-neg' : '' ?>"><?= money($net) ?></div>
            <div class="stat-hint">Money in − money out</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Recorded income</div>
            <div class="stat-value"><?= money($summary['income']) ?></div>
            <div class="stat-hint"><?= money($summary['expense']) ?> manual expenses · <?= (int) $summary['void_count'] ?> voided</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <form method="get" action="<?= url('finance/transactions') ?>" class="card card-body mb-3">
            <input type="hidden" name="r" value="finance/transactions">
            <div class="row g-2 align-items-end">
                <div class="col-sm-4">
                    <label class="form-label mb-1 small">Account</label>
                    <select name="account_id" class="form-select form-select-sm">
                        <option value="0">All accounts</option>
                        <?php foreach ($accounts as $accountOption): ?>
                            <option value="<?= (int) $accountOption['id'] ?>" <?= $accountId === (int) $accountOption['id'] ? 'selected' : '' ?>><?= e($accountOption['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-3">
                    <label class="form-label mb-1 small">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <option value="">All types</option>
                        <?php foreach ($types as $option): ?>
                            <option value="<?= e($option) ?>" <?= $type === $option ? 'selected' : '' ?>><?= e(status_label($option)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-sm-2">
                    <label class="form-label mb-1 small">From</label>
                    <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>">
                </div>
                <div class="col-6 col-sm-2">
                    <label class="form-label mb-1 small">To</label>
                    <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($dateTo) ?>">
                </div>
                <div class="col-sm-1"><button class="btn btn-sm btn-outline-secondary w-100">Filter</button></div>
            </div>
            <?php if ($accountId > 0 || $type !== '' || $dateFrom !== '' || $dateTo !== ''): ?>
                <div class="mt-2"><a href="<?= url('finance/transactions') ?>" class="small">Clear filters</a></div>
            <?php endif; ?>
        </form>

        <?php if ($account): ?>
            <div class="alert alert-light border small d-flex flex-wrap justify-content-between gap-2">
                <span><strong><?= e($account['name']) ?></strong> · opening balance <?= money($account['opening_balance']) ?></span>
                <span>Current balance: <strong><?= money($accountBalance) ?></strong></span>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Transactions</span>
                <span class="text-muted fw-normal small">Voided entries stay in history but do not affect balances.</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr>
                        <th>Date</th><th>Type</th><th>Account</th><th>Description</th>
                        <th class="text-end">Amount</th>
                        <?php if ($showRunning): ?><th class="text-end">Balance</th><?php endif; ?>
                        <th>Status</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr><td colspan="<?= $showRunning ? 8 : 7 ?>" class="text-center text-muted py-4">No transactions match these filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($transactions as $tx): ?>
                        <?php
                            $inflow = in_array($tx['transaction_type'], FinanceService::INFLOW_TYPES, true);
                            $voidable = !$tx['is_void'] && in_array($tx['reference_type'], [null, 'manual', 'account_transfer'], true);
                            $isTransfer = !empty($tx['transfer_group_id']);
                        ?>
                        <tr class="<?= $tx['is_void'] ? 'text-decoration-line-through text-muted' : '' ?>">
                            <td class="text-nowrap"><?= e(human_date($tx['transaction_date'])) ?></td>
                            <td>
                                <?= e(status_label($tx['transaction_type'])) ?>
                                <?php if ($isTransfer): ?><span class="badge bg-info-subtle text-info-emphasis ms-1">transfer</span><?php endif; ?>
                                <?php if (AllocationService::isEligible($tx['transaction_type'])): ?>
                                    <div><a class="small" href="<?= url('allocation/transaction', ['id' => (int) $tx['id']]) ?>">Allocation</a></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($tx['account_name']) ?></td>
                            <td class="small text-muted">
                                <?= e($tx['description'] ?? '') ?>
                                <?php if ($tx['user_name']): ?><div>Recorded by <?= e($tx['user_name']) ?></div><?php endif; ?>
                            </td>
                            <td class="text-end amount <?= $inflow ? 'amount-pos' : 'amount-neg' ?>"><?= $inflow ? '+' : '−' ?><?= money($tx['amount'], false) ?></td>
                            <?php if ($showRunning): ?>
                                <td class="text-end amount text-muted"><?= money($tx['balance_after']) ?></td>
                            <?php endif; ?>
                            <td class="small">
                                <?php if ($tx['is_void']): ?>
                                    <span class="badge bg-secondary">Void</span>
                                    <div><?= e($tx['void_reason'] ?? 'No reason recorded') ?></div>
                                    <?php if ($tx['voided_by_name']): ?><div class="text-muted">by <?= e($tx['voided_by_name']) ?></div><?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-success">Posted</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($voidable): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger js-void-tx"
                                            data-bs-toggle="modal" data-bs-target="#voidTxModal"
                                            data-id="<?= (int) $tx['id'] ?>"
                                            data-label="<?= e(status_label($tx['transaction_type']) . ' · ' . money($tx['amount']) . ' · ' . human_date($tx['transaction_date'])) ?>">
                                        Void
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="form-text mt-2">
            Money in/out is actual account movement for the period. It includes transfers and owner money, so it is not the
            same as profit. Income and expenses are shown separately above.
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Record income or expense</div>
            <div class="card-body">
                <form method="post" action="<?= url('finance/transaction-store') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <div class="mb-2">
                        <label class="form-label">Type</label>
                        <select name="transaction_type" class="form-select">
                            <?php foreach ($manualTypes as $option): ?><option value="<?= e($option) ?>"><?= e(status_label($option)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Account</label>
                        <select name="account_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $accountOption): ?><option value="<?= (int) $accountOption['id'] ?>"><?= e($accountOption['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="transaction_date" class="form-control" value="<?= today() ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <input type="text" name="description" class="form-control" maxlength="255" placeholder="What is this for?">
                    </div>
                    <button class="btn btn-primary w-100">Record</button>
                </form>
                <a href="<?= url('finance/transfer') ?>" class="btn btn-link px-0 mt-2">Transfer between accounts →</a>
            </div>
        </div>
        <div class="form-text mt-2">Payments from orders, supplier payments, debt payments and owner transactions also appear here automatically. Correct those from their own screens so linked records stay consistent.</div>
    </div>
</div>

<div class="modal fade" id="voidTxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="<?= url('finance/void') ?>" id="void-tx-form">
                <?= Csrf::field() ?>
                <input type="hidden" name="id" value="">
                <div class="modal-header">
                    <h2 class="modal-title fs-6">Void transaction</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="void-tx-label"></p>
                    <label class="form-label required">Reason</label>
                    <textarea name="void_reason" rows="3" class="form-control" maxlength="255" required placeholder="Why is this being voided?"></textarea>
                    <div class="form-text">The entry is kept in history and marked void. Account balances exclude it.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-danger">Void transaction</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('voidTxModal');
    const form = document.getElementById('void-tx-form');
    const label = document.getElementById('void-tx-label');
    if (!modal || !form) return;
    modal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        if (!button) return;
        form.querySelector('[name="id"]').value = button.dataset.id || '';
        if (label) label.textContent = button.dataset.label || '';
        form.querySelector('[name="void_reason"]').value = '';
    });
})();
</script>

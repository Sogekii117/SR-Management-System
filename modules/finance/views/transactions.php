<?php
use App\Core\Csrf;
use App\Services\FinanceService;
?>
<div class="row g-3">
    <div class="col-lg-8">
        <form method="get" action="<?= url('finance/transactions') ?>" class="card card-body mb-3">
            <input type="hidden" name="r" value="finance/transactions">
            <div class="row g-2 align-items-end">
                <div class="col-sm-5">
                    <label class="form-label mb-1 small">Account</label>
                    <select name="account_id" class="form-select form-select-sm">
                        <option value="0">All accounts</option>
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?= (int) $account['id'] ?>" <?= $accountId === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-5">
                    <label class="form-label mb-1 small">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <option value="">All types</option>
                        <?php foreach ($types as $option): ?>
                            <option value="<?= e($option) ?>" <?= $type === $option ? 'selected' : '' ?>><?= e(status_label($option)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-2"><button class="btn btn-sm btn-outline-secondary w-100">Filter</button></div>
            </div>
        </form>

        <div class="card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Date</th><th>Type</th><th>Account</th><th>Description</th><th class="text-end">Amount</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No transactions.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($transactions as $tx): ?>
                        <?php
                            $inflow = in_array($tx['transaction_type'], FinanceService::INFLOW_TYPES, true);
                            $voidable = !$tx['is_void'] && in_array($tx['reference_type'], [null, 'manual', 'account_transfer'], true);
                        ?>
                        <tr class="<?= $tx['is_void'] ? 'text-decoration-line-through text-muted' : '' ?>">
                            <td class="text-nowrap"><?= e(human_date($tx['transaction_date'])) ?></td>
                            <td><?= e(status_label($tx['transaction_type'])) ?></td>
                            <td><?= e($tx['account_name']) ?></td>
                            <td class="small text-muted"><?= e($tx['description'] ?? '') ?></td>
                            <td class="text-end amount <?= $inflow ? 'amount-pos' : 'amount-neg' ?>"><?= $inflow ? '+' : '−' ?><?= money($tx['amount'], false) ?></td>
                            <td class="text-end">
                                <?php if ($voidable): ?>
                                    <form method="post" action="<?= url('finance/void') ?>" data-confirm="Void this transaction?" class="d-inline">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $tx['id'] ?>">
                                        <input type="hidden" name="void_reason" value="Voided by user">
                                        <button class="btn btn-sm btn-outline-danger">Void</button>
                                    </form>
                                <?php elseif ($tx['is_void']): ?>
                                    <span class="badge bg-secondary">Void</span>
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
            <div class="card-header">Record income or expense</div>
            <div class="card-body">
                <form method="post" action="<?= url('finance/transaction-store') ?>">
                    <?= Csrf::field() ?>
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
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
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
                        <input type="text" name="description" class="form-control" placeholder="What is this for?">
                    </div>
                    <button class="btn btn-primary w-100">Record</button>
                </form>
                <a href="<?= url('finance/transfer') ?>" class="btn btn-link px-0 mt-2">Transfer between accounts →</a>
            </div>
        </div>
        <div class="form-text mt-2">Payments from orders, debt payments and owner transactions also appear here automatically.</div>
    </div>
</div>

<?php
use App\Core\Csrf;
use App\Services\AllocationService;

$statusClass = static fn (string $status): string => match ($status) {
    'applied' => 'success',
    'partial' => 'warning',
    'skipped' => 'secondary',
    'reversed' => 'danger',
    default => 'secondary',
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= url('allocation') ?>" class="small">← Money allocation</a>
        <h2 class="h5 mb-0 mt-1"><?= e($category['name']) ?> <?= $category['is_active'] ? '' : '<span class="badge bg-secondary">inactive</span>' ?></h2>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-4">
        <div class="stat-card">
            <div class="stat-label">Total allocated</div>
            <div class="stat-value"><?= money($summary['allocated']) ?></div>
            <div class="stat-hint">Into this fund</div>
        </div>
    </div>
    <div class="col-6 col-lg-4">
        <div class="stat-card">
            <div class="stat-label">Used</div>
            <div class="stat-value"><?= money($summary['used']) ?></div>
            <div class="stat-hint">Spent from this fund</div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="stat-card">
            <div class="stat-label">Remaining designated balance</div>
            <div class="stat-value"><?= money($summary['remaining']) ?></div>
            <div class="stat-hint">Internal designation, not a separate bank account</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Fund ledger</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Date</th><th>Source</th><th>Rule / type</th><th>Status</th><th class="text-end">Amount</th><th>Notes</th></tr></thead>
                    <tbody>
                    <?php foreach ($ledger as $entry): ?>
                        <?php
                        $rule = !empty($entry['rule_method'])
                            ? ['method' => $entry['rule_method'], 'value_amount' => $entry['rule_value'], 'target_balance' => $entry['rule_target']]
                            : null;
                        $label = $rule ? AllocationService::ruleDescription($rule) : status_label($entry['record_type']);
                        ?>
                        <tr>
                            <td class="text-nowrap"><?= e(human_date($entry['allocation_date'])) ?></td>
                            <td class="small">
                                <?php if ($entry['financial_transaction_id']): ?>
                                    <a href="<?= url('allocation/transaction', ['id' => (int) $entry['financial_transaction_id']]) ?>"><?= e($entry['tx_description'] ?: status_label($entry['tx_type'] ?? 'Transaction')) ?></a>
                                    <?php if ($entry['tx_void']): ?><span class="badge bg-secondary ms-1">void</span><?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Manual</span>
                                <?php endif; ?>
                                <?php if (!empty($entry['account_name'])): ?><div class="text-muted"><?= e($entry['account_name']) ?></div><?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($label) ?></td>
                            <td><span class="badge bg-<?= $statusClass($entry['status']) ?>"><?= e(status_label($entry['status'])) ?></span></td>
                            <td class="text-end amount <?= $entry['direction'] === 'in' ? 'amount-pos' : 'amount-neg' ?>">
                                <?= $entry['direction'] === 'in' ? '+' : '−' ?><?= money($entry['amount'], false) ?>
                            </td>
                            <td class="small text-muted"><?= e($entry['notes'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($ledger)): ?><tr><td colspan="6" class="text-center text-muted py-3">No activity in this fund yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header">Rules feeding this fund</div>
            <div class="card-body">
                <?php if (empty($rules)): ?>
                    <p class="text-muted small mb-0">No rule configured. Money is only added manually or by reassignment.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-0">
                        <?php foreach ($rules as $rule): ?>
                            <li class="mb-2">
                                <span class="badge bg-<?= $rule['is_active'] ? 'success' : 'secondary' ?>"><?= $rule['is_active'] ? 'Active' : 'Inactive' ?></span>
                                <span class="ms-1">Priority <?= (int) $rule['priority'] ?> · <?= e(AllocationService::ruleDescription($rule)) ?></span>
                                <?php if ($rule['max_allocation'] !== null): ?><div class="text-muted">Max <?= money($rule['max_allocation']) ?></div><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Spend from this fund</div>
            <div class="card-body">
                <form method="post" action="<?= url('allocation/spend-store') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <input type="hidden" name="allocation_category_id" value="<?= (int) $category['id'] ?>">
                    <div class="mb-2">
                        <label class="form-label">Amount</label>
                        <div class="input-group"><span class="input-group-text">₱</span><input type="number" step="0.01" min="0.01" max="<?= e((string) $summary['remaining']) ?>" name="amount" class="form-control" required></div>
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
                        <input type="date" name="allocation_date" class="form-control" value="<?= today() ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <input type="text" name="notes" class="form-control" maxlength="255" placeholder="What was it spent on?">
                    </div>
                    <button class="btn btn-primary w-100">Record spending</button>
                    <div class="form-text">Creates a real expense transaction and reduces this fund's remaining balance.</div>
                </form>
            </div>
        </div>
    </div>
</div>

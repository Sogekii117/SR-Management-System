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
$recordLabel = static function (array $record): string {
    if (!empty($record['rule_method'])) {
        return AllocationService::ruleDescription([
            'method' => $record['rule_method'],
            'value_amount' => $record['rule_value'],
            'target_balance' => $record['rule_target'],
        ]);
    }
    return match ($record['record_type']) {
        'manual' => 'Manual allocation',
        'reassignment' => 'Fund reallocation',
        'spend' => 'Fund spending',
        'reversal' => 'Reversal',
        default => 'Automatic',
    };
};
$ruleLabel = static function (array $rule): string {
    $text = $rule['method'] === 'percentage' ? 'Percentage'
        : ($rule['method'] === 'fixed' ? 'Fixed amount' : 'Target balance');
    $text .= ' · ' . AllocationService::ruleDescription($rule);
    if ($rule['max_allocation'] !== null) {
        $text .= ' · max ' . money($rule['max_allocation']);
    }
    return $text;
};
?>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Eligible money received</div>
            <div class="stat-value"><?= money($overview['eligible_inflow']) ?></div>
            <div class="stat-hint">Customer payments + income</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Designated to funds</div>
            <div class="stat-value"><?= money($overview['designated']) ?></div>
            <div class="stat-hint">A plan for money already in accounts, not extra cash</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Used from funds</div>
            <div class="stat-value"><?= money($overview['used']) ?></div>
            <div class="stat-hint">Recorded fund spending</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Unallocated eligible</div>
            <div class="stat-value"><?= money($overview['unallocated']) ?></div>
            <div class="stat-hint">Received but not designated</div>
        </div>
    </div>
</div>

<div class="alert alert-light border small">
    Allocation labels how eligible business money should be used. It never moves money or changes a financial account
    balance: the amounts under “Fund breakdown” are a plan for money already sitting in your accounts, not extra cash.
    Eligible receipts (customer payments and income) are allocated automatically using the rules below;
    transfers, expenses, supplier payments, debt payments, owner contributions and withdrawals are never allocated.
</div>

<!-- Fund breakdown -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Fund breakdown</span>
        <a href="<?= url('settings/taxonomy', ['type' => 'allocation-categories']) ?>" class="small">Manage funds</a>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Fund</th><th>Allocation rule</th><th class="text-end">Allocated</th><th class="text-end">Used</th><th class="text-end">Remaining</th></tr></thead>
            <tbody>
            <?php foreach ($funds as $fund): ?>
                <tr>
                    <td>
                        <a href="<?= url('allocation/fund', ['id' => (int) $fund['id']]) ?>" class="fw-semibold"><?= e($fund['name']) ?></a>
                        <?= $fund['is_active'] ? '' : ' <span class="badge bg-secondary">inactive</span>' ?>
                    </td>
                    <td class="small text-muted">
                        <?php if (empty($fund['rules'])): ?>
                            <span class="fst-italic">No rule configured</span>
                        <?php else: ?>
                            <?php foreach ($fund['rules'] as $rule): ?>
                                <div><?= e(AllocationService::ruleDescription($rule)) ?><?= $rule['is_active'] ? '' : ' (inactive)' ?></div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end amount"><?= money($fund['allocated']) ?></td>
                    <td class="text-end amount"><?= money($fund['used']) ?></td>
                    <td class="text-end amount fw-semibold"><?= money($fund['remaining']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($funds)): ?><tr><td colspan="5" class="text-center text-muted py-3">No funds yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Rules -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">Allocation rules <span class="text-muted fw-normal small">· processed by priority</span></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>#</th><th>Fund</th><th>Rule</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($rules as $rule): ?>
                        <tr>
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center gap-1">
                                    <span class="text-muted small"><?= (int) $rule['priority'] ?></span>
                                    <form method="post" action="<?= url('allocation/rule-priority') ?>" class="m-0">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $rule['id'] ?>">
                                        <input type="hidden" name="direction" value="up">
                                        <button class="btn btn-sm btn-link p-0" title="Move up">↑</button>
                                    </form>
                                    <form method="post" action="<?= url('allocation/rule-priority') ?>" class="m-0">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $rule['id'] ?>">
                                        <input type="hidden" name="direction" value="down">
                                        <button class="btn btn-sm btn-link p-0" title="Move down">↓</button>
                                    </form>
                                </div>
                            </td>
                            <td class="fw-semibold"><?= e($rule['category_name']) ?></td>
                            <td class="small"><?= e($ruleLabel($rule)) ?></td>
                            <td><span class="badge bg-<?= $rule['is_active'] ? 'success' : 'secondary' ?>"><?= $rule['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= url('allocation', ['edit_rule' => (int) $rule['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form method="post" action="<?= url('allocation/rule-toggle') ?>" class="d-inline">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $rule['id'] ?>">
                                    <button class="btn btn-sm btn-outline-secondary"><?= $rule['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                                <form method="post" action="<?= url('allocation/rule-delete') ?>" class="d-inline" data-confirm="Delete this allocation rule?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $rule['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($rules)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No rules yet. Incoming money stays unallocated until you add a rule.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Rule form -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><?= $editRule ? 'Edit rule #' . (int) $editRule['id'] : 'Add allocation rule' ?></div>
            <div class="card-body">
                <form method="post" action="<?= url('allocation/rule-store') ?>">
                    <?= Csrf::field() ?>
                    <?php if ($editRule): ?><input type="hidden" name="id" value="<?= (int) $editRule['id'] ?>"><?php endif; ?>
                    <div class="mb-2">
                        <label class="form-label">Fund</label>
                        <select name="allocation_category_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int) $category['id'] ?>" <?= $editRule && (int) $editRule['allocation_category_id'] === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-7">
                            <label class="form-label">Method</label>
                            <select name="method" class="form-select">
                                <?php foreach (AllocationService::METHODS as $method): ?>
                                    <option value="<?= e($method) ?>" <?= $editRule && $editRule['method'] === $method ? 'selected' : '' ?>>
                                        <?= $method === 'percentage' ? 'Percentage of base' : ($method === 'fixed' ? 'Fixed amount' : 'Fill to target') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label">Priority</label>
                            <input type="number" min="0" name="priority" class="form-control" value="<?= (int) ($editRule['priority'] ?? 100) ?>">
                        </div>
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col-sm-4">
                            <label class="form-label">Percent / amount</label>
                            <input type="number" step="0.01" min="0" name="value_amount" class="form-control" value="<?= e((string) ($editRule['value_amount'] ?? '')) ?>">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label">Target balance</label>
                            <input type="number" step="0.01" min="0" name="target_balance" class="form-control" value="<?= $editRule && $editRule['target_balance'] !== null ? e((string) $editRule['target_balance']) : '' ?>">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label">Max allocation</label>
                            <input type="number" step="0.01" min="0" name="max_allocation" class="form-control" value="<?= $editRule && $editRule['max_allocation'] !== null ? e((string) $editRule['max_allocation']) : '' ?>">
                        </div>
                    </div>
                    <div class="form-text mb-2">
                        Percentage uses the eligible amount after the reserve. Fixed gives a set amount. Target fills the fund
                        up to the target balance. Max caps each run.
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e((string) ($editRule['notes'] ?? '')) ?>">
                    </div>
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="rule-active" name="is_active" value="1" <?= (!$editRule || $editRule['is_active']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="rule-active">Active</label>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary"><?= $editRule ? 'Save changes' : 'Add rule' ?></button>
                        <?php if ($editRule): ?><a href="<?= url('allocation') ?>" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Manual designation -->
<div class="card mb-3">
    <div class="card-header">Manual designation <span class="text-muted fw-normal small">· never changes account balances</span></div>
    <div class="card-body">
        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-allocate" type="button">Allocate unallocated</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-reassign" type="button">Reassign between funds</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-spend" type="button">Spend from fund</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="tab-allocate">
                <form method="post" action="<?= url('allocation/manual-store') ?>" class="row g-2 align-items-end">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <div class="col-md-4">
                        <label class="form-label">Fund</label>
                        <select name="allocation_category_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" min="0.01" max="<?= e((string) $overview['unallocated']) ?>" name="amount" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="allocation_date" class="form-control" value="<?= today() ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" class="form-control" maxlength="255">
                    </div>
                    <div class="col-md-1"><button class="btn btn-primary w-100">Add</button></div>
                    <div class="col-12 form-text">Unallocated eligible funds: <strong><?= money($overview['unallocated']) ?></strong></div>
                </form>
            </div>
            <div class="tab-pane fade" id="tab-reassign">
                <form method="post" action="<?= url('allocation/reassign-store') ?>" class="row g-2 align-items-end">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <div class="col-md-3">
                        <label class="form-label">From fund</label>
                        <select name="from_category_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($funds as $fund): ?>
                                <option value="<?= (int) $fund['id'] ?>"><?= e($fund['name']) ?> (<?= money($fund['remaining']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">To fund</label>
                        <select name="to_category_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="allocation_date" class="form-control" value="<?= today() ?>">
                    </div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">Move</button></div>
                    <div class="col-12"><input type="text" name="notes" class="form-control" placeholder="Notes (optional)" maxlength="255"></div>
                </form>
            </div>
            <div class="tab-pane fade" id="tab-spend">
                <form method="post" action="<?= url('allocation/spend-store') ?>" class="row g-2 align-items-end">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <div class="col-md-3">
                        <label class="form-label">Fund</label>
                        <select name="allocation_category_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($funds as $fund): ?>
                                <option value="<?= (int) $fund['id'] ?>"><?= e($fund['name']) ?> (<?= money($fund['remaining']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Paid from account</label>
                        <select name="account_id" class="form-select" required>
                            <option value="">Select…</option>
                            <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="allocation_date" class="form-control" value="<?= today() ?>">
                    </div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">Spend</button></div>
                    <div class="col-12"><input type="text" name="notes" class="form-control" placeholder="What was it spent on? (optional)" maxlength="255"></div>
                    <div class="col-12 form-text">This records a real expense from the account and reduces the fund's remaining balance.</div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Recent eligible receipts -->
<div class="card mb-3">
    <div class="card-header">Recent eligible receipts</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Date</th><th>Source</th><th>Account</th><th class="text-end">Amount</th><th class="text-end">Base</th><th class="text-end">Allocated</th><th class="text-end">Unallocated</th></tr></thead>
            <tbody>
            <?php foreach ($eligible as $receipt): ?>
                <?php $left = max(0.0, round((float) $receipt['base'] - (float) $receipt['allocated'], 2)); ?>
                <tr>
                    <td class="text-nowrap"><?= e(human_date($receipt['transaction_date'])) ?></td>
                    <td>
                        <a href="<?= url('allocation/transaction', ['id' => (int) $receipt['id']]) ?>"><?= e($receipt['description'] ?: status_label($receipt['transaction_type'])) ?></a>
                        <div class="small text-muted"><?= e(status_label($receipt['transaction_type'])) ?></div>
                    </td>
                    <td><?= e($receipt['account_name']) ?></td>
                    <td class="text-end amount"><?= money($receipt['amount']) ?></td>
                    <td class="text-end amount"><?= money($receipt['base']) ?></td>
                    <td class="text-end amount amount-pos"><?= money($receipt['allocated']) ?></td>
                    <td class="text-end amount <?= $left > 0 ? 'text-muted' : '' ?>"><?= money($left) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($eligible)): ?><tr><td colspan="7" class="text-center text-muted py-3">No eligible receipts yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- History -->
<div class="card mb-3">
    <div class="card-header">Allocation history</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Date</th><th>Source</th><th>Fund</th><th>Rule applied</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($history as $record): ?>
                <tr>
                    <td class="text-nowrap"><?= e(human_date($record['allocation_date'])) ?></td>
                    <td class="small">
                        <?php if ($record['financial_transaction_id']): ?>
                            <a href="<?= url('allocation/transaction', ['id' => (int) $record['financial_transaction_id']]) ?>">
                                <?= e($record['tx_description'] ?: status_label($record['tx_type'] ?? 'Transaction')) ?>
                            </a>
                            <?php if ($record['tx_void']): ?><span class="badge bg-secondary ms-1">void</span><?php endif; ?>
                        <?php elseif ($record['record_type'] === 'reassignment'): ?>
                            <span class="text-muted">Between funds</span>
                        <?php else: ?>
                            <span class="text-muted">Manual</span>
                        <?php endif; ?>
                    </td>
                    <td><a href="<?= url('allocation/fund', ['id' => (int) $record['allocation_category_id']]) ?>"><?= e($record['category_name']) ?></a></td>
                    <td class="small text-muted"><?= e($recordLabel($record)) ?></td>
                    <td><span class="badge bg-<?= $statusClass($record['status']) ?>"><?= e(status_label($record['status'])) ?></span></td>
                    <td class="text-end amount <?= $record['direction'] === 'in' ? 'amount-pos' : 'amount-neg' ?>">
                        <?= $record['direction'] === 'in' ? '+' : '−' ?><?= money($record['amount'], false) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($history)): ?><tr><td colspan="6" class="text-center text-muted py-3">No allocation records yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Reserve settings -->
<div class="card">
    <div class="card-header">Allocation base reserve</div>
    <div class="card-body">
        <form method="post" action="<?= url('allocation/reserve-store') ?>" class="row g-2 align-items-end">
            <?= Csrf::field() ?>
            <div class="col-md-3">
                <label class="form-label">Reserve percent</label>
                <div class="input-group"><input type="number" step="0.01" min="0" max="100" name="reserve_percent" class="form-control" value="<?= e((string) $reservePercent) ?>"><span class="input-group-text">%</span></div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Fixed reserve</label>
                <div class="input-group"><span class="input-group-text">₱</span><input type="number" step="0.01" min="0" name="reserve_amount" class="form-control" value="<?= e((string) $reserveAmount) ?>"></div>
            </div>
            <div class="col-md-3"><button class="btn btn-primary">Save reserve</button></div>
            <div class="col-12 form-text">
                The allocation base for a receipt is its amount minus this reserve. A reserve does not move money;
                it only keeps part of each receipt unallocated. Default is zero.
            </div>
        </form>
    </div>
</div>

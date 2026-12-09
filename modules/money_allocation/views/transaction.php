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

$allocated = 0.0;
$reversed = 0.0;
foreach ($records as $record) {
    if ($record['direction'] === 'in' && in_array($record['status'], ['applied', 'partial'], true)) {
        $allocated += (float) $record['amount'];
    }
    if ($record['direction'] === 'in' && $record['status'] === 'reversed') {
        $reversed += (float) $record['amount'];
    }
}
$eligible = AllocationService::isEligible($tx['transaction_type']);
$hasAuto = false;
foreach ($records as $record) {
    if ($record['record_type'] === 'auto') {
        $hasAuto = true;
        break;
    }
}
$exclusionReason = null;
if ($tx['is_void']) {
    $exclusionReason = 'This transaction was voided, so its allocations were reversed and it cannot be allocated again.';
} elseif (!$eligible) {
    $exclusionReason = match ($tx['transaction_type']) {
        'transfer_in', 'transfer_out' => 'Transfers only move money between your accounts. They are not income, so they are not allocated.',
        'owner_contribution' => 'Owner contributions are capital put into the business, not sales income, so they are not allocated.',
        'owner_withdrawal', 'profit_distribution' => 'Owner withdrawals and profit distributions are not incoming business income, so they are not allocated.',
        'expense', 'supplier_payment', 'debt_payment' => 'This is money going out, not coming in, so it is not allocated.',
        default => 'Only customer payments and other business income are allocated.',
    };
} elseif (!$hasAuto) {
    $exclusionReason = $activeRuleCount > 0
        ? 'No active rule produced an allocation. Targets may already be met, or the reserve may cover the whole amount.'
        : 'No active allocation rules are configured yet.';
}
$reserve = AllocationService::reserveFor((float) $tx['amount']);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= url('allocation') ?>" class="small">← Money allocation</a>
    <?php if ($eligible && !$hasAuto && !$tx['is_void']): ?>
        <form method="post" action="<?= url('allocation/process') ?>" class="m-0">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int) $tx['id'] ?>">
            <button class="btn btn-sm btn-outline-primary">Run allocation rules</button>
        </form>
    <?php endif; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">Source transaction #<?= (int) $tx['id'] ?></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4">Date</dt><dd class="col-sm-8"><?= e(human_date($tx['transaction_date'])) ?></dd>
                    <dt class="col-sm-4">Type</dt><dd class="col-sm-8"><?= e(status_label($tx['transaction_type'])) ?> <?= $eligible ? '<span class="badge bg-success">allocation-eligible</span>' : '<span class="badge bg-secondary">not eligible</span>' ?></dd>
                    <dt class="col-sm-4">Account</dt><dd class="col-sm-8"><?= e($tx['account_name']) ?></dd>
                    <dt class="col-sm-4">Amount</dt><dd class="col-sm-8 amount"><?= money($tx['amount']) ?></dd>
                    <dt class="col-sm-4">Description</dt><dd class="col-sm-8"><?= e($tx['description'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Reference</dt><dd class="col-sm-8"><?= e($tx['reference_type'] ?? '—') ?><?= $tx['reference_id'] ? ' #' . (int) $tx['reference_id'] : '' ?></dd>
                    <dt class="col-sm-4">Recorded by</dt><dd class="col-sm-8"><?= e($tx['user_name'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Status</dt>
                    <dd class="col-sm-8">
                        <?php if ($tx['is_void']): ?>
                            <span class="badge bg-danger">Void</span> <span class="text-muted"><?= e($tx['void_reason'] ?? 'No reason recorded') ?></span>
                            <?php if (!empty($tx['voided_by_name'])): ?><div class="text-muted">by <?= e($tx['voided_by_name']) ?></div><?php endif; ?>
                        <?php else: ?>
                            <span class="badge bg-success">Posted</span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="row g-3">
            <div class="col-6"><div class="stat-card"><div class="stat-label">Currently allocated</div><div class="stat-value"><?= money($allocated) ?></div></div></div>
            <div class="col-6"><div class="stat-card"><div class="stat-label">Reversed</div><div class="stat-value"><?= money($reversed) ?></div></div></div>
            <div class="col-12">
                <div class="stat-card">
                    <div class="stat-label">Not currently designated</div>
                    <div class="stat-value"><?= money(max(0.0, (float) $tx['amount'] - $allocated)) ?></div>
                    <div class="stat-hint">Reserve and skipped rules can leave money unallocated</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($exclusionReason): ?>
    <div class="alert alert-light border small">
        <strong>Why this is not allocated:</strong> <?= e($exclusionReason) ?>
    </div>
<?php endif; ?>

<?php if ($eligible && !$tx['is_void']): ?>
    <div class="alert alert-light border small d-flex flex-wrap justify-content-between gap-2">
        <span>Allocation base: <?= money($tx['amount']) ?> − reserve <?= money($reserve) ?> = <strong><?= money(max(0, (float) $tx['amount'] - $reserve)) ?></strong></span>
        <span>The reserve stays in the account but is not designated to a fund.</span>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">How this receipt was distributed</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Fund</th><th>Rule applied</th><th>Type</th><th>Status</th><th class="text-end">Amount</th><th>Notes</th></tr></thead>
            <tbody>
            <?php foreach ($records as $record): ?>
                <?php
                $rule = !empty($record['rule_method'])
                    ? ['method' => $record['rule_method'], 'value_amount' => $record['rule_value'], 'target_balance' => $record['rule_target']]
                    : null;
                ?>
                <tr>
                    <td><a href="<?= url('allocation/fund', ['id' => (int) $record['allocation_category_id']]) ?>"><?= e($record['category_name']) ?></a></td>
                    <td class="small text-muted"><?= e($rule ? AllocationService::ruleDescription($rule) : status_label($record['record_type'])) ?></td>
                    <td class="small"><?= e(status_label($record['record_type'])) ?> · <?= $record['direction'] === 'in' ? 'in' : 'out' ?></td>
                    <td><span class="badge bg-<?= $statusClass($record['status']) ?>"><?= e(status_label($record['status'])) ?></span></td>
                    <td class="text-end amount <?= $record['direction'] === 'in' ? 'amount-pos' : 'amount-neg' ?>">
                        <?= $record['direction'] === 'in' ? '+' : '−' ?><?= money($record['amount'], false) ?>
                    </td>
                    <td class="small text-muted"><?= e($record['notes'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($records)): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">No allocation records for this transaction. It may be ineligible, or no active rules matched.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

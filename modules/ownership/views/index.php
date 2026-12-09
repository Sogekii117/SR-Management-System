<?php
use App\Core\Csrf;

$ownerOptions = function () use ($owners): string {
    $html = '<option value="">Select owner…</option>';
    foreach ($owners as $owner) {
        $html .= '<option value="' . (int) $owner['id'] . '">' . e($owner['name']) . '</option>';
    }
    return $html;
};
$accountOptions = function () use ($accounts): string {
    $html = '<option value="">No account (record only)</option>';
    foreach ($accounts as $account) {
        $html .= '<option value="' . (int) $account['id'] . '">' . e($account['name']) . '</option>';
    }
    return $html;
};
?>
<div class="row g-3 mb-3">
    <?php foreach ($owners as $owner): ?>
        <div class="col-md-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-label"><?= e($owner['name']) ?></div>
                <div class="stat-value"><?= number_format((float) ($owner['current_share']['share_percent'] ?? 0), 1) ?>%</div>
                <div class="stat-hint">Contributed <?= money($owner['contributed']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
    <div class="col-md-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-label">Total share</div>
            <div class="stat-value <?= abs($shareTotal - 100) > 0.001 ? 'text-danger' : '' ?>"><?= number_format($shareTotal, 1) ?>%</div>
            <div class="stat-hint"><?= abs($shareTotal - 100) > 0.001 ? 'Should total 100%' : 'Balanced' ?></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">Owners</div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Owner</th><th class="text-end">Share</th><th class="text-end">Withdrawn</th><th class="text-end">Profit</th></tr></thead>
                    <tbody>
                    <?php foreach ($owners as $owner): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($owner['name']) ?><?php if ($owner['username']): ?><div class="small text-muted">@<?= e($owner['username']) ?></div><?php endif; ?></td>
                            <td class="text-end"><?= number_format((float) ($owner['current_share']['share_percent'] ?? 0), 1) ?>%</td>
                            <td class="text-end amount"><?= money($owner['withdrawn']) ?></td>
                            <td class="text-end amount"><?= money($owner['distributed']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($owners)): ?><tr><td colspan="4" class="text-center text-muted py-3">No owners yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Set ownership share</div>
            <div class="card-body">
                <form method="post" action="<?= url('ownership/share-store') ?>">
                    <?= Csrf::field() ?>
                    <div class="mb-2">
                        <label class="form-label">Owner</label>
                        <select name="owner_id" class="form-select" required><?= $ownerOptions() ?></select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label">Share %</label>
                            <input type="number" step="0.001" min="0" max="100" name="share_percent" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Effective date</label>
                            <input type="date" name="effective_date" class="form-control" value="<?= today() ?>">
                        </div>
                    </div>
                    <div class="mb-2 mt-2">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" class="form-control">
                    </div>
                    <button class="btn btn-primary btn-sm w-100">Save share</button>
                </form>
                <hr>
                <form method="post" action="<?= url('ownership/owner-store') ?>" class="d-flex gap-2">
                    <?= Csrf::field() ?>
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="New owner name" required>
                    <button class="btn btn-sm btn-outline-primary text-nowrap">Add owner</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Owner money movements</div>
            <div class="card-body">
                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-contrib" type="button">Contributions</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-withdraw" type="button">Withdrawals</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-profit" type="button">Profit distributions</button></li>
                </ul>
                <div class="tab-content pt-3">
                    <div class="tab-pane fade show active" id="tab-contrib">
                        <form method="post" action="<?= url('ownership/contribution-store') ?>" class="row g-2 align-items-end mb-3">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                            <div class="col-sm-4"><label class="form-label small mb-0">Owner</label><select name="owner_id" class="form-select form-select-sm" required><?= $ownerOptions() ?></select></div>
                            <div class="col-sm-3"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required></div>
                            <div class="col-sm-2"><label class="form-label small mb-0">Date</label><input type="date" name="entry_date" class="form-control form-control-sm" value="<?= today() ?>"></div>
                            <div class="col-sm-3"><label class="form-label small mb-0">Account</label><select name="account_id" class="form-select form-select-sm"><?= $accountOptions() ?></select></div>
                            <div class="col-12 d-flex gap-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Notes"><button class="btn btn-sm btn-primary text-nowrap">Add contribution</button></div>
                        </form>
                        <?php $rows = $contributions; $amountKey = 'amount'; $dateKey = 'contribution_date'; require BASE_PATH . '/modules/ownership/views/owner-table.php'; ?>
                    </div>

                    <div class="tab-pane fade" id="tab-withdraw">
                        <form method="post" action="<?= url('ownership/withdrawal-store') ?>" class="row g-2 align-items-end mb-3">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                            <div class="col-sm-4"><label class="form-label small mb-0">Owner</label><select name="owner_id" class="form-select form-select-sm" required><?= $ownerOptions() ?></select></div>
                            <div class="col-sm-3"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required></div>
                            <div class="col-sm-2"><label class="form-label small mb-0">Date</label><input type="date" name="entry_date" class="form-control form-control-sm" value="<?= today() ?>"></div>
                            <div class="col-sm-3"><label class="form-label small mb-0">Account</label><select name="account_id" class="form-select form-select-sm"><?= $accountOptions() ?></select></div>
                            <div class="col-12 d-flex gap-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Notes"><button class="btn btn-sm btn-primary text-nowrap">Add withdrawal</button></div>
                        </form>
                        <?php $rows = $withdrawals; $dateKey = 'withdrawal_date'; require BASE_PATH . '/modules/ownership/views/owner-table.php'; ?>
                    </div>

                    <div class="tab-pane fade" id="tab-profit">
                        <form method="post" action="<?= url('ownership/distribution-store') ?>" class="row g-2 align-items-end mb-3">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                            <div class="col-sm-4"><label class="form-label small mb-0">Owner</label><select name="owner_id" class="form-select form-select-sm" required><?= $ownerOptions() ?></select></div>
                            <div class="col-sm-3"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required></div>
                            <div class="col-sm-2"><label class="form-label small mb-0">Date</label><input type="date" name="entry_date" class="form-control form-control-sm" value="<?= today() ?>"></div>
                            <div class="col-sm-3"><label class="form-label small mb-0">Account</label><select name="account_id" class="form-select form-select-sm"><?= $accountOptions() ?></select></div>
                            <div class="col-sm-4"><input type="text" name="period_label" class="form-control form-control-sm" placeholder="Period (e.g. 2026 Q1)"></div>
                            <div class="col-8 d-flex gap-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Notes"><button class="btn btn-sm btn-primary text-nowrap">Add distribution</button></div>
                        </form>
                        <?php $rows = $distributions; $dateKey = 'distribution_date'; require BASE_PATH . '/modules/ownership/views/owner-table.php'; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="form-text mt-2">A contribution, a withdrawal and a profit distribution are separate concepts and are recorded as different transaction types.</div>
    </div>
</div>

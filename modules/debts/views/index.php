<?php
?>
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-lg-4"><div class="stat-card"><div class="stat-label">Outstanding</div><div class="stat-value"><?= money($summary['outstanding']) ?></div><div class="stat-hint"><?= (int) $summary['open_count'] ?> open debts</div></div></div>
    <div class="col-12 col-lg-8 d-flex align-items-end justify-content-lg-end"><a href="<?= url('debts/create') ?>" class="btn btn-primary">New debt</a></div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Creditor</th><th>Date</th><th>Due</th><th class="text-end">Original</th><th class="text-end">Paid</th><th class="text-end">Outstanding</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($debts)): ?><tr><td colspan="8" class="text-center text-muted py-4">No debts recorded.</td></tr><?php endif; ?>
            <?php foreach ($debts as $debt): ?>
                <tr>
                    <td class="fw-semibold"><a href="<?= url('debts/view', ['id' => $debt['id']]) ?>"><?= e($debt['creditor_name']) ?></a></td>
                    <td class="text-nowrap"><?= e(human_date($debt['debt_date'])) ?></td>
                    <td class="text-nowrap"><?= e(human_date($debt['due_date'])) ?></td>
                    <td class="text-end amount"><?= money($debt['original_amount']) ?></td>
                    <td class="text-end amount"><?= money($debt['paid_total']) ?></td>
                    <td class="text-end amount fw-semibold"><?= money($debt['outstanding_balance']) ?></td>
                    <td><span class="badge bg-<?= badge_class($debt['status']) ?>"><?= e(status_label($debt['status'])) ?></span></td>
                    <td class="text-end"><a href="<?= url('debts/view', ['id' => $debt['id']]) ?>" class="btn btn-sm btn-outline-secondary">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="form-text mt-2">Debt payments are recorded as expenses once. Linking to a purchase order avoids recording the same cost twice.</div>

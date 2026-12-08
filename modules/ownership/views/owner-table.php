<?php
/** Partial for owner money tables. Expects $rows and $dateKey. */
?>
<div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Date</th><th>Owner</th><th>Account</th><th>Notes</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="5" class="text-center text-muted py-3">No records yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td class="text-nowrap"><?= e(human_date($row[$dateKey])) ?></td>
                <td><?= e($row['owner_name']) ?></td>
                <td class="text-muted small"><?= e($row['account_name'] ?? '—') ?></td>
                <td class="small text-muted"><?= e($row['notes'] ?? '') ?></td>
                <td class="text-end amount"><?= money($row['amount']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

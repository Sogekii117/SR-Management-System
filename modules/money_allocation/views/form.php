<?php
use App\Core\Csrf;
?>
<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="post" action="<?= url('allocation/store') ?>">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label class="form-label required">Category</label>
                <select name="allocation_category_id" class="form-select" required>
                    <option value="">Select…</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label required">Amount</label>
                    <div class="input-group"><span class="input-group-text">₱</span>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                    </div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label required">Date</label>
                    <input type="date" name="allocation_date" class="form-control" value="<?= today() ?>" required>
                </div>
            </div>
            <div class="mb-3 mt-3">
                <label class="form-label">Source account <span class="text-muted fw-normal">(informational)</span></label>
                <select name="source_account_id" class="form-select">
                    <option value="">Not specified</option>
                    <?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Notes</label>
                <textarea name="notes" rows="2" class="form-control"></textarea>
            </div>
            <div class="alert alert-light border small">This records a plan for the money only. No account balance changes.</div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary">Record allocation</button>
                <a href="<?= url('allocation') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

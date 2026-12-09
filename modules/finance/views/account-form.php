<?php
use App\Core\Csrf;
$isEdit = !empty($account['id']);
$value = fn (string $key, string $default = ''): string => e($account[$key] ?? $default);
$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
?>
<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="post" action="<?= url($isEdit ? 'accounts/update' : 'accounts/store') ?>">
            <?= Csrf::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $account['id'] ?>"><?php endif; ?>
            <div class="mb-3">
                <label class="form-label required">Account name</label>
                <input type="text" name="name" class="form-control" value="<?= $value('name') ?>" required>
                <?= $fieldError('name') ?>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label">Type</label>
                    <select name="type" class="form-select">
                        <?php foreach ($types as $type): ?>
                            <option value="<?= e($type) ?>" <?= ($account['type'] ?? 'cash') === $type ? 'selected' : '' ?>><?= e(status_label($type)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Opening balance</label>
                    <div class="input-group">
                        <span class="input-group-text">₱</span>
                        <input type="number" step="0.01" name="opening_balance" class="form-control" value="<?= $value('opening_balance', '0.00') ?>">
                    </div>
                    <div class="form-text">The starting amount. The current balance is this plus all posted transactions (voids excluded).</div>
                    <?= $fieldError('opening_balance') ?>
                </div>
            </div>
            <?php if ($isEdit): ?>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" <?= $account['is_active'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="is_active">Active</label>
                </div>
            <?php endif; ?>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add account' ?></button>
                <a href="<?= url('accounts') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

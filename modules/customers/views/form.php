<?php
use App\Core\Csrf;
$isEdit = !empty($customer['id']);
$value = fn (string $key, string $default = ''): string => e($customer[$key] ?? $default);
$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
?>
<div class="card" style="max-width:720px">
    <div class="card-body">
        <form method="post" action="<?= url($isEdit ? 'customers/update' : 'customers/store') ?>">
            <?= Csrf::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $customer['id'] ?>"><?php endif; ?>

            <div class="mb-3">
                <label class="form-label required">Name</label>
                <input type="text" name="name" class="form-control" value="<?= $value('name') ?>" required>
                <?= $fieldError('name') ?>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label">Contact number</label>
                    <input type="text" name="contact_number" class="form-control" value="<?= $value('contact_number') ?>">
                    <?= $fieldError('contact_number') ?>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= $value('email') ?>">
                    <?= $fieldError('email') ?>
                </div>
            </div>
            <div class="mb-3 mt-3">
                <label class="form-label">Address</label>
                <input type="text" name="address" class="form-control" value="<?= $value('address') ?>">
                <?= $fieldError('address') ?>
            </div>
            <div class="mb-4">
                <label class="form-label">Notes</label>
                <textarea name="notes" rows="3" class="form-control"><?= $value('notes') ?></textarea>
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add customer' ?></button>
                <a href="<?= url('customers') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

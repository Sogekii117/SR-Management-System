<?php
use App\Core\Csrf;
$isEdit = !empty($supplier['id']);
$value = fn (string $key, string $default = ''): string => e($supplier[$key] ?? $default);
$fieldError = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
?>
<div class="card" style="max-width:720px">
    <div class="card-body">
        <form method="post" action="<?= url($isEdit ? 'suppliers/update' : 'suppliers/store') ?>">
            <?= Csrf::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $supplier['id'] ?>"><?php endif; ?>

            <div class="mb-3">
                <label class="form-label required">Supplier name</label>
                <input type="text" name="name" class="form-control" value="<?= $value('name') ?>" required>
                <?= $fieldError('name') ?>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label">Contact person</label>
                    <input type="text" name="contact_person" class="form-control" value="<?= $value('contact_person') ?>">
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= $value('phone') ?>">
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= $value('email') ?>">
                    <?= $fieldError('email') ?>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Address</label>
                    <input type="text" name="address" class="form-control" value="<?= $value('address') ?>">
                </div>
            </div>
            <div class="mt-3">
                <div class="form-label fw-semibold">Online shop links <span class="text-muted fw-normal">(optional)</span></div>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Shopee</label>
                        <input type="text" inputmode="url" name="shopee_url" class="form-control" value="<?= $value('shopee_url') ?>" placeholder="https://shopee.ph/your-shop">
                        <?= $fieldError('shopee_url') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label">TikTok Shop</label>
                        <input type="text" inputmode="url" name="tiktok_url" class="form-control" value="<?= $value('tiktok_url') ?>" placeholder="https://www.tiktok.com/@your-shop">
                        <?= $fieldError('tiktok_url') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Website / other</label>
                        <input type="text" inputmode="url" name="website_url" class="form-control" value="<?= $value('website_url') ?>" placeholder="https://…">
                        <?= $fieldError('website_url') ?>
                    </div>
                </div>
                <div class="form-text">These appear as clickable buttons so you can reorder quickly when a material runs low.</div>
            </div>
            <div class="mb-3 mt-3">
                <label class="form-label">Notes</label>
                <textarea name="notes" rows="3" class="form-control"><?= $value('notes') ?></textarea>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add supplier' ?></button>
                <a href="<?= url('suppliers') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

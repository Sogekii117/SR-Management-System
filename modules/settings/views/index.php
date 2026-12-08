<?php
use App\Core\Csrf;
$get = fn (string $key, string $default = ''): string => e($settings[$key] ?? $default);
?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Business information</div>
            <div class="card-body">
                <form method="post" action="<?= url('settings/business') ?>">
                    <?= Csrf::field() ?>
                    <div class="mb-3">
                        <label class="form-label required">Business name</label>
                        <input type="text" name="business_name" class="form-control" value="<?= $get('business_name', 'SR Prints') ?>" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="business_phone" class="form-control" value="<?= $get('business_phone') ?>">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="business_email" class="form-control" value="<?= $get('business_email') ?>">
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label">Address</label>
                            <input type="text" name="business_address" class="form-control" value="<?= $get('business_address') ?>">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label">Currency symbol</label>
                            <input type="text" name="currency_symbol" class="form-control" value="<?= $get('currency_symbol', '₱') ?>">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-3">Save business information</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">Manage</div>
            <div class="list-group list-group-flush">
                <a href="<?= url('settings/users') ?>" class="list-group-item list-group-item-action d-flex justify-content-between">User accounts <span class="text-muted"><?= (int) $userCount ?></span></a>
                <a href="<?= url('accounts') ?>" class="list-group-item list-group-item-action d-flex justify-content-between">Financial accounts <span class="text-muted"><?= (int) $accountCount ?></span></a>
                <a href="<?= url('settings/activity') ?>" class="list-group-item list-group-item-action">Activity log</a>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Categories & units</div>
            <div class="list-group list-group-flush">
                <?php foreach ($taxonomies as $type => $meta): ?>
                    <a href="<?= url('settings/taxonomy', ['type' => $type]) ?>" class="list-group-item list-group-item-action"><?= e($meta['label']) ?></a>
                <?php endforeach; ?>
                <a href="<?= url('settings/conversions') ?>" class="list-group-item list-group-item-action">Unit conversions</a>
            </div>
        </div>
    </div>
</div>

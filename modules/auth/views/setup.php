<?php
use App\Core\Csrf;
$errors = $errors ?? [];
$old = $old ?? [];
$value = fn (string $key): string => e($old[$key] ?? '');
$error = fn (string $key): string => isset($errors[$key])
    ? '<div class="text-danger small mt-1">' . e($errors[$key]) . '</div>' : '';
$passwordField = function (string $name, string $label, bool $required = false) use ($error): string {
    $requiredAttr = $required ? ' required' : '';
    $requiredClass = $required ? ' required' : '';
    return '<label class="form-label' . $requiredClass . '">' . e($label) . '</label>'
        . '<div class="input-group">'
        . '<input type="password" name="' . e($name) . '" id="' . e($name) . '" class="form-control"' . $requiredAttr . '>'
        . '<button type="button" class="btn btn-outline-secondary password-toggle" data-target="' . e($name) . '" aria-label="Show password" aria-pressed="false">Show</button>'
        . '</div>'
        . $error($name);
};
?>
<h5 class="mb-1">Initial setup</h5>
<p class="text-muted small mb-3">Create the owner accounts. This page is available only before the first account exists.</p>

<form method="post" action="<?= url('auth/setup-store') ?>" autocomplete="off">
    <?= Csrf::field() ?>

    <fieldset class="mb-3">
        <legend class="fs-6 fw-semibold mb-2">Owner 1</legend>
        <div class="mb-2">
            <label class="form-label required">Name</label>
            <input type="text" name="owner1_name" class="form-control" value="<?= $value('owner1_name') ?>" required>
            <?= $error('owner1_name') ?>
        </div>
        <div class="row g-2">
            <div class="col-sm-6">
                <label class="form-label required">Username</label>
                <input type="text" name="owner1_username" class="form-control" value="<?= $value('owner1_username') ?>" required>
                <?= $error('owner1_username') ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label">Email</label>
                <input type="email" name="owner1_email" class="form-control" value="<?= $value('owner1_email') ?>">
                <?= $error('owner1_email') ?>
            </div>
        </div>
        <div class="row g-2 mt-0">
            <div class="col-sm-6">
                <?= $passwordField('owner1_password', 'Password', true) ?>
            </div>
            <div class="col-sm-6">
                <?= $passwordField('owner1_password_confirm', 'Confirm password', true) ?>
            </div>
        </div>
    </fieldset>

    <fieldset class="mb-3">
        <legend class="fs-6 fw-semibold mb-2">Owner 2 <span class="text-muted fw-normal">(optional)</span></legend>
        <div class="mb-2">
            <label class="form-label">Name</label>
            <input type="text" name="owner2_name" class="form-control" value="<?= $value('owner2_name') ?>">
            <?= $error('owner2_name') ?>
        </div>
        <div class="row g-2">
            <div class="col-sm-6">
                <label class="form-label">Username</label>
                <input type="text" name="owner2_username" class="form-control" value="<?= $value('owner2_username') ?>">
                <?= $error('owner2_username') ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label">Email</label>
                <input type="email" name="owner2_email" class="form-control" value="<?= $value('owner2_email') ?>">
                <?= $error('owner2_email') ?>
            </div>
        </div>
        <div class="row g-2 mt-0">
            <div class="col-sm-6">
                <?= $passwordField('owner2_password', 'Password') ?>
            </div>
            <div class="col-sm-6">
                <?= $passwordField('owner2_password_confirm', 'Confirm password') ?>
            </div>
        </div>
    </fieldset>

    <button type="submit" class="btn btn-primary w-100">Create owner accounts</button>
</form>

<?php
use App\Core\Csrf;
?>
<h5 class="mb-3">Welcome back</h5>

<?php if (!empty($needsSetup)): ?>
    <div class="alert alert-info small">
        No owner accounts exist yet.
        <a href="<?= url('auth/setup') ?>" class="alert-link">Run the initial setup</a> first.
    </div>
<?php endif; ?>

<form method="post" action="<?= url('auth/authenticate') ?>" autocomplete="off">
    <?= Csrf::field() ?>
    <div class="mb-3">
        <label class="form-label" for="username">Username</label>
        <input type="text" class="form-control" id="username" name="username" required autofocus>
    </div>
    <div class="mb-4">
        <label class="form-label" for="password">Password</label>
        <input type="password" class="form-control" id="password" name="password" required>
    </div>
    <button type="submit" class="btn btn-primary w-100">Log in</button>
</form>

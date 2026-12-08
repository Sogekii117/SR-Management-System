<?php
use App\Core\Csrf;
?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Users</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last login</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($user['name']) ?><?php if ($user['email']): ?><div class="small text-muted"><?= e($user['email']) ?></div><?php endif; ?></td>
                            <td>@<?= e($user['username']) ?></td>
                            <td><?= e(ucfirst($user['role'])) ?></td>
                            <td class="small text-muted"><?= e($user['last_login_at'] ? human_date($user['last_login_at']) : 'Never') ?></td>
                            <td><span class="badge bg-<?= $user['is_active'] ? 'success' : 'secondary' ?>"><?= $user['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end">
                                <?php if ((int) $user['id'] !== (int) $currentId): ?>
                                    <form method="post" action="<?= url('settings/users/toggle') ?>">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                        <button class="btn btn-sm btn-outline-<?= $user['is_active'] ? 'danger' : 'success' ?>"><?= $user['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="small text-muted">You</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Add a user</div>
            <div class="card-body">
                <form method="post" action="<?= url('settings/users/store') ?>">
                    <?= Csrf::field() ?>
                    <div class="mb-2"><label class="form-label">Name</label><input type="text" name="name" class="form-control" required></div>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label">Username</label><input type="text" name="username" class="form-control" required></div>
                        <div class="col-6"><label class="form-label">Role</label>
                            <select name="role" class="form-select"><option value="owner">Owner</option><option value="admin">Admin</option><option value="staff">Staff</option></select>
                        </div>
                    </div>
                    <div class="mb-2 mt-2"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                    <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required>
                        <div class="form-text">At least 8 characters.</div>
                    </div>
                    <button class="btn btn-primary w-100">Create user</button>
                </form>
            </div>
        </div>
    </div>
</div>

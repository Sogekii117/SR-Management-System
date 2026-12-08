<?php
use App\Core\Csrf;
?>
<div class="sr-subnav mb-3">
    <?php foreach ($taxonomies as $key => $item): ?>
        <a href="<?= url('settings/taxonomy', ['type' => $key]) ?>" class="<?= $key === $type ? 'active' : '' ?>"><?= e($item['label']) ?></a>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><?= e($meta['label']) ?></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Name</th><?php if ($type === 'units'): ?><th>Abbreviation</th><?php endif; ?><?php if ($meta['has_active']): ?><th>Status</th><?php endif; ?><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($rows)): ?><tr><td colspan="4" class="text-center text-muted py-3">Nothing here yet.</td></tr><?php endif; ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($row['name']) ?></td>
                            <?php if ($type === 'units'): ?><td><?= e($row['abbreviation']) ?></td><?php endif; ?>
                            <?php if ($meta['has_active']): ?>
                                <td><span class="badge bg-<?= $row['is_active'] ? 'success' : 'secondary' ?>"><?= $row['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <?php endif; ?>
                            <td class="text-end text-nowrap">
                                <?php if ($meta['has_active']): ?>
                                    <form method="post" action="<?= url('settings/taxonomy-toggle', ['type' => $type]) ?>" class="d-inline">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button class="btn btn-sm btn-outline-<?= $row['is_active'] ? 'danger' : 'success' ?>"><?= $row['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                    </form>
                                    <?php if (!$row['is_active']): ?>
                                        <form method="post" action="<?= url('settings/taxonomy-delete', ['type' => $type]) ?>" class="d-inline"
                                              data-confirm="Delete “<?= e($row['name']) ?>” permanently? This cannot be undone.">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <button class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    <?php endif; ?>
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
            <div class="card-header">Add new</div>
            <div class="card-body">
                <form method="post" action="<?= url('settings/taxonomy-store', ['type' => $type]) ?>">
                    <?= Csrf::field() ?>
                    <div class="mb-2">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <?php if ($type === 'units'): ?>
                        <div class="mb-2">
                            <label class="form-label">Abbreviation</label>
                            <input type="text" name="abbreviation" class="form-control" maxlength="10" required>
                        </div>
                    <?php endif; ?>
                    <button class="btn btn-primary w-100">Add</button>
                </form>
            </div>
        </div>
    </div>
</div>

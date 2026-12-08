<?php
use App\Core\Csrf;

$format = function (array $column, array $row) {
    $key = $column['key'];
    $value = $row[$key] ?? null;
    $type = $column['type'] ?? 'text';
    return match ($type) {
        'money' => money($value),
        'qty'   => qty($value),
        'date'  => human_date($value),
        'badge' => '<span class="badge bg-' . badge_class((string) $value) . '">' . e(status_label((string) $value)) . '</span>',
        'label' => e(status_label((string) $value)),
        default => e((string) ($value ?? '')),
    };
};
?>
<?php if ($showRange): ?>
    <form method="get" action="<?= url('reports') ?>" class="card card-body mb-3">
        <input type="hidden" name="r" value="<?= e($_GET['r'] ?? 'reports') ?>">
        <div class="row g-2 align-items-end">
            <div class="col-sm-4 col-md-3"><label class="form-label mb-1 small">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm"></div>
            <div class="col-sm-4 col-md-3"><label class="form-label mb-1 small">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm"></div>
            <div class="col-sm-4 col-md-2"><button class="btn btn-sm btn-outline-secondary w-100">Apply</button></div>
        </div>
    </form>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php foreach ($summaryCards as $card): ?>
        <div class="col-6 col-lg-3">
            <div class="stat-card">
                <div class="stat-label"><?= e($card['label']) ?></div>
                <div class="stat-value"><?= e($card['value']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><?= e($heading) ?></span>
        <span class="small text-muted"><?= count($rows) ?> row(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <?php foreach ($columns as $column): ?>
                        <th class="<?= ($column['align'] ?? '') === 'end' ? 'text-end' : '' ?>"><?= e($column['label']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="<?= count($columns) ?>" class="text-center text-muted py-4">No records for this selection.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <?php foreach ($columns as $column): ?>
                        <td class="<?= ($column['align'] ?? '') === 'end' ? 'text-end amount' : '' ?>"><?= $format($column, $row) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

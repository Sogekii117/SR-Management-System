<?php
use App\Core\Csrf;

$isEdit = !empty($edit['id']);
$prefill = $prefill ?? [];
$pick = static fn (string $key): string => (string) ($edit[$key] ?? (($prefill[$key] ?? 0) ?: ''));
$selectedMaterial = $pick('material_id');
$selectedFrom = $pick('from_unit_id');
$selectedTo = $pick('to_unit_id');
?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Material conversions</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Material</th><th>From</th><th>To</th><th class="text-end">Quantity</th><th>Status</th><th>Notes</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($conversions)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No conversions configured yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($conversions as $conversion): ?>
                        <tr>
                            <td>
                                <?php if ($conversion['material_id']): ?>
                                    <span class="fw-semibold"><?= e($conversion['material_name']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">Unassigned</span>
                                <?php endif; ?>
                            </td>
                            <td>1 <?= e($conversion['from_abbr']) ?></td>
                            <td>= <?= e($conversion['factor']) ?> <?= e($conversion['to_abbr']) ?></td>
                            <td class="text-end"><?= e($conversion['factor']) ?></td>
                            <td><span class="badge bg-<?= $conversion['is_active'] ? 'success' : 'secondary' ?>"><?= $conversion['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="small text-muted"><?= e($conversion['notes'] ?? '') ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= url('settings/conversions', ['edit' => $conversion['id']]) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form method="post" action="<?= url('settings/conversions-delete') ?>" class="d-inline" data-confirm="Remove this conversion?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $conversion['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="form-text mt-2">
            Conversions belong to one material only. A Pack → Sheet factor for Photo Paper never applies to Sticker Paper.
            Unassigned conversions are inactive until you edit them and choose a material.
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><?= $isEdit ? 'Edit conversion' : 'Add a conversion' ?></div>
            <div class="card-body">
                <?php if (!$isEdit && $selectedMaterial !== ''): ?>
                    <div class="alert alert-info py-2 small">
                        Pre-filled from a recipe that needs this conversion. Check the units, then enter how many of the “to” unit one “from” unit equals.
                    </div>
                <?php endif; ?>
                <form method="post" action="<?= url('settings/conversions-store') ?>" id="conversion-form">
                    <?= Csrf::field() ?>
                    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label required">Material</label>
                        <select name="material_id" class="form-select" required>
                            <option value="">Select material…</option>
                            <?php foreach ($materials as $material): ?>
                                <option value="<?= (int) $material['id'] ?>" data-label="<?= e($material['name']) ?>" <?= $selectedMaterial === (string) $material['id'] ? 'selected' : '' ?>>
                                    <?= e($material['name']) ?><?= $material['unit_abbr'] ? ' (stock: ' . e($material['unit_abbr']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label required">From unit</label>
                            <select name="from_unit_id" class="form-select" required>
                                <option value="">Select…</option>
                                <?php foreach ($units as $unit): ?>
                                    <option value="<?= (int) $unit['id'] ?>" data-label="<?= e($unit['abbreviation']) ?>" <?= $selectedFrom === (string) $unit['id'] ? 'selected' : '' ?>><?= e($unit['name']) ?> (<?= e($unit['abbreviation']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label required">To unit</label>
                            <select name="to_unit_id" class="form-select" required>
                                <option value="">Select…</option>
                                <?php foreach ($units as $unit): ?>
                                    <option value="<?= (int) $unit['id'] ?>" data-label="<?= e($unit['abbreviation']) ?>" <?= $selectedTo === (string) $unit['id'] ? 'selected' : '' ?>><?= e($unit['name']) ?> (<?= e($unit['abbreviation']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label required">Quantity / factor</label>
                            <input type="number" step="0.000001" min="0.000001" name="factor" class="form-control" value="<?= e($edit['factor'] ?? '') ?>" placeholder="e.g. 500" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Notes</label>
                            <input type="text" name="notes" class="form-control" value="<?= e($edit['notes'] ?? '') ?>" placeholder="Optional">
                        </div>
                    </div>

                    <div class="alert alert-light border small mt-3 mb-3" id="conversion-preview">
                        Choose a material and units to preview the conversion.
                    </div>

                    <div class="d-flex gap-2">
                        <button class="btn btn-primary"><?= $isEdit ? 'Update conversion' : 'Save conversion' ?></button>
                        <?php if ($isEdit): ?><a href="<?= url('settings/conversions') ?>" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
  const form = document.getElementById('conversion-form');
  if (!form) return;
  const material = form.querySelector('[name="material_id"]');
  const from = form.querySelector('[name="from_unit_id"]');
  const to = form.querySelector('[name="to_unit_id"]');
  const factor = form.querySelector('[name="factor"]');
  const preview = document.getElementById('conversion-preview');

  function label(select) {
    const option = select.selectedOptions[0];
    return option ? (option.dataset.label || option.textContent.trim()) : '';
  }
  function update() {
    if (!material.value || !from.value || !to.value || !factor.value) {
      preview.textContent = 'Choose a material and units to preview the conversion.';
      return;
    }
    preview.textContent = '1 ' + label(from) + ' of ' + label(material) + ' = ' + factor.value + ' ' + label(to);
  }
  [material, from, to, factor].forEach(function (field) {
    field.addEventListener('input', update);
    field.addEventListener('change', update);
  });
  update();
})();
</script>

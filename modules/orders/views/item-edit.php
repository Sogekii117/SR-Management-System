<?php
use App\Core\Csrf;
?>
<div class="mb-3">
    <a href="<?= url('orders/edit', ['id' => (int) $item['order_id']]) ?>" class="small">← Back to order <?= e($item['order_number']) ?></a>
</div>

<div class="card" style="max-width:720px">
    <div class="card-header">Edit order item</div>
    <div class="card-body">
        <div class="mb-3">
            <div class="fw-semibold"><?= e($item['product_name']) ?></div>
            <?php if ($item['variant_name']): ?><div class="small text-muted">Variant: <?= e($item['variant_name']) ?></div><?php endif; ?>
            <div class="small text-muted">List price at time: <?= money($item['calculated_unit_price']) ?> · Production: <?= e(status_label((string) ($item['production_status'] ?? 'not tracked'))) ?></div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger py-2 small"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= url('orders/item-update') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="order_id" value="<?= (int) $item['order_id'] ?>">
            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label">Quantity</label>
                    <input type="number" step="0.001" min="0.001" name="quantity" class="form-control" value="<?= e((string) $item['quantity']) ?>" required>
                </div>
                <div class="col-sm-4">
                    <label class="form-label">Unit price</label>
                    <input type="number" step="0.01" min="0" name="unit_price" class="form-control" value="<?= e((string) $item['final_unit_price']) ?>" required>
                </div>
                <div class="col-sm-4">
                    <label class="form-label">Line discount</label>
                    <input type="number" step="0.01" min="0" name="line_discount" class="form-control" value="<?= e((string) $item['line_discount']) ?>">
                </div>
                <div class="col-12">
                    <div class="row g-2">
                        <div class="col-sm-4">
                            <div class="small text-muted">Calculated price</div>
                            <div class="fw-semibold amount"><?= money($item['calculated_unit_price']) ?></div>
                        </div>
                        <div class="col-sm-4">
                            <div class="small text-muted">Est. unit cost</div>
                            <div class="fw-semibold amount"><?= $item['estimated_unit_cost'] !== null ? money($item['estimated_unit_cost']) : '—' ?></div>
                        </div>
                        <div class="col-sm-4">
                            <div class="small text-muted">Price difference</div>
                            <div class="fw-semibold amount"><?= money((float) $item['final_unit_price'] - (float) $item['calculated_unit_price']) ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Price adjustment reason <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="text" name="price_adjustment_reason" class="form-control" maxlength="255" value="<?= e($item['price_adjustment_reason'] ?? '') ?>" placeholder="e.g. negotiated bulk rate">
                </div>
                <div class="col-12">
                    <label class="form-label">Custom specifications / instructions</label>
                    <textarea name="notes" rows="3" class="form-control" placeholder="Dimensions, customer image, shirt color, finishing, production notes…"><?= e($item['notes'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="alert alert-light border small mt-3 mb-3">
                Material requirements are scaled from this item's existing recipe snapshot. Changes are blocked once
                materials are reserved/issued or production has started.
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary">Save item</button>
                <a href="<?= url('orders/edit', ['id' => (int) $item['order_id']]) ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php
use App\Core\Csrf;
?>
<div class="card" style="max-width:720px">
    <div class="card-body">
        <form method="post" action="<?= url('debts/store') ?>">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label class="form-label required">Creditor</label>
                <input type="text" name="creditor_name" class="form-control" required>
            </div>
            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label required">Original amount</label>
                    <div class="input-group"><span class="input-group-text">₱</span>
                        <input type="number" step="0.01" min="0.01" name="original_amount" class="form-control" required>
                    </div>
                </div>
                <div class="col-sm-4">
                    <label class="form-label required">Debt date</label>
                    <input type="date" name="debt_date" class="form-control" value="<?= today() ?>" required>
                </div>
                <div class="col-sm-4">
                    <label class="form-label">Due date</label>
                    <input type="date" name="due_date" class="form-control">
                </div>
                <div class="col-sm-12">
                    <label class="form-label">Related purchase order <span class="text-muted fw-normal">(optional)</span></label>
                    <select name="purchase_order_id" class="form-select">
                        <option value="">None</option>
                        <?php foreach ($purchaseOrders as $po): ?><option value="<?= (int) $po['id'] ?>"><?= e($po['po_number']) ?></option><?php endforeach; ?>
                    </select>
                    <div class="form-text">Link the debt that came from a purchase to avoid double-recording the expense.</div>
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="2" class="form-control"></textarea>
                </div>
            </div>
            <div class="d-flex gap-2 mt-3">
                <button class="btn btn-primary">Record debt</button>
                <a href="<?= url('debts') ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

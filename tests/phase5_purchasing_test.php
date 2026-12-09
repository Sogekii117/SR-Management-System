<?php
/**
 * Phase 5 purchasing, suppliers and supplier payments integration test.
 *
 * Runs inside a transaction that is rolled back at the end.
 * Usage: C:\xampp\php\php.exe tests\phase5_purchasing_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Services\PurchaseReceiptService;
use App\Services\PurchaseService;
use App\Services\StockService;
use App\Services\SupplierPaymentService;

final class RollbackTest extends RuntimeException
{
}

$_SESSION = ['user_id' => 1];
$pdo = Database::connection();
$marker = 'PHASE5-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
$passed = 0;

$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "  ok - {$message}\n";
};
$expectReject = static function (callable $callback, string $message) use ($check): void {
    $rejected = false;
    try {
        $callback();
    } catch (InvalidArgumentException $e) {
        $rejected = true;
    }
    $check($rejected, $message);
};
$near = static fn (float $a, float $b, float $tolerance = 0.001): bool => abs($a - $b) <= $tolerance;

try {
    Database::transaction(function () use ($pdo, $marker, $check, $expectReject, $near) {
        echo "Phase 5 purchasing and supplier test\n";

        $unit = static function (string $abbr) use ($pdo): int {
            $stmt = $pdo->prepare('SELECT id FROM units WHERE abbreviation = ? LIMIT 1');
            $stmt->execute([$abbr]);
            return (int) $stmt->fetchColumn();
        };
        $pack = $unit('pk');
        $sheet = $unit('sht');

        // ---- supplier + material + material-specific conversion --------
        $pdo->prepare('INSERT INTO suppliers (name, contact_person, phone, is_active) VALUES (?, ?, ?, 1)')
            ->execute(['Supplier ' . $marker, 'Ana', '09001234567']);
        $supplierId = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO materials (category_id, unit_id, name, min_stock, cost_per_unit, is_active) VALUES (NULL, ?, ?, 0, 1.00, 1)')
            ->execute([$sheet, 'Phase5 Paper ' . $marker]);
        $materialId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO unit_conversions (material_id, from_unit_id, to_unit_id, factor, is_active) VALUES (?, ?, ?, 500, 1)')
            ->execute([$materialId, $pack, $sheet]);
        StockService::record($materialId, 'initial', 'in', 100, 1.00, 'material', $materialId, 'Test opening', 1);

        // ---- supplier <-> material relationship ------------------------
        $pdo->prepare('INSERT INTO supplier_materials (supplier_id, material_id, supplier_material_name, last_price, purchase_unit_id)
                       VALUES (?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE last_price = VALUES(last_price)')
            ->execute([$supplierId, $materialId, 'Their Paper', 240, $pack]);
        $check((int) $pdo->query('SELECT COUNT(*) FROM supplier_materials WHERE supplier_id = ' . $supplierId . ' AND material_id = ' . $materialId)->fetchColumn() === 1,
            'a material can be linked to a supplier');

        // A second supplier for the same material (many suppliers per material).
        $pdo->prepare('INSERT INTO suppliers (name, is_active) VALUES (?, 1)')->execute(['Supplier B ' . $marker]);
        $supplierB = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO supplier_materials (supplier_id, material_id, last_price) VALUES (?, ?, 260)')
            ->execute([$supplierB, $materialId]);
        $check((int) $pdo->query('SELECT COUNT(*) FROM supplier_materials WHERE material_id = ' . $materialId)->fetchColumn() === 2,
            'one material can have multiple suppliers');

        // ---- create PO: no stock change, snapshots, totals ------------
        $physicalBefore = StockService::currentStock($materialId);
        $txBefore = (int) $pdo->query('SELECT COUNT(*) FROM financial_transactions')->fetchColumn();
        $pdo->prepare("INSERT INTO purchase_orders (po_number, supplier_id, order_date, expected_date, status, shipping_cost, discount_amount, created_by)
                       VALUES (?, ?, ?, ?, 'draft', 20, 10, 1)")
            ->execute(['PO-' . $marker, $supplierId, today(), date('Y-m-d', strtotime('+7 days'))]);
        $poId = (int) $pdo->lastInsertId();
        $itemId = PurchaseService::addItem($poId, $materialId, $pack, 2, 250, 1);

        $lastPriceNow = static fn (): float => (float) $pdo->query(
            'SELECT last_price FROM supplier_materials WHERE supplier_id = ' . $supplierId . ' AND material_id = ' . $materialId
        )->fetchColumn();
        $check($near($lastPriceNow(), 240), 'adding a draft purchase line does not change the supplier last price');

        $item = $pdo->query('SELECT * FROM purchase_order_items WHERE id = ' . $itemId)->fetch();
        $check($near((float) $item['unit_factor'], 500), 'the material-specific conversion is stored on the line');
        $check($near((float) $item['stock_quantity'], 1000), 'the ordered quantity is converted to the stock unit');
        $check($near((float) $item['stock_unit_cost'], 0.5), 'the unit price is normalized per stock unit');
        $check($item['material_name_snapshot'] !== '', 'the material name is snapshotted');
        $check($near(StockService::currentStock($materialId), $physicalBefore), 'creating a purchase order does not change stock');
        $check((int) $pdo->query('SELECT COUNT(*) FROM financial_transactions')->fetchColumn() === $txBefore, 'creating a purchase order does not create an expense');

        $po = $pdo->query('SELECT * FROM purchase_orders WHERE id = ' . $poId)->fetch();
        $check($near((float) $po['subtotal'], 500) && $near((float) $po['total_amount'], 510), 'the order total includes shipping and discount');

        // ---- draft cannot be received; place then receive -------------
        $expectReject(static fn () => PurchaseReceiptService::receive($poId, [$itemId => 1], today(), null, bin2hex(random_bytes(16)), 1),
            'a draft purchase order cannot be received');
        PurchaseService::place($poId);
        $check($pdo->query('SELECT status FROM purchase_orders WHERE id = ' . $poId)->fetchColumn() === 'ordered', 'a draft can be placed');
        $check($near($lastPriceNow(), 250), 'placing the order refreshes the supplier last price');

        $receiptToken = bin2hex(random_bytes(16));
        PurchaseReceiptService::receive($poId, [$itemId => 1], today(), 'Partial', $receiptToken, 1);
        $check($near(StockService::currentStock($materialId), $physicalBefore + 500), 'receiving one pack adds 500 sheets once');
        $check($pdo->query('SELECT status FROM purchase_orders WHERE id = ' . $poId)->fetchColumn() === 'partial', 'a partial delivery sets the partially received status');
        $expectReject(static fn () => PurchaseReceiptService::receive($poId, [$itemId => 1], today(), 'Dup', $receiptToken, 1),
            'duplicate receiving is rejected');
        $check($near(StockService::currentStock($materialId), $physicalBefore + 500), 'the rejected duplicate did not move stock again');

        // ---- editing outstanding quantities ---------------------------
        $expectReject(static fn () => PurchaseService::updateItem($itemId, 0.5, 250), 'the ordered quantity cannot drop below what was received');
        PurchaseService::updateItem($itemId, 3, 260);
        $check($near($lastPriceNow(), 250), 'editing an outstanding line does not change the supplier last price');
        $item = $pdo->query('SELECT * FROM purchase_order_items WHERE id = ' . $itemId)->fetch();
        $check($near((float) $item['quantity_received'], 1), 'editing does not change received quantities');
        $check($near((float) $item['quantity_ordered'], 3) && $near((float) $item['line_total'], 780), 'the outstanding quantity and line total can be edited');
        $expectReject(static fn () => PurchaseService::removeItem($itemId), 'a received line cannot be removed');

        PurchaseReceiptService::receive($poId, [$itemId => 2], today(), 'Rest', bin2hex(random_bytes(16)), 1);
        $check($near(StockService::currentStock($materialId), $physicalBefore + 1500), 'the remaining quantity can be received later');
        $check($pdo->query('SELECT status FROM purchase_orders WHERE id = ' . $poId)->fetchColumn() === 'received', 'the order becomes fully received');
        $expectReject(static fn () => PurchaseService::cancel($poId, 'Too late'), 'a fully received order cannot be cancelled');

        // ---- cancel a partially received order -----------------------
        $pdo->prepare("INSERT INTO purchase_orders (po_number, supplier_id, order_date, status, created_by) VALUES (?, ?, ?, 'draft', 1)")
            ->execute(['PO2-' . $marker, $supplierId, today()]);
        $po2 = (int) $pdo->lastInsertId();
        $item2 = PurchaseService::addItem($po2, $materialId, $pack, 2, 300, 1);
        $check($near($lastPriceNow(), 250), 'a second draft line still does not change the supplier last price');
        PurchaseService::place($po2);
        $check($near($lastPriceNow(), 300), 'placing the second order refreshes the supplier last price');
        PurchaseReceiptService::receive($po2, [$item2 => 1], today(), null, bin2hex(random_bytes(16)), 1);
        $stockAfterPartial = StockService::currentStock($materialId);
        PurchaseService::cancel($po2, 'No longer needed');
        $po2Row = $pdo->query('SELECT * FROM purchase_orders WHERE id = ' . $po2)->fetch();
        $check($po2Row['status'] === 'cancelled' && !empty($po2Row['cancelled_at']), 'a partially received order can be cancelled');
        $check($near((float) $pdo->query('SELECT quantity_received FROM purchase_order_items WHERE id = ' . $item2)->fetchColumn(), 1), 'cancelling keeps already received quantities');
        $check($near(StockService::currentStock($materialId), $stockAfterPartial), 'cancelling does not reverse received stock');
        $check((int) $pdo->query('SELECT COUNT(*) FROM purchase_receipts WHERE purchase_order_id = ' . $po2)->fetchColumn() === 1, 'cancelling keeps receipt history');
        $expectReject(static fn () => PurchaseReceiptService::receive($po2, [$item2 => 1], today(), null, bin2hex(random_bytes(16)), 1),
            'a cancelled order cannot be received');

        // ---- a cancelled draft never replaces the last known price ---
        $pdo->prepare("INSERT INTO purchase_orders (po_number, supplier_id, order_date, status, created_by) VALUES (?, ?, ?, 'draft', 1)")
            ->execute(['PO3-' . $marker, $supplierId, today()]);
        $po3 = (int) $pdo->lastInsertId();
        PurchaseService::addItem($po3, $materialId, $pack, 1, 400, 1);
        PurchaseService::cancel($po3, 'Draft discarded');
        $check($near($lastPriceNow(), 300), 'a cancelled draft does not replace the supplier last price');

        // ---- supplier payments: exactly one ledger row each ----------
        $accountId = (int) $pdo->query('SELECT id FROM financial_accounts ORDER BY id LIMIT 1')->fetchColumn();
        $txBefore = (int) $pdo->query('SELECT COUNT(*) FROM financial_transactions')->fetchColumn();
        $allocBefore = (int) $pdo->query('SELECT COUNT(*) FROM allocation_records')->fetchColumn();

        $paymentToken = bin2hex(random_bytes(16));
        $paymentId = SupplierPaymentService::record($supplierId, $poId, $accountId, 200, today(), 'Cash', 'REF-1', null, $paymentToken, 1);
        $check((int) $pdo->query('SELECT COUNT(*) FROM financial_transactions WHERE reference_type = \'supplier_payment\' AND reference_id = ' . $paymentId)->fetchColumn() === 1,
            'a supplier payment creates exactly one financial transaction');
        $check((int) $pdo->query('SELECT COUNT(*) FROM financial_transactions')->fetchColumn() === $txBefore + 1, 'no extra ledger rows are created');
        $check((int) $pdo->query('SELECT COUNT(*) FROM allocation_records')->fetchColumn() === $allocBefore, 'a supplier payment does not trigger money allocation');
        $expectReject(static fn () => SupplierPaymentService::record($supplierId, $poId, $accountId, 200, today(), 'Cash', 'REF-1', null, $paymentToken, 1),
            'a duplicate payment submission is rejected');
        $check((int) $pdo->query('SELECT COUNT(*) FROM financial_transactions')->fetchColumn() === $txBefore + 1, 'the rejected duplicate created no second ledger row');
        $expectReject(static fn () => SupplierPaymentService::record($supplierId, $poId, $accountId, 600, today(), 'Cash', 'REF-2', null, bin2hex(random_bytes(16)), 1),
            'a payment linked to a purchase order cannot exceed its remaining payable');
        $check((int) $pdo->query('SELECT COUNT(*) FROM financial_transactions')->fetchColumn() === $txBefore + 1, 'the rejected overpayment created no ledger row');

        $txId = (int) $pdo->query('SELECT financial_transaction_id FROM supplier_payments WHERE id = ' . $paymentId)->fetchColumn();
        SupplierPaymentService::void($paymentId, 'Wrong amount', 1);
        $check((int) $pdo->query('SELECT is_void FROM financial_transactions WHERE id = ' . $txId)->fetchColumn() === 1, 'voiding a payment voids its ledger row');
        $check((int) $pdo->query('SELECT is_void FROM supplier_payments WHERE id = ' . $paymentId)->fetchColumn() === 1, 'the payment is kept and marked void');
        $expectReject(static fn () => SupplierPaymentService::void($paymentId, 'Again', 1), 'a void payment cannot be voided twice');

        SupplierPaymentService::record($supplierId, null, $accountId, 50, today(), 'GCash', null, null, bin2hex(random_bytes(16)), 1);
        $check($near((float) $pdo->query('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE supplier_id = ' . $supplierId . ' AND is_void = 0')->fetchColumn(), 50),
            'a general supplier payment without a purchase order is supported');

        // ---- supplier received value uses actual receipts ------------
        $receivedValue = (float) $pdo->query(
            'SELECT COALESCE(SUM(COALESCE(pri.input_quantity, pri.quantity) * pri.unit_cost),0)
             FROM purchase_receipt_items pri
             JOIN purchase_receipts pr ON pr.id = pri.purchase_receipt_id
             JOIN purchase_orders po ON po.id = pr.purchase_order_id
             WHERE po.supplier_id = ' . $supplierId
        )->fetchColumn();
        $check($near($receivedValue, 1 * 250 + 2 * 260 + 1 * 300), 'supplier purchase value comes from receipt snapshots, not current prices');

        // ---- general overpayment is allowed and shows as a credit ----
        SupplierPaymentService::record($supplierId, null, $accountId, $receivedValue + 100, today(), 'Cash', null, null, bin2hex(random_bytes(16)), 1);
        $paidTotal = (float) $pdo->query('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE supplier_id = ' . $supplierId . ' AND is_void = 0')->fetchColumn();
        $check($paidTotal > $receivedValue, 'a general supplier payment may exceed the received value');
        $check(round($receivedValue - $paidTotal, 2) < 0, 'the resulting supplier balance is negative and is displayed as a credit');

        // ---- price tracking from placed orders ----------------------
        $lastPrice = (float) $pdo->query('SELECT last_price FROM supplier_materials WHERE supplier_id = ' . $supplierId . ' AND material_id = ' . $materialId)->fetchColumn();
        $check($near($lastPrice, 300), 'the supplier material price remembers the latest purchase price');

        throw new RollbackTest('rollback');
    });
} catch (RollbackTest $e) {
    echo "  cleanup - test transaction rolled back\n";
}

echo "PASS: {$passed} checks\n";

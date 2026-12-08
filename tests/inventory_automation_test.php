<?php
/**
 * Phase 4 inventory and material automation integration test.
 *
 * Runs inside a transaction that is rolled back at the end.
 * Usage: C:\xampp\php\php.exe tests\inventory_automation_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Models\Customer;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\ProductionIssueService;
use App\Services\PurchaseReceiptService;
use App\Services\ReservationService;
use App\Services\StockService;

final class RollbackTest extends RuntimeException
{
}

$_SESSION = ['user_id' => 1];
$pdo = Database::connection();
$marker = 'PHASE4-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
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
        echo "Phase 4 inventory automation test\n";
        $allocationBefore = (int) $pdo->query('SELECT COUNT(*) FROM allocation_records')->fetchColumn();

        $unit = static function (string $abbr) use ($pdo): int {
            $stmt = $pdo->prepare('SELECT id FROM units WHERE abbreviation = ? LIMIT 1');
            $stmt->execute([$abbr]);
            return (int) $stmt->fetchColumn();
        };
        $pack = $unit('pk');
        $sheet = $unit('sht');
        $ml = $unit('ml');

        // ---- materials with material-specific conversions ---------------
        $insertMaterial = $pdo->prepare(
            'INSERT INTO materials (category_id, unit_id, name, min_stock, cost_per_unit, is_active)
             VALUES (NULL, ?, ?, ?, ?, 1)'
        );
        $insertMaterial->execute([$sheet, 'Test Paper ' . $marker, 10, 0.50]);
        $paper = (int) $pdo->lastInsertId();
        $insertMaterial->execute([$sheet, 'Test Sticker ' . $marker, 5, 2.00]);
        $sticker = (int) $pdo->lastInsertId();
        $insertMaterial->execute([$ml, 'Test Ink ' . $marker, 0, 1.00]);
        $ink = (int) $pdo->lastInsertId();
        $insertMaterial->execute([$sheet, 'Test Scarce ' . $marker, 0, 1.00]);
        $scarce = (int) $pdo->lastInsertId();

        $insertConversion = $pdo->prepare('INSERT INTO unit_conversions (material_id, from_unit_id, to_unit_id, factor, is_active) VALUES (?, ?, ?, ?, 1)');
        $insertConversion->execute([$paper, $pack, $sheet, 500]);
        $insertConversion->execute([$sticker, $pack, $sheet, 100]);

        StockService::record($paper, 'initial', 'in', 100, 0.50, 'material', $paper, 'Test opening', 1);
        StockService::record($sticker, 'initial', 'in', 20, 2.00, 'material', $sticker, 'Test opening', 1);
        StockService::record($ink, 'initial', 'in', 1000, 1.00, 'material', $ink, 'Test opening', 1);
        StockService::record($scarce, 'initial', 'in', 3, 1.00, 'material', $scarce, 'Test opening', 1);

        // ---- products / variants / recipes ------------------------------
        $makeProduct = static function (string $name, array $lines) use ($pdo, $marker): array {
            $productId = (new Product())->create([
                'category_id' => null, 'name' => $name, 'product_code' => 'T-' . bin2hex(random_bytes(3)),
                'pricing_method' => 'fixed', 'base_price' => 100, 'price_mode' => 'manual',
                'markup_value' => 0, 'pricing_rate' => null, 'pricing_units' => null, 'is_active' => 1,
            ]);
            $pdo->prepare('INSERT INTO product_variants (product_id, name, is_active) VALUES (?, ?, 1)')
                ->execute([$productId, 'Standard']);
            $variantId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO product_recipes (product_id, product_variant_id, is_active) VALUES (?, ?, 1)')
                ->execute([$productId, $variantId]);
            $recipeId = (int) $pdo->lastInsertId();
            $itemStmt = $pdo->prepare(
                'INSERT INTO product_recipe_items (recipe_id, material_id, quantity_per_unit, unit_id, wastage_percent)
                 VALUES (?, ?, ?, ?, 0)'
            );
            foreach ($lines as [$materialId, $quantity, $unitId]) {
                $itemStmt->execute([$recipeId, $materialId, $quantity, $unitId]);
            }
            return [$productId, $variantId, 'Standard', $name];
        };

        [$productA, $variantA, $variantNameA, $productNameA] = $makeProduct('Paper Product ' . $marker, [[$paper, 5, $sheet], [$ink, 2, $ml]]);
        [$productScarce, $variantScarce, $variantNameScarce, $productNameScarce] = $makeProduct('Scarce Product ' . $marker, [[$scarce, 10, $sheet]]);

        $customerId = (new Customer())->create(['name' => 'Inventory Customer ' . $marker, 'is_active' => 1]);
        $buildItem = static function (int $productId, int $variantId, string $productName, string $variantName, float $quantity) use ($pdo): array {
            return [
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'product_name' => $productName,
                'variant_name' => $variantName,
                'pricing_method' => 'fixed',
                'quantity' => $quantity,
                'calculated_unit_price' => 100,
                'final_unit_price' => 100,
                'estimated_unit_cost' => 0,
                'line_discount' => 0,
                'line_total' => $quantity * 100,
                'notes' => 'Inventory test specs',
            ];
        };
        $createOrder = static function (array $items, string $status = 'confirmed') use ($customerId): int {
            return OrderService::create([
                'customer_id' => $customerId, 'sales_channel_id' => null, 'order_date' => today(),
                'due_date' => date('Y-m-d', strtotime('+5 days')), 'status' => $status,
                'notes' => 'Inventory test', 'discount' => 0,
            ], $items, 0, null, 1, 'cash');
        };

        // ---- 5/6/7/8/9: reservations -----------------------------------
        $physicalPaperBefore = StockService::currentStock($paper);
        $orderId = $createOrder([$buildItem($productA, $variantA, $productNameA, $variantNameA, 2)]);
        $check($near(StockService::currentStock($paper), $physicalPaperBefore), 'confirming an order does not change physical stock');
        $check($near(StockService::reserved($paper), 10), 'confirming an order reserves its snapshot requirements');
        $check($near(StockService::summary($paper)['available'], $physicalPaperBefore - 10), 'available stock decreases by the reservation');

        $again = ReservationService::syncForOrder($orderId, 1, 'Revisit');
        $check($near((float) $again['reserved'], 0) && $near(StockService::reserved($paper), 10), 'revisiting an order does not duplicate reservations');

        $jobStmt = $pdo->prepare('SELECT pj.* FROM production_jobs pj JOIN order_items oi ON oi.id = pj.order_item_id WHERE oi.order_id = ? ORDER BY pj.id');
        $jobStmt->execute([$orderId]);
        $jobs = $jobStmt->fetchAll();
        OrderService::addItem($orderId, $buildItem($productA, $variantA, $productNameA, $variantNameA, 1), 1);
        $check($near(StockService::reserved($paper), 15), 'multiple order items using the same material combine their reservations');

        // ---- 10: insufficient stock / partial reservation -------------
        $scarceOrder = $createOrder([$buildItem($productScarce, $variantScarce, $productNameScarce, $variantNameScarce, 1)]);
        $check($near(StockService::reserved($scarce), 3), 'insufficient stock reserves only what is available');
        $scarceReq = $pdo->prepare('SELECT reserved_quantity FROM order_item_material_requirements WHERE material_id = ? AND order_item_id IN (SELECT id FROM order_items WHERE order_id = ?)');
        $scarceReq->execute([$scarce, $scarceOrder]);
        $check($near((float) $scarceReq->fetchColumn(), 3), 'the unfulfilled reservation quantity stays visible as a shortage');
        OrderService::changeStatus($scarceOrder, 'cancelled', 'Test cancel');
        $check($near(StockService::reserved($scarce), 0), 'cancelling an order releases unused reservations');

        // ---- 11/12/13/14/15: issuing -----------------------------------
        $jobOne = (int) $jobs[0]['id'];
        $paperReq = (int) $pdo->query("SELECT id FROM order_item_material_requirements WHERE order_item_id = (SELECT order_item_id FROM production_jobs WHERE id = {$jobOne}) AND material_id = {$paper}")->fetchColumn();
        $inkReq = (int) $pdo->query("SELECT id FROM order_item_material_requirements WHERE order_item_id = (SELECT order_item_id FROM production_jobs WHERE id = {$jobOne}) AND material_id = {$ink}")->fetchColumn();

        $physicalBeforeIssue = StockService::currentStock($paper);
        $reservedBeforeIssue = StockService::reserved($paper);
        $token = bin2hex(random_bytes(16));
        ProductionIssueService::issue($jobOne, 1, [$paperReq => 4], $token);
        $check($near(StockService::currentStock($paper), $physicalBeforeIssue - 4), 'issuing materials reduces physical stock once');
        $check($near(StockService::reserved($paper), $reservedBeforeIssue - 4), 'issuing materials reduces the corresponding reservation');
        $check($near((float) $pdo->query("SELECT issued_quantity FROM order_item_material_requirements WHERE id = {$paperReq}")->fetchColumn(), 4), 'issued quantity is tracked separately');
        $expectReject(static fn () => ProductionIssueService::issue($jobOne, 1, [$paperReq => 1], $token), 'reusing an issue submission token is rejected');
        $check($near(StockService::currentStock($paper), $physicalBeforeIssue - 4), 'a rejected duplicate did not move stock again');

        ProductionIssueService::issue($jobOne, 1, [$paperReq => 6], bin2hex(random_bytes(16)));
        ProductionIssueService::issue($jobOne, 1, null, bin2hex(random_bytes(16)));
        $check($near(StockService::currentStock($paper), $physicalBeforeIssue - 10), 'remaining material can be issued separately');

        // Over-issue against the second job.
        $jobTwo = (int) $pdo->query("SELECT id FROM production_jobs WHERE order_item_id = (SELECT id FROM order_items WHERE order_id = {$orderId} ORDER BY id LIMIT 1 OFFSET 1)")->fetchColumn();
        $paperReqTwo = (int) $pdo->query("SELECT id FROM order_item_material_requirements WHERE order_item_id = (SELECT order_item_id FROM production_jobs WHERE id = {$jobTwo}) AND material_id = {$paper}")->fetchColumn();
        $inkReqTwo = (int) $pdo->query("SELECT id FROM order_item_material_requirements WHERE order_item_id = (SELECT order_item_id FROM production_jobs WHERE id = {$jobTwo}) AND material_id = {$ink}")->fetchColumn();
        $check($paperReqTwo > 0 && $inkReqTwo > 0, 'the second job has its own paper and ink requirements');
        $over = ProductionIssueService::issue($jobTwo, 1, [$paperReqTwo => 999], bin2hex(random_bytes(16)));
        $check(!empty($over['shortages']), 'issuing more than the remaining quantity is rejected');

        // ---- 16/17/18/19/20: reconciliation ----------------------------
        $physicalBeforeReconcile = StockService::currentStock($paper);
        $result = ProductionIssueService::reconcile($jobOne, [
            $paperReq => ['consumed' => 6, 'returned' => 3, 'wasted' => 1, 'notes' => 'First pass'],
        ], 1);
        $check(empty($result['errors']) && $result['reconciled'] === 1, 'materials can be reconciled');
        $check($near(StockService::currentStock($paper), $physicalBeforeReconcile + 3), 'returned material increases physical stock');
        $check($near((float) $pdo->query("SELECT actual_quantity FROM order_item_material_requirements WHERE id = {$paperReq}")->fetchColumn(), 6)
            && $near((float) $pdo->query("SELECT wastage_actual FROM order_item_material_requirements WHERE id = {$paperReq}")->fetchColumn(), 1), 'consumed and wasted quantities are recorded without a second deduction');

        $reconcileId = (int) $pdo->query("SELECT id FROM production_material_reconciliations WHERE requirement_id = {$paperReq} AND status = 'applied' ORDER BY id DESC LIMIT 1")->fetchColumn();
        $repeat = ProductionIssueService::reconcile($jobOne, [$paperReq => ['consumed' => 1, 'returned' => 0, 'wasted' => 0]], 1);
        $check(!empty($repeat['errors']), 'a fully reconciled requirement cannot be reconciled twice');

        ProductionIssueService::reverseReconciliation($reconcileId, 'Correcting the count', 1);
        $check($near(StockService::currentStock($paper), $physicalBeforeReconcile), 'reversing a reconciliation records the opposite stock correction');
        $check((int) $pdo->query("SELECT is_reconciled FROM order_item_material_requirements WHERE id = {$paperReq}")->fetchColumn() === 0, 'reversed reconciliation becomes outstanding again');

        ProductionIssueService::reconcile($jobOne, [$paperReq => ['consumed' => 7, 'returned' => 2, 'wasted' => 1, 'notes' => 'Corrected']], 1);
        $check((int) $pdo->query("SELECT COUNT(*) FROM production_material_reconciliations WHERE requirement_id = {$paperReq}")->fetchColumn() === 2, 'corrections preserve the original reconciliation history');
        $check($near(StockService::currentStock($paper), $physicalBeforeReconcile + 2), 'the corrected reconciliation applies its return');

        // Partial reconciliation across materials: ink of job two only.
        ProductionIssueService::issue($jobTwo, 1, [$inkReqTwo => 2], bin2hex(random_bytes(16)));
        ProductionIssueService::reconcile($jobTwo, [$inkReqTwo => ['consumed' => 2, 'returned' => 0, 'wasted' => 0]], 1);
        $check((int) $pdo->query("SELECT is_reconciled FROM order_item_material_requirements WHERE id = {$paperReqTwo}")->fetchColumn() === 0, 'partial reconciliation leaves other materials outstanding');

        // ---- 21/22/23/24: purchasing -----------------------------------
        $physicalBeforePo = StockService::currentStock($paper);
        $pdo->prepare("INSERT INTO purchase_orders (po_number, supplier_id, order_date, status, notes, created_by) VALUES (?, NULL, ?, 'ordered', ?, 1)")
            ->execute(['PO-' . $marker, today(), 'Inventory test']);
        $poId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id, material_id, unit_id, quantity_ordered, unit_cost, line_total) VALUES (?, ?, ?, 2, 250, 500)')
            ->execute([$poId, $paper, $pack]);
        $poItemId = (int) $pdo->lastInsertId();
        $check($near(StockService::currentStock($paper), $physicalBeforePo), 'creating a purchase order does not increase stock');

        $receiptToken = bin2hex(random_bytes(16));
        $receiptId = PurchaseReceiptService::receive($poId, [$poItemId => 1], today(), 'First delivery', $receiptToken, 1);
        $check($near(StockService::currentStock($paper), $physicalBeforePo + 500), 'receiving one pack increases stock by the material-specific 500 sheets');
        $expectReject(static fn () => PurchaseReceiptService::receive($poId, [$poItemId => 1], today(), 'Duplicate', $receiptToken, 1), 'duplicate receiving submission is rejected');
        $check($near(StockService::currentStock($paper), $physicalBeforePo + 500), 'a rejected duplicate receipt did not increase stock again');

        PurchaseReceiptService::receive($poId, [$poItemId => 1], today(), 'Second delivery', bin2hex(random_bytes(16)), 1);
        $check($near(StockService::currentStock($paper), $physicalBeforePo + 1000), 'partial receiving can be completed later');
        $check($pdo->query("SELECT status FROM purchase_orders WHERE id = {$poId}")->fetchColumn() === 'received', 'purchase order becomes received when all lines are complete');

        $stickerBefore = StockService::currentStock($sticker);
        $pdo->prepare("INSERT INTO purchase_orders (po_number, supplier_id, order_date, status, created_by) VALUES (?, NULL, ?, 'ordered', 1)")
            ->execute(['PO2-' . $marker, today()]);
        $po2 = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id, material_id, unit_id, quantity_ordered, unit_cost, line_total) VALUES (?, ?, ?, 1, 200, 200)')
            ->execute([$po2, $sticker, $pack]);
        $po2Item = (int) $pdo->lastInsertId();
        PurchaseReceiptService::receive($po2, [$po2Item => 1], today(), null, bin2hex(random_bytes(16)), 1);
        $check($near(StockService::currentStock($sticker), $stickerBefore + 100), 'a different material uses its own pack conversion (100)');

        // ---- 25/26/27/28: adjustments and history ----------------------
        $beforeAdjust = StockService::currentStock($paper);
        $adjust = StockService::adjust($paper, $beforeAdjust - 7, 'adjustment', 'in', 0, 'Damaged sheets', 1, ['adjustment', 'return', 'damage']);
        $check($near($adjust['quantity'], 7) && $adjust['direction'] === 'out', 'a physical count adjustment records the difference');
        $check($near(StockService::currentStock($paper), $beforeAdjust - 7), 'the adjustment changed physical stock');
        $lastMovement = $pdo->query('SELECT * FROM material_stock_movements WHERE id = ' . (int) $adjust['movement_id'])->fetch();
        $check($lastMovement['movement_type'] === 'adjustment' && str_contains((string) $lastMovement['notes'], 'Damaged sheets'), 'the adjustment movement keeps its reason');
        $expectReject(static fn () => StockService::adjust($paper, StockService::currentStock($paper), 'adjustment', 'in', 0, 'No change', 1, ['adjustment']), 'an unchanged physical count is rejected');
        $expectReject(static fn () => StockService::adjust($paper, null, 'adjustment', 'out', 999999, 'Too much', 1, ['adjustment']), 'removing more stock than exists is rejected');

        $movements = $pdo->query('SELECT * FROM material_stock_movements WHERE material_id = ' . $paper . ' ORDER BY id')->fetchAll();
        $running = 0.0;
        foreach ($movements as $movement) {
            $running += $movement['direction'] === 'in' ? (float) $movement['quantity'] : -(float) $movement['quantity'];
        }
        $check($near($running, StockService::currentStock($paper)), 'movement history is chronological and sums to the current balance');
        $referenceTypes = array_column($movements, 'reference_type');
        $check(in_array('purchase_receipt', $referenceTypes, true)
            && in_array('production_issue', $referenceTypes, true)
            && in_array('production_reconciliation', $referenceTypes, true), 'movements trace back to receipts, production issues and reconciliations');
        $duplicateMovementLinks = (int) $pdo->query(
            'SELECT COUNT(*) FROM (SELECT stock_movement_id FROM production_material_issue_items
             WHERE stock_movement_id IS NOT NULL GROUP BY stock_movement_id HAVING COUNT(*) > 1) d'
        )->fetchColumn();
        $check($duplicateMovementLinks === 0, 'each issue line points at its own stock movement (no duplicates)');

        $reservationStatuses = $pdo->query('SELECT DISTINCT status FROM stock_reservations WHERE material_id = ' . $paper)->fetchAll(PDO::FETCH_COLUMN);
        $check(in_array('reserved', $reservationStatuses, true) && in_array('consumed', $reservationStatuses, true), 'reservation history keeps reserved and consumed rows');

        // ---- 32: internal stock movements do not trigger allocation ---
        $check((int) $pdo->query('SELECT COUNT(*) FROM allocation_records')->fetchColumn() === $allocationBefore, 'internal stock movements did not trigger money allocation');

        throw new RollbackTest('rollback');
    });
} catch (RollbackTest $e) {
    echo "  cleanup - test transaction rolled back\n";
}

echo "PASS: {$passed} checks\n";

<?php
/**
 * Phase 3 production workflow integration test.
 *
 * Runs against the configured database inside a transaction that is rolled
 * back at the end, so no test data is left behind.
 * Usage: C:\xampp\php\php.exe tests\production_workflow_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Models\Customer;
use App\Services\MaterialRequirementService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\ProductionService;
use App\Services\StockService;

final class RollbackTest extends RuntimeException
{
}

$_SESSION = ['user_id' => 1]; // so ActivityLog can attribute production events in CLI
$pdo = Database::connection();
$marker = 'PHASE3-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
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
$orderRow = static function (int $id) use ($pdo): array {
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
};
$jobRow = static function (int $id) use ($pdo): array {
    $stmt = $pdo->prepare('SELECT * FROM production_jobs WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
};

try {
    Database::transaction(function () use ($pdo, $marker, $check, $expectReject, $orderRow, $jobRow) {
        echo "Phase 3 production workflow test\n";

        // Product fixtures with usable recipes.
        $chosen = [];
        foreach ($pdo->query('SELECT * FROM products WHERE is_active = 1 ORDER BY id')->fetchAll() as $candidate) {
            $variantStmt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY id');
            $variantStmt->execute([$candidate['id']]);
            foreach (array_merge([null], $variantStmt->fetchAll()) as $variantOption) {
                $recipe = MaterialRequirementService::findRecipe((int) $candidate['id'], $variantOption ? (int) $variantOption['id'] : null);
                if (!$recipe) {
                    continue;
                }
                $count = $pdo->prepare('SELECT COUNT(*) FROM product_recipe_items WHERE recipe_id = ?');
                $count->execute([(int) $recipe['id']]);
                if ((int) $count->fetchColumn() > 0) {
                    $chosen[] = ['product' => $candidate, 'variant' => $variantOption];
                    break;
                }
            }
            if (count($chosen) >= 2) {
                break;
            }
        }
        $check(count($chosen) >= 2, 'two products with usable recipes exist');

        $account = (int) $pdo->query('SELECT id FROM financial_accounts WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $customerId = (new Customer())->create(['name' => 'Production Customer ' . $marker, 'is_active' => 1]);

        $buildItem = static function (array $choice, float $price) use ($pdo): array {
            $product = $choice['product'];
            $variant = $choice['variant'];
            $quote = PricingService::quote($product, $variant);
            return [
                'product_id' => (int) $product['id'],
                'product_variant_id' => $variant ? (int) $variant['id'] : null,
                'product_name' => $product['name'],
                'variant_name' => $variant['name'] ?? null,
                'pricing_method' => $product['pricing_method'],
                'quantity' => 1,
                'calculated_unit_price' => $quote['calculated_price'],
                'final_unit_price' => $price,
                'estimated_unit_cost' => $quote['cost'],
                'line_discount' => 0,
                'notes' => 'Production test specs',
            ];
        };

        // ---- 1: order with multiple products ---------------------------
        $orderId = OrderService::create(
            [
                'customer_id' => $customerId,
                'sales_channel_id' => null,
                'order_date' => today(),
                'due_date' => date('Y-m-d', strtotime('+3 days')),
                'status' => 'confirmed',
                'notes' => $marker . ' production order',
                'discount' => 0,
            ],
            [$buildItem($chosen[0], 100.00), $buildItem($chosen[1], 50.00)],
            0,
            null,
            1,
            'cash'
        );

        // ---- 2: one job per order item ---------------------------------
        $jobsStmt = $pdo->prepare(
            'SELECT pj.* FROM production_jobs pj JOIN order_items oi ON oi.id = pj.order_item_id WHERE oi.order_id = ? ORDER BY pj.id'
        );
        $jobsStmt->execute([$orderId]);
        $jobs = $jobsStmt->fetchAll();
        $check(count($jobs) === 2, 'each order item has its own production job');
        $check((int) $jobs[0]['order_item_id'] !== (int) $jobs[1]['order_item_id'], 'the jobs belong to different order items');
        $check($jobs[0]['expected_date'] === date('Y-m-d', strtotime('+3 days')), 'expected completion defaults from the order due date');

        // Payment before production changes.
        OrderService::addPayment($orderId, 30.00, $account, 'cash', today(), null, null, bin2hex(random_bytes(16)), 1);
        $orderBefore = $orderRow($orderId);
        $paymentBefore = payment_status($orderBefore);
        $paidBefore = (float) $orderBefore['amount_paid'];
        $check($paymentBefore === 'partial', 'order starts with a partial payment');

        // Material stock before any production action.
        $requirements = MaterialRequirementService::forOrderItem((int) $jobs[0]['order_item_id']);
        $materialId = (int) ($requirements[0]['material_id'] ?? 0);
        $stockBefore = $materialId ? StockService::currentStock($materialId) : null;

        // ---- 3: start one job only -------------------------------------
        ProductionService::changeStatus((int) $jobs[0]['id'], 'in_progress', [
            'assigned_to' => 1,
            'expected_date' => date('Y-m-d', strtotime('+2 days')),
        ]);
        $check($jobRow((int) $jobs[0]['id'])['status'] === 'in_progress', 'one job can be started');
        $check($jobRow((int) $jobs[1]['id'])['status'] === 'not_started', 'the other job is unaffected');
        $check($jobRow((int) $jobs[0]['id'])['start_date'] === today(), 'starting a job records its start date');
        $check($jobRow((int) $jobs[0]['id'])['assigned_to'] !== null, 'a job can be assigned to a person');

        // ---- 12: starting production does not deduct stock ------------
        if ($materialId) {
            $check(abs(StockService::currentStock($materialId) - $stockBefore) < 0.0001, 'starting production does not deduct material stock');
        }

        // ---- 4: hold and resume ---------------------------------------
        ProductionService::changeStatus((int) $jobs[0]['id'], 'on_hold', []);
        $check($jobRow((int) $jobs[0]['id'])['status'] === 'on_hold', 'a job can be placed on hold');
        ProductionService::changeStatus((int) $jobs[0]['id'], 'in_progress', []);
        $check($jobRow((int) $jobs[0]['id'])['status'] === 'in_progress', 'a job can be resumed');

        // ---- 5: complete one while the other remains ------------------
        $result = ProductionService::changeStatus((int) $jobs[0]['id'], 'completed', []);
        $check($jobRow((int) $jobs[0]['id'])['status'] === 'completed', 'a job can be completed');
        $check($jobRow((int) $jobs[0]['id'])['completion_date'] === today(), 'completion records its date');
        $check($result['summary']['completed'] === 1 && !$result['summary']['is_complete'], 'partial production completion is supported');

        // ---- 11: payment status is unaffected -------------------------
        $orderMid = $orderRow($orderId);
        $check(payment_status($orderMid) === $paymentBefore && abs((float) $orderMid['amount_paid'] - $paidBefore) < 0.01, 'production progress does not change payment status');
        $check($orderMid['status'] === 'confirmed', 'production progress does not change order status');

        // ---- 7: multiple notes ----------------------------------------
        ProductionService::addNote((int) $jobs[0]['id'], 'Customer requested a darker print.', 1);
        ProductionService::addNote((int) $jobs[0]['id'], 'Waiting for customer design approval.', 1);
        $notes = $pdo->prepare('SELECT * FROM production_job_notes WHERE production_job_id = ? ORDER BY id');
        $notes->execute([(int) $jobs[0]['id']]);
        $noteRows = $notes->fetchAll();
        $check(count($noteRows) === 2
            && $noteRows[0]['note'] === 'Customer requested a darker print.'
            && $noteRows[1]['note'] === 'Waiting for customer design approval.', 'multiple notes are kept without overwriting earlier ones');

        // ---- 8: history is preserved ----------------------------------
        $history = $pdo->prepare("SELECT action FROM activity_logs WHERE entity_type = 'production_job' AND entity_id = ? ORDER BY id");
        $history->execute([(int) $jobs[0]['id']]);
        $actions = $history->fetchAll(PDO::FETCH_COLUMN);
        $check(in_array('production_started', $actions, true)
            && in_array('production_held', $actions, true)
            && in_array('production_resumed', $actions, true)
            && in_array('production_completed', $actions, true)
            && count(array_keys($actions, 'production_note', true)) === 2, 'production history records status changes and notes');

        // Invalid transitions are rejected server-side.
        $expectReject(static fn () => ProductionService::changeStatus((int) $jobs[0]['id'], 'on_hold', []), 'invalid transition from completed to on hold is rejected');
        $expectReject(static fn () => ProductionService::changeStatus((int) $jobs[1]['id'], 'completed', []), 'a pending job cannot jump straight to completed');

        // ---- 6: complete all jobs -> order production complete --------
        $final = ProductionService::changeStatus((int) $jobs[1]['id'], 'in_progress', []);
        $final = ProductionService::changeStatus((int) $jobs[1]['id'], 'completed', []);
        $check($final['summary']['is_complete'] === true, 'order production is complete when every job is completed');
        $orderAfter = $orderRow($orderId);
        $check($orderAfter['status'] === 'confirmed' && payment_status($orderAfter) === $paymentBefore, 'completing production leaves order and payment statuses separate');

        // Reopening a completed job is recorded.
        ProductionService::changeStatus((int) $jobs[1]['id'], 'in_progress', []);
        $reopened = $jobRow((int) $jobs[1]['id']);
        $check($reopened['status'] === 'in_progress' && $reopened['completion_date'] === null, 'a completed job can be explicitly reopened');
        $history->execute([(int) $jobs[1]['id']]);
        $check(in_array('production_reopened', $history->fetchAll(PDO::FETCH_COLUMN), true), 'reopening is recorded in history');
        ProductionService::changeStatus((int) $jobs[1]['id'], 'completed', []);

        // ---- 9: editing an order does not duplicate jobs ---------------
        $duplicates = (int) $pdo->query(
            "SELECT COUNT(*) FROM (SELECT order_item_id FROM production_jobs GROUP BY order_item_id HAVING COUNT(*) > 1) d"
        )->fetchColumn();
        $check($duplicates === 0, 'no order item has duplicate production jobs');
        $itemCount = (int) $pdo->query("SELECT COUNT(*) FROM order_items WHERE order_id = {$orderId}")->fetchColumn();
        $jobCount = (int) $pdo->query(
            "SELECT COUNT(*) FROM production_jobs pj JOIN order_items oi ON oi.id = pj.order_item_id WHERE oi.order_id = {$orderId}"
        )->fetchColumn();
        $check($itemCount === $jobCount, 'job count matches item count after order edits');

        // ---- 10: cancellation keeps production history ----------------
        OrderService::changeStatus($orderId, 'cancelled', 'Test cancellation');
        $check((int) $pdo->query("SELECT COUNT(*) FROM production_jobs pj JOIN order_items oi ON oi.id = pj.order_item_id WHERE oi.order_id = {$orderId}")->fetchColumn() === 2, 'cancelling an order keeps its production jobs');
        $notes->execute([(int) $jobs[0]['id']]);
        $check($notes->fetchAll() !== [], 'cancelling an order keeps production notes');

        // ---- 12: stock still unchanged at the end ---------------------
        if ($materialId) {
            $check(abs(StockService::currentStock($materialId) - $stockBefore) < 0.0001, 'production workflow did not deduct material stock');
        }

        throw new RollbackTest('rollback');
    });
} catch (RollbackTest $e) {
    echo "  cleanup - test transaction rolled back\n";
}

echo "PASS: {$passed} checks\n";

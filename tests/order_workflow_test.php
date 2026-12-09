<?php
/**
 * Phase 1 order/customer workflow integration test.
 *
 * Runs against the configured database inside a transaction that is rolled
 * back at the end, so no test data is left behind.
 * Usage: C:\xampp\php\php.exe tests\order_workflow_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Models\Customer;
use App\Models\Setting;
use App\Services\AllocationService;
use App\Services\FinanceService;
use App\Services\MaterialRequirementService;
use App\Services\OrderService;

final class RollbackTest extends RuntimeException
{
}

$pdo = Database::connection();
$marker = 'ALLOC-ORDER-TEST-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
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

try {
    Database::transaction(function () use ($pdo, $marker, $check, $expectReject, $orderRow) {
        echo "Phase 1 order workflow test\n";

        // Deterministic allocation settings for the test (rolled back afterwards).
        $pdo->exec('UPDATE allocation_rules SET is_active = 0');
        Setting::set('allocation_reserve_percent', '0');
        Setting::set('allocation_reserve_amount', '0');
        $inventory = (int) $pdo->query("SELECT id FROM allocation_categories WHERE name = 'Inventory' LIMIT 1")->fetchColumn();
        $pdo->prepare(
            'INSERT INTO allocation_rules (allocation_category_id, method, value_amount, priority, is_active, notes)
             VALUES (?, ?, ?, 1, 1, ?)'
        )->execute([$inventory, 'percentage', 10, $marker]);

        $account = (int) $pdo->query('SELECT id FROM financial_accounts WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $accountBefore = FinanceService::balance($account);
        $inventoryBefore = AllocationService::fundSummary($inventory)['remaining'];

        // ---- 1: add a customer ------------------------------------------
        $customerId = (new Customer())->create([
            'name' => 'Test Customer ' . $marker,
            'contact_number' => '09170000000',
            'email' => 'test@example.com',
            'address' => '123 Test Street',
            'notes' => 'Created by the Phase 1 test',
            'is_active' => 1,
        ]);
        $customer = (new Customer())->find($customerId);
        $check($customer !== null && $customer['name'] === 'Test Customer ' . $marker, 'customer was added');

        // ---- 2: edit the customer --------------------------------------
        (new Customer())->update($customerId, ['contact_number' => '09171111111', 'address' => '456 Updated Ave']);
        $customer = (new Customer())->find($customerId);
        $check($customer['contact_number'] === '09171111111' && $customer['address'] === '456 Updated Ave', 'customer details were edited');

        // ---- 3: search --------------------------------------------------
        $search = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE name LIKE ?');
        $search->execute(['%' . $marker . '%']);
        $check((int) $search->fetchColumn() === 1, 'customer can be found by search');

        // ---- product/variant/recipe fixtures ----------------------------
        $chosen = [];
        foreach ($pdo->query('SELECT * FROM products WHERE is_active = 1 ORDER BY id')->fetchAll() as $candidate) {
            $variantStmt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY id');
            $variantStmt->execute([$candidate['id']]);
            $variantOptions = array_merge([null], $variantStmt->fetchAll());
            foreach ($variantOptions as $variantOption) {
                $recipe = MaterialRequirementService::findRecipe(
                    (int) $candidate['id'],
                    $variantOption ? (int) $variantOption['id'] : null
                );
                if (!$recipe) {
                    continue;
                }
                $recipeItemCount = $pdo->prepare('SELECT COUNT(*) FROM product_recipe_items WHERE recipe_id = ?');
                $recipeItemCount->execute([(int) $recipe['id']]);
                if ((int) $recipeItemCount->fetchColumn() > 0) {
                    $chosen[] = ['product' => $candidate, 'variant' => $variantOption];
                    break;
                }
            }
            if (count($chosen) >= 2) {
                break;
            }
        }
        $check(count($chosen) >= 2, 'at least two active products with a usable recipe exist');
        $productA = $chosen[0]['product'];
        $productB = $chosen[1]['product'];
        $variantA = $chosen[0]['variant'];

        $items = [
            [
                'product_id' => (int) $productA['id'],
                'product_variant_id' => $variantA ? (int) $variantA['id'] : null,
                'product_name' => $productA['name'],
                'variant_name' => $variantA['name'] ?? null,
                'pricing_method' => $productA['pricing_method'],
                'quantity' => 2,
                'calculated_unit_price' => (float) ($variantA['selling_price'] ?? $productA['base_price']),
                'final_unit_price' => 100.00,
                'line_discount' => 0,
                'notes' => 'Custom spec: glossy finish',
            ],
            [
                'product_id' => (int) $productB['id'],
                'product_variant_id' => null,
                'product_name' => $productB['name'],
                'variant_name' => null,
                'pricing_method' => $productB['pricing_method'],
                'quantity' => 1,
                'calculated_unit_price' => (float) $productB['base_price'],
                'final_unit_price' => 50.00,
                'line_discount' => 5,
                'notes' => null,
            ],
        ];

        // ---- 5: order for an existing customer --------------------------
        $orderId = OrderService::create(
            [
                'customer_id' => $customerId,
                'sales_channel_id' => null,
                'order_name' => $marker . ' Garcia wedding invites',
                'order_date' => today(),
                'due_date' => date('Y-m-d', strtotime('+7 days')),
                'status' => 'pending',
                'notes' => $marker . ' order',
                'discount' => 25.00,
            ],
            $items,
            100.00,
            $account,
            1,
            'cash'
        );
        $order = $orderRow($orderId);
        $check((int) $order['customer_id'] === $customerId, 'order is linked to the existing customer');
        $check($order['order_name'] === $marker . ' Garcia wedding invites', 'optional order name is stored');
        $nameSearch = $pdo->prepare('SELECT COUNT(*) FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
            WHERE o.order_number LIKE ? OR o.order_name LIKE ? OR c.name LIKE ?');
        $nameSearch->execute(['%Garcia wedding invites%', '%Garcia wedding invites%', '%Garcia wedding invites%']);
        $check((int) $nameSearch->fetchColumn() === 1, 'orders can be searched by order name');

        OrderService::updateDetails($orderId, [
            'customer_id' => $customerId,
            'sales_channel_id' => null,
            'order_name' => $marker . ' Garcia wedding invites (final)',
            'order_date' => today(),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'notes' => $marker . ' order',
            'discount' => 25.00,
        ]);
        $check($orderRow($orderId)['order_name'] === $marker . ' Garcia wedding invites (final)', 'order name can be edited');
        $check(abs((float) $order['subtotal'] - 245) < 0.01 && abs((float) $order['total_amount'] - 220) < 0.01, 'order totals and discount are calculated server-side');
        $check(abs((float) $order['amount_paid'] - 100) < 0.01, 'initial payment updated the order paid amount');

        $orderItems = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
        $orderItems->execute([$orderId]);
        $itemRows = $orderItems->fetchAll();
        $check(count($itemRows) === 2, 'multiple products are stored as separate order items');
        $check(($variantA === null) || $itemRows[0]['variant_name'] === $variantA['name'], 'selected variant is stored on the item');
        $check($itemRows[0]['notes'] === 'Custom spec: glossy finish', 'custom item specifications are stored');

        // ---- 10/17: production jobs one per item -----------------------
        $jobStmt = $pdo->prepare(
            'SELECT pj.* FROM production_jobs pj JOIN order_items oi ON oi.id = pj.order_item_id WHERE oi.order_id = ? ORDER BY pj.id'
        );
        $jobStmt->execute([$orderId]);
        $jobs = $jobStmt->fetchAll();
        $jobItemIds = array_map(static fn ($j) => (int) $j['order_item_id'], $jobs);
        $expectedItemIds = array_map(static fn ($i) => (int) $i['id'], $itemRows);
        $check(count($jobs) === 2 && $jobItemIds === $expectedItemIds, 'exactly one production job is linked to each order item');

        // ---- 18: material requirements from the recipe -----------------
        $recipeMaterials = $pdo->prepare('SELECT material_id FROM product_recipe_items WHERE recipe_id = ? ORDER BY material_id');
        $recipeMaterials->execute([(int) $itemRows[0]['recipe_id']]);
        $expectedMaterials = array_map('intval', $recipeMaterials->fetchAll(PDO::FETCH_COLUMN));
        $snapshotMaterials = $pdo->prepare('SELECT material_id FROM order_item_material_requirements WHERE order_item_id = ? ORDER BY material_id');
        $snapshotMaterials->execute([(int) $itemRows[0]['id']]);
        $actualMaterials = array_map('intval', $snapshotMaterials->fetchAll(PDO::FETCH_COLUMN));
        $check(!empty($expectedMaterials) && $expectedMaterials === $actualMaterials, 'material requirements snapshot matches the product recipe');

        // ---- 6: create an order that registers a new customer inline --
        $inlineName = 'Inline Customer ' . $marker;
        $inlineOrderId = OrderService::create(
            [
                'customer_id' => null,
                'sales_channel_id' => null,
                'order_date' => today(),
                'due_date' => null,
                'status' => 'pending',
                'notes' => 'Inline customer test',
                'discount' => 0,
            ],
            [[
                'product_id' => (int) $productB['id'],
                'product_variant_id' => null,
                'product_name' => $productB['name'],
                'variant_name' => null,
                'pricing_method' => $productB['pricing_method'],
                'quantity' => 1,
                'calculated_unit_price' => (float) $productB['base_price'],
                'final_unit_price' => 10.00,
                'line_discount' => 0,
                'notes' => 'Inline order item',
            ]],
            0,
            null,
            1,
            'cash',
            ['name' => $inlineName, 'contact_number' => '09990000000', 'email' => 'inline@example.com', 'address' => 'Inline address']
        );
        $inlineOrder = $orderRow($inlineOrderId);
        $inlineCustomer = $pdo->prepare('SELECT name FROM customers WHERE id = ?');
        $inlineCustomer->execute([(int) $inlineOrder['customer_id']]);
        $check($inlineCustomer->fetchColumn() === $inlineName, 'order workflow can register a new customer inline');
        $check($inlineOrder['order_name'] === null && $inlineOrder['order_number'] !== '',
            'an order without a name remains valid and keeps its order number');

        // ---- 12/13: account and allocation on payment ------------------
        $check(abs(FinanceService::balance($account) - ($accountBefore + 100)) < 0.01, 'financial account balance increased by the initial payment');
        $initialTx = (int) $pdo->query("SELECT financial_transaction_id FROM payments WHERE order_id = {$orderId} ORDER BY id LIMIT 1")->fetchColumn();
        $allocCount = $pdo->prepare('SELECT COUNT(*) FROM allocation_records WHERE financial_transaction_id = ?');
        $allocCount->execute([$initialTx]);
        $check((int) $allocCount->fetchColumn() > 0, 'money allocation engine ran for the eligible payment');
        $check(abs(AllocationService::fundSummary($inventory)['remaining'] - ($inventoryBefore + 10)) < 0.01, 'allocation rule credited the fund');

        // ---- 11: partial payment + duplicate protection ----------------
        $token = bin2hex(random_bytes(16));
        $secondPayment = OrderService::addPayment($orderId, 60.00, $account, 'gcash', today(), 'REF-123', 'Partial payment', $token, 1);
        $order = $orderRow($orderId);
        $check(abs((float) $order['amount_paid'] - 160) < 0.01, 'partial payment updated the paid amount');
        $expectReject(
            static fn () => OrderService::addPayment($orderId, 60.00, $account, 'gcash', today(), null, null, $token, 1),
            'replaying the same payment submission is rejected'
        );
        $expectReject(
            static fn () => OrderService::addPayment($orderId, 1000.00, $account, 'cash', today(), null, null, bin2hex(random_bytes(16)), 1),
            'payment above the remaining balance is rejected'
        );

        // ---- 14/15: complete the balance -> paid ----------------------
        OrderService::addPayment($orderId, 60.00, $account, 'cash', today(), null, null, bin2hex(random_bytes(16)), 1);
        $order = $orderRow($orderId);
        $check(payment_status($order) === 'paid', 'payment status becomes Paid when the balance is settled');

        // ---- 12/16: one ledger row per payment ------------------------
        $paymentRows = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id');
        $paymentRows->execute([$orderId]);
        $duplicateFree = true;
        foreach ($paymentRows->fetchAll() as $payment) {
            if ($payment['financial_transaction_id']) {
                $count = $pdo->prepare('SELECT COUNT(*) FROM financial_transactions WHERE id = ?');
                $count->execute([(int) $payment['financial_transaction_id']]);
                $duplicateFree = $duplicateFree && (int) $count->fetchColumn() === 1;
            }
        }
        $check($duplicateFree, 'no duplicate financial transaction exists for any payment');

        // ---- 19: edit an item, payments stay intact -------------------
        $paymentsBeforeEdit = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$orderId}")->fetchColumn();
        $paidBeforeEdit = (float) $orderRow($orderId)['amount_paid'];
        $reqSum = $pdo->prepare('SELECT COALESCE(SUM(required_quantity), 0) FROM order_item_material_requirements WHERE order_item_id = ?');
        $reqSum->execute([(int) $itemRows[0]['id']]);
        $requirementsBefore = (float) $reqSum->fetchColumn();
        OrderService::updateItem($orderId, (int) $itemRows[0]['id'], 3, 100.00, 0, 'Custom spec: matte finish');
        $order = $orderRow($orderId);
        $reqSum->execute([(int) $itemRows[0]['id']]);
        $requirementsAfter = (float) $reqSum->fetchColumn();
        $check(abs((float) $order['subtotal'] - 345) < 0.01 && abs((float) $order['total_amount'] - 320) < 0.01, 'editing quantity recalculates order totals');
        $check(abs($requirementsAfter - $requirementsBefore * 1.5) < 0.01, 'material requirement snapshot is scaled with the quantity');
        $check((int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$orderId}")->fetchColumn() === $paymentsBeforeEdit
            && abs((float) $orderRow($orderId)['amount_paid'] - $paidBeforeEdit) < 0.01, 'existing payments remain intact after editing');
        $jobQty = $pdo->prepare('SELECT quantity FROM production_jobs WHERE order_item_id = ?');
        $jobQty->execute([(int) $itemRows[0]['id']]);
        $check(abs((float) $jobQty->fetchColumn() - 3) < 0.01, 'the production job quantity follows the item');

        // ---- add / remove an item -------------------------------------
        $extraItemId = OrderService::addItem($orderId, [
            'product_id' => (int) $productB['id'],
            'product_variant_id' => null,
            'product_name' => $productB['name'],
            'variant_name' => null,
            'pricing_method' => $productB['pricing_method'],
            'quantity' => 1,
            'calculated_unit_price' => (float) $productB['base_price'],
            'final_unit_price' => 50.00,
            'line_discount' => 0,
            'line_total' => 50.00,
            'notes' => 'Added during test',
        ]);
        $check((int) $pdo->query("SELECT COUNT(*) FROM order_items WHERE order_id = {$orderId}")->fetchColumn() === 3
            && (int) $pdo->query("SELECT COUNT(*) FROM production_jobs pj JOIN order_items oi ON oi.id = pj.order_item_id WHERE oi.order_id = {$orderId}")->fetchColumn() === 3, 'adding an item also creates its production job');
        OrderService::removeItem($orderId, $extraItemId);
        $check((int) $pdo->query("SELECT COUNT(*) FROM order_items WHERE order_id = {$orderId}")->fetchColumn() === 2, 'an unstarted item can be removed');

        // ---- 8: different variants of the same product -----------------
        $multiVariantProduct = (int) $pdo->query(
            'SELECT product_id FROM product_variants WHERE is_active = 1 GROUP BY product_id HAVING COUNT(*) >= 2 ORDER BY product_id LIMIT 1'
        )->fetchColumn();
        if ($multiVariantProduct > 0) {
            $mvProduct = $pdo->prepare('SELECT * FROM products WHERE id = ?');
            $mvProduct->execute([$multiVariantProduct]);
            $mvProduct = $mvProduct->fetch();
            $mvVariants = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY id LIMIT 2');
            $mvVariants->execute([$multiVariantProduct]);
            $mvVariants = $mvVariants->fetchAll();
            if ($mvProduct && count($mvVariants) === 2) {
                $baseItem = [
                    'product_id' => (int) $mvProduct['id'],
                    'product_name' => $mvProduct['name'],
                    'pricing_method' => $mvProduct['pricing_method'],
                    'quantity' => 1,
                    'calculated_unit_price' => 10.00,
                    'final_unit_price' => 10.00,
                    'line_discount' => 0,
                    'line_total' => 10.00,
                    'notes' => null,
                ];
                $mvId1 = OrderService::addItem($orderId, $baseItem + ['product_variant_id' => (int) $mvVariants[0]['id'], 'variant_name' => $mvVariants[0]['name']]);
                $mvId2 = OrderService::addItem($orderId, $baseItem + ['product_variant_id' => (int) $mvVariants[1]['id'], 'variant_name' => $mvVariants[1]['name']]);
                $distinctVariants = (int) $pdo->query(
                    "SELECT COUNT(DISTINCT variant_name) FROM order_items WHERE id IN ({$mvId1}, {$mvId2})"
                )->fetchColumn();
                $check($distinctVariants === 2, 'different variants of the same product can be added to one order');
                OrderService::removeItem($orderId, $mvId1);
                OrderService::removeItem($orderId, $mvId2);
            }
        }

        // ---- 20: cancel keeps history, reopen needs a reason ----------
        OrderService::changeStatus($orderId, 'cancelled', 'Test cancellation');
        $order = $orderRow($orderId);
        $check($order['status'] === 'cancelled' && $order['cancel_reason'] === 'Test cancellation', 'order cancellation records the reason');
        $check((int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$orderId}")->fetchColumn() === $paymentsBeforeEdit, 'cancellation keeps payment history');
        $expectReject(static fn () => OrderService::changeStatus($orderId, 'completed', null), 'invalid transition from cancelled to completed is rejected');
        $expectReject(static fn () => OrderService::changeStatus($orderId, 'pending', ''), 'reopening requires a reason');
        OrderService::changeStatus($orderId, 'pending', 'Customer returned');
        $check($orderRow($orderId)['status'] === 'pending', 'order can be explicitly reopened');

        // ---- payment void reverses finance and allocation -------------
        $allocatedBeforeVoid = AllocationService::fundSummary($inventory)['remaining'];
        $paidBeforeVoid = (float) $orderRow($orderId)['amount_paid'];
        OrderService::voidPayment($secondPayment, 'Test refund', 1);
        $voided = $pdo->prepare('SELECT * FROM payments WHERE id = ?');
        $voided->execute([$secondPayment]);
        $voidedPayment = $voided->fetch();
        $check((int) $voidedPayment['is_void'] === 1 && $voidedPayment['void_reason'] === 'Test refund', 'payment is voided, not deleted');
        $txVoid = $pdo->prepare('SELECT is_void FROM financial_transactions WHERE id = ?');
        $txVoid->execute([(int) $voidedPayment['financial_transaction_id']]);
        $check((int) $txVoid->fetchColumn() === 1, 'the linked financial transaction is voided');
        $check(abs((float) $orderRow($orderId)['amount_paid'] - ($paidBeforeVoid - 60)) < 0.01, 'order paid amount is recalculated after a void');
        $check(abs(AllocationService::fundSummary($inventory)['remaining'] - ($allocatedBeforeVoid - 6)) < 0.01, 'voiding a payment reverses its fund allocation');

        // ---- 21: customer totals -------------------------------------
        $totals = $pdo->prepare(
            "SELECT COUNT(*) AS order_count,
                    COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount ELSE 0 END), 0) AS purchases,
                    COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount - amount_paid ELSE 0 END), 0) AS outstanding
             FROM orders WHERE customer_id = ?"
        );
        $totals->execute([$customerId]);
        $customerTotals = $totals->fetch();
        $check((int) $customerTotals['order_count'] === 1
            && abs((float) $customerTotals['purchases'] - (float) $orderRow($orderId)['total_amount']) < 0.01, 'customer totals match the order history');

        // ---- rollback so nothing is persisted -------------------------
        throw new RollbackTest('rollback');
    });
} catch (RollbackTest $e) {
    echo "  cleanup - test transaction rolled back\n";
}

echo "PASS: {$passed} checks\n";

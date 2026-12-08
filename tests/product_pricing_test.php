<?php
/**
 * Phase 2 product catalog / pricing / recipe integration test.
 *
 * Runs against the configured database inside a transaction that is rolled
 * back at the end, so no test data is left behind.
 * Usage: C:\xampp\php\php.exe tests\product_pricing_test.php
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
use App\Services\MaterialRequirementService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\UnitConverter;

final class RollbackTest extends RuntimeException
{
}

$pdo = Database::connection();
$marker = 'PHASE2-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
$passed = 0;

$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "  ok - {$message}\n";
};
$near = static fn (float $actual, float $expected, float $tolerance = 0.011): bool => abs($actual - $expected) <= $tolerance;

try {
    Database::transaction(function () use ($pdo, $marker, $check, $near) {
        echo "Phase 2 product pricing test\n";

        $unit = static function (string $abbr) use ($pdo): int {
            $stmt = $pdo->prepare('SELECT id FROM units WHERE abbreviation = ? LIMIT 1');
            $stmt->execute([$abbr]);
            return (int) $stmt->fetchColumn();
        };
        $pack = $unit('pk');
        $sheet = $unit('sht');
        $ml = $unit('ml');

        // ---- isolated materials and a material-specific conversion -----
        $insertMaterial = $pdo->prepare(
            'INSERT INTO materials (category_id, unit_id, name, min_stock, cost_per_unit, is_active)
             VALUES (NULL, ?, ?, 0, ?, 1)'
        );
        $insertMaterial->execute([$sheet, 'Test Photo Paper ' . $marker, 0.50]);
        $paperId = (int) $pdo->lastInsertId();
        $insertMaterial->execute([$ml, 'Test Ink ' . $marker, 1.00]);
        $inkId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO unit_conversions (material_id, from_unit_id, to_unit_id, factor, is_active)
             VALUES (?, ?, ?, 500, 1)'
        )->execute([$paperId, $pack, $sheet]);

        // ---- 1: product ------------------------------------------------
        $productId = (new Product())->create([
            'category_id' => null,
            'name' => 'Pricing Test Product ' . $marker,
            'product_code' => 'TST-' . $marker,
            'description' => 'Created by the Phase 2 test',
            'pricing_method' => 'fixed',
            'base_price' => 100.00,
            'price_mode' => 'manual',
            'markup_value' => 0,
            'pricing_rate' => null,
            'pricing_units' => null,
            'is_active' => 1,
        ]);
        $check($productId > 0, 'product was created');

        // ---- 2: multiple variants --------------------------------------
        $insertVariant = $pdo->prepare(
            'INSERT INTO product_variants
                (product_id, name, sku, dimensions, width, height, unit_id, selling_price, pricing_rate, pricing_units, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $insertVariant->execute([$productId, 'A4', 'A4-' . $marker, '8.27 x 11.69 in', 8, 10, $sheet, 120.00, null, 100]);
        $variantA4 = (int) $pdo->lastInsertId();
        $insertVariant->execute([$productId, 'A3', 'A3-' . $marker, '11.69 x 16.54 in', 12, 16, $sheet, 200.00, null, 200]);
        $variantA3 = (int) $pdo->lastInsertId();
        $check((int) $pdo->query("SELECT COUNT(*) FROM product_variants WHERE product_id = {$productId}")->fetchColumn() === 2, 'multiple variants were created');

        // ---- 3/4: separate recipes with multiple materials --------------
        $insertRecipe = $pdo->prepare('INSERT INTO product_recipes (product_id, product_variant_id, is_active) VALUES (?, ?, 1)');
        $insertRecipe->execute([$productId, $variantA4]);
        $recipeA4 = (int) $pdo->lastInsertId();
        $insertRecipe->execute([$productId, $variantA3]);
        $recipeA3 = (int) $pdo->lastInsertId();

        $insertRecipeItem = $pdo->prepare(
            'INSERT INTO product_recipe_items (recipe_id, material_id, quantity_per_unit, unit_id, wastage_percent, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insertRecipeItem->execute([$recipeA4, $paperId, 0.01, $pack, 0, '5 sheets']);
        $insertRecipeItem->execute([$recipeA4, $inkId, 2, $ml, 10, 'Ink with 10% wastage']);
        $insertRecipeItem->execute([$recipeA3, $paperId, 0.02, $pack, 0, '10 sheets']);
        $insertRecipeItem->execute([$recipeA3, $inkId, 4, $ml, 10, null]);
        $check((int) $pdo->query("SELECT COUNT(*) FROM product_recipe_items WHERE recipe_id = {$recipeA4}")->fetchColumn() === 2, 'multiple materials were added to a recipe');

        // ---- 5/6: material-specific pack -> sheet conversion -----------
        $check($near((float) UnitConverter::factor($paperId, $pack, $sheet), 500), 'pack-to-sheet conversion works for the configured material');
        $check(UnitConverter::factor($inkId, $pack, $sheet) === null, 'a conversion configured for one material is not reused for another');
        $check(UnitConverter::factor($paperId, $pack, $ml) === null, 'incompatible/missing unit pairs are not guessed');

        // ---- 7/8/9: material cost, total cost, profit, margin ----------
        $productRow = static function () use ($pdo, $productId): array {
            $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([$productId]);
            return $stmt->fetch();
        };
        $variantRow = static function (int $id) use ($pdo): array {
            $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id = ?');
            $stmt->execute([$id]);
            return $stmt->fetch();
        };

        $pdo->prepare(
            "INSERT INTO product_cost_items (product_id, product_variant_id, name, cost_type, amount)
             VALUES (?, NULL, 'Labor', 'fixed', 3.00), (?, NULL, 'Overhead', 'percent_material', 10.00)"
        )->execute([$productId, $productId]);

        $breakdownA4 = PricingService::costBreakdown($productRow(), $variantRow($variantA4));
        $check($near($breakdownA4['material_cost'], 4.70), 'material cost per product uses converted quantities and wastage (4.70)');
        $check($near($breakdownA4['total_cost'], 8.17), 'total estimated production cost includes fixed and percent components (8.17)');

        $quoteA4 = PricingService::quote($productRow(), $variantRow($variantA4));
        $check($near($quoteA4['profit'], 120.00 - 8.17) && $near($quoteA4['margin'], (120.00 - 8.17) / 120.00 * 100), 'gross profit and gross margin are calculated');

        $breakdownA3 = PricingService::costBreakdown($productRow(), $variantRow($variantA3));
        $check($near($breakdownA3['material_cost'], 9.40) && $breakdownA3['material_cost'] !== $breakdownA4['material_cost'], 'A3 has its own separate recipe cost');

        // ---- 10: fixed pricing -----------------------------------------
        $quoteA4 = PricingService::quote($productRow(), $variantRow($variantA4));
        $check($near($quoteA4['calculated_price'], 120.00), 'fixed pricing uses the configured selling price');

        // ---- 11: cost-plus pricing -------------------------------------
        $pdo->prepare("UPDATE products SET price_mode = 'markup_percent', markup_value = 50 WHERE id = ?")->execute([$productId]);
        $quoteMarkup = PricingService::quote($productRow(), $variantRow($variantA4));
        $check($near($quoteMarkup['calculated_price'], round(8.17 * 1.5, 2)), 'cost-plus percentage pricing suggests cost x 1.5');

        // Additional pricing methods stay functional.
        $pdo->prepare("UPDATE products SET price_mode = 'manual', pricing_method = 'per_sheet', pricing_rate = 0.50 WHERE id = ?")->execute([$productId]);
        $check($near(PricingService::quote($productRow(), $variantRow($variantA4))['calculated_price'], 50.00), 'per-sheet pricing uses rate x billable sheets');
        $pdo->prepare("UPDATE products SET pricing_method = 'dimension', pricing_rate = 0.50 WHERE id = ?")->execute([$productId]);
        $check($near(PricingService::quote($productRow(), $variantRow($variantA4))['calculated_price'], 40.00), 'dimension pricing uses rate x width x height');
        $pdo->prepare("UPDATE products SET pricing_method = 'fixed', pricing_rate = NULL WHERE id = ?")->execute([$productId]);

        // ---- 12/13/14/15/16/17: order integration ----------------------
        $customerId = (new Customer())->create(['name' => 'Pricing Customer ' . $marker, 'is_active' => 1]);
        $account = (int) $pdo->query('SELECT id FROM financial_accounts WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $quoteForOrder = PricingService::quote($productRow(), $variantRow($variantA4));

        $orderId = OrderService::create(
            [
                'customer_id' => $customerId,
                'sales_channel_id' => null,
                'order_date' => today(),
                'due_date' => date('Y-m-d', strtotime('+5 days')),
                'status' => 'confirmed',
                'notes' => 'Pricing snapshot test',
                'discount' => 10.00,
            ],
            [[
                'product_id' => $productId,
                'product_variant_id' => $variantA4,
                'product_name' => 'Pricing Test Product ' . $marker,
                'variant_name' => 'A4',
                'pricing_method' => 'fixed',
                'quantity' => 2,
                'calculated_unit_price' => $quoteForOrder['calculated_price'],
                'final_unit_price' => 90.00,
                'estimated_unit_cost' => $quoteForOrder['cost'],
                'line_discount' => 0,
                'notes' => 'Customer image: logo.png',
                'price_adjustment_reason' => 'Negotiated bulk rate',
            ]],
            0,
            null,
            1,
            'cash'
        );

        $orderItemStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? LIMIT 1');
        $orderItemStmt->execute([$orderId]);
        $orderItem = $orderItemStmt->fetch();
        $check($orderItem['variant_name'] === 'A4' && (int) $orderItem['product_variant_id'] === $variantA4, 'the correct variant was selected for the order');

        $orderRowStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $orderRowStmt->execute([$orderId]);
        $orderRow = $orderRowStmt->fetch();
        $check($near((float) $orderRow['total_amount'], 170.00), 'order total is calculated from the item and discount');

        $expectedMaterials = $pdo->prepare('SELECT material_id FROM product_recipe_items WHERE recipe_id = ? ORDER BY material_id');
        $expectedMaterials->execute([$recipeA4]);
        $expected = array_map('intval', $expectedMaterials->fetchAll(PDO::FETCH_COLUMN));
        $snapshotMaterials = $pdo->prepare('SELECT material_id FROM order_item_material_requirements WHERE order_item_id = ? ORDER BY material_id');
        $snapshotMaterials->execute([(int) $orderItem['id']]);
        $actual = array_map('intval', $snapshotMaterials->fetchAll(PDO::FETCH_COLUMN));
        $check($expected === $actual, 'material requirement snapshots were saved from the A4 recipe');

        // ---- 12/13: manual override keeps calculated and final prices --
        $check($near((float) $orderItem['calculated_unit_price'], 120.00)
            && $near((float) $orderItem['final_unit_price'], 90.00)
            && $orderItem['price_adjustment_reason'] === 'Negotiated bulk rate', 'calculated and agreed prices are both retained with the reason');

        // ---- 18/19: later product price and recipe changes do not touch the order
        $requirementSum = $pdo->prepare('SELECT COALESCE(SUM(required_quantity), 0) FROM order_item_material_requirements WHERE order_item_id = ?');
        $requirementSum->execute([(int) $orderItem['id']]);
        $requirementsBefore = (float) $requirementSum->fetchColumn();

        $pdo->prepare('UPDATE products SET base_price = 999 WHERE id = ?')->execute([$productId]);
        $pdo->prepare('UPDATE product_variants SET selling_price = 999 WHERE id = ?')->execute([$variantA4]);
        $pdo->prepare('UPDATE product_recipe_items SET quantity_per_unit = 0.05 WHERE recipe_id = ? AND material_id = ?')->execute([$recipeA4, $paperId]);

        $orderItemStmt->execute([$orderId]);
        $orderItemAfter = $orderItemStmt->fetch();
        $requirementSum->execute([(int) $orderItem['id']]);
        $requirementsAfter = (float) $requirementSum->fetchColumn();
        $check($near((float) $orderItemAfter['calculated_unit_price'], 120.00)
            && $near((float) $orderItemAfter['final_unit_price'], 90.00)
            && $near((float) $orderItemAfter['estimated_unit_cost'], 8.17), 'changing product price does not change the historical order item');
        $check($near($requirementsAfter, $requirementsBefore, 0.001), 'changing the recipe does not change existing order requirements');

        // ---- 20: missing material cost is flagged ----------------------
        $insertMaterial->execute([$ml, 'Unpriced Material ' . $marker, 0]);
        $unpricedId = (int) $pdo->lastInsertId();
        $insertRecipeItem->execute([$recipeA4, $unpricedId, 1, $ml, 0, null]);
        $quoteMissing = PricingService::quote($productRow(), $variantRow($variantA4));
        $check(str_contains(implode(' ', $quoteMissing['warnings']), 'No material cost recorded'), 'a material without a recorded cost is flagged, not treated as free');

        throw new RollbackTest('rollback');
    });
} catch (RollbackTest $e) {
    echo "  cleanup - test transaction rolled back\n";
}

echo "PASS: {$passed} checks\n";

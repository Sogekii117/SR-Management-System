<?php

namespace App\Services;

use App\Core\Database;

/**
 * Turns a product/variant recipe into a per-order-item material requirement
 * snapshot. The snapshot is stored so later recipe edits never change it.
 */
class MaterialRequirementService
{
    /** Find the active recipe for a variant, falling back to the product-level recipe. */
    public static function findRecipe(int $productId, ?int $variantId): ?array
    {
        $pdo = Database::connection();
        if ($variantId) {
            $stmt = $pdo->prepare(
                'SELECT * FROM product_recipes WHERE product_id = ? AND product_variant_id = ? AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([$productId, $variantId]);
            $recipe = $stmt->fetch();
            if ($recipe) {
                return $recipe;
            }
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM product_recipes WHERE product_id = ? AND product_variant_id IS NULL AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$productId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Create requirement rows for an order item (inside the order transaction).
     * @return int[] requirement ids
     */
    public static function snapshotForOrderItem(int $orderItemId, int $productId, ?int $variantId, float $quantity): array
    {
        $recipe = self::findRecipe($productId, $variantId);
        if (!$recipe) {
            return [];
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT pri.*, m.name AS material_name, m.unit_id AS material_unit_id, m.cost_per_unit
             FROM product_recipe_items pri
             JOIN materials m ON m.id = pri.material_id
             WHERE pri.recipe_id = ? ORDER BY pri.id'
        );
        $stmt->execute([$recipe['id']]);
        $rows = $stmt->fetchAll();

        $insert = $pdo->prepare(
            'INSERT INTO order_item_material_requirements
                (order_item_id, material_id, material_name, recipe_item_id, recipe_quantity,
                 recipe_unit_id, stock_unit_id, conversion_factor, conversion_missing,
                 required_quantity, wastage_quantity, unit_cost, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $created = [];
        foreach ($rows as $row) {
            $perUnit = (float) $row['quantity_per_unit'];
            $wastagePercent = (float) $row['wastage_percent'];
            $stockUnit = (int) $row['material_unit_id'];
            $recipeUnit = (int) $row['unit_id'];

            $factor = UnitConverter::factor((int) $row['material_id'], $recipeUnit, $stockUnit);
            $grossRecipe = $perUnit * $quantity;
            $wasteRecipe = $grossRecipe * ($wastagePercent / 100);

            $missing = $factor === null ? 1 : 0;
            $required = $factor === null ? 0.0 : ($grossRecipe + $wasteRecipe) * $factor;
            $waste = $factor === null ? 0.0 : $wasteRecipe * $factor;

            $insert->execute([
                $orderItemId, $row['material_id'], $row['material_name'], $row['id'], $perUnit,
                $recipeUnit, $stockUnit, $factor, $missing,
                round($required, 3), round($waste, 3), $row['cost_per_unit'], $row['notes'],
            ]);
            $created[] = (int) $pdo->lastInsertId();
        }
        return $created;
    }

    /** Requirements for every item of an order, with unit labels. */
    public static function forOrder(int $orderId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, oi.product_name, oi.variant_name, oi.id AS order_item_id,
                    su.abbreviation AS stock_unit_abbr, ru.abbreviation AS recipe_unit_abbr
             FROM order_item_material_requirements r
             JOIN order_items oi ON oi.id = r.order_item_id
             LEFT JOIN units su ON su.id = r.stock_unit_id
             LEFT JOIN units ru ON ru.id = r.recipe_unit_id
             WHERE oi.order_id = ? ORDER BY oi.id, r.id'
        );
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    public static function forOrderItem(int $orderItemId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, su.abbreviation AS stock_unit_abbr, ru.abbreviation AS recipe_unit_abbr
             FROM order_item_material_requirements r
             LEFT JOIN units su ON su.id = r.stock_unit_id
             LEFT JOIN units ru ON ru.id = r.recipe_unit_id
             WHERE r.order_item_id = ? ORDER BY r.id'
        );
        $stmt->execute([$orderItemId]);
        return $stmt->fetchAll();
    }
}

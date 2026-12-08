<?php

namespace App\Services;

use App\Core\Database;

/**
 * Product costing and pricing.
 *
 * Material cost per unit =
 *   sum over recipe items of
 *     (recipe quantity + wastage) converted to the material's stock unit
 *     × the material's recorded cost per stock unit.
 *
 * Conversions are always material-specific (UnitConverter). A missing
 * conversion or a material with no recorded cost is reported as a warning;
 * the engine never silently treats it as free or invents a factor.
 *
 * Selling price precedence (per unit):
 *   1. per-sheet / dimension formulas when a rate is configured;
 *   2. cost-plus markup when the product's price mode says so and cost > 0;
 *   3. the manual price (variant selling price, else product base price).
 */
class PricingService
{
    public const PRICE_MODES = ['manual', 'markup_fixed', 'markup_percent'];
    public const COST_TYPES = ['fixed', 'percent_material'];

    /**
     * Cost lines for a recipe.
     *
     * @return array{lines: array, material_cost: float, missing_cost: array, missing_conversion: array}
     */
    public static function materialCost(?array $recipe, float $quantity = 1.0): array
    {
        if (!$recipe) {
            return ['lines' => [], 'material_cost' => 0.0, 'missing_cost' => [], 'missing_conversion' => []];
        }

        $stmt = Database::connection()->prepare(
            'SELECT pri.*, m.name AS material_name, m.unit_id AS stock_unit_id,
                    m.cost_per_unit AS stock_unit_cost,
                    su.abbreviation AS stock_unit_abbr, ru.abbreviation AS recipe_unit_abbr
             FROM product_recipe_items pri
             JOIN materials m ON m.id = pri.material_id
             LEFT JOIN units su ON su.id = m.unit_id
             LEFT JOIN units ru ON ru.id = pri.unit_id
             WHERE pri.recipe_id = ? ORDER BY pri.id'
        );
        $stmt->execute([$recipe['id']]);

        $lines = [];
        $materialCost = 0.0;
        $missingCost = [];
        $missingConversion = [];

        foreach ($stmt->fetchAll() as $row) {
            $gross = (float) $row['quantity_per_unit'] * $quantity;
            $wastage = $gross * ((float) $row['wastage_percent'] / 100);
            $recipeQuantity = $gross + $wastage;

            $factor = UnitConverter::factor(
                (int) $row['material_id'],
                (int) $row['unit_id'],
                (int) $row['stock_unit_id']
            );
            $stockQuantity = $factor === null ? null : $recipeQuantity * $factor;
            $unitCost = (float) $row['stock_unit_cost'];
            $lineCost = null;

            if ($factor === null) {
                $missingConversion[] = $row['material_name'];
            } else {
                $lineCost = round($stockQuantity * $unitCost, 2);
                $materialCost += $lineCost;
                if ($unitCost <= 0) {
                    $missingCost[] = $row['material_name'];
                }
            }

            $lines[] = array_merge($row, [
                'recipe_quantity_total' => round($recipeQuantity, 4),
                'converted_quantity'    => $stockQuantity === null ? null : round($stockQuantity, 3),
                'conversion_factor'     => $factor,
                'line_cost'             => $lineCost,
                'conversion_ok'         => $factor !== null,
                'cost_known'            => $factor !== null && $unitCost > 0,
            ]);
        }

        return [
            'lines'              => $lines,
            'material_cost'      => round($materialCost, 2),
            'missing_cost'       => array_values(array_unique($missingCost)),
            'missing_conversion' => array_values(array_unique($missingConversion)),
        ];
    }

    /** Active cost components that apply to a product and (optionally) a variant. */
    public static function costItems(int $productId, ?int $variantId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT pci.*, pv.name AS variant_name
             FROM product_cost_items pci
             LEFT JOIN product_variants pv ON pv.id = pci.product_variant_id
             WHERE pci.product_id = ? AND pci.is_active = 1
               AND (pci.product_variant_id IS NULL OR pci.product_variant_id = ?)
             ORDER BY pci.product_variant_id IS NOT NULL, pci.id'
        );
        $stmt->execute([$productId, $variantId ?? 0]);
        return $stmt->fetchAll();
    }

    /**
     * Full cost breakdown for one unit of a product/variant.
     *
     * @return array{recipe: ?array, lines: array, material_cost: float, other_cost: float,
     *               components: array, total_cost: float, missing_cost: array, missing_conversion: array}
     */
    public static function costBreakdown(array $product, ?array $variant = null, float $quantity = 1.0): array
    {
        $recipe = MaterialRequirementService::findRecipe(
            (int) $product['id'],
            $variant ? (int) $variant['id'] : null
        );
        $materials = self::materialCost($recipe, $quantity);

        $components = [[
            'name'   => 'Material cost',
            'type'   => 'material',
            'amount' => $materials['material_cost'],
        ]];
        $otherCost = 0.0;
        foreach (self::costItems((int) $product['id'], $variant ? (int) $variant['id'] : null) as $item) {
            $amount = $item['cost_type'] === 'percent_material'
                ? round($materials['material_cost'] * (float) $item['amount'] / 100, 2)
                : round((float) $item['amount'] * $quantity, 2);
            $otherCost += $amount;
            $components[] = [
                'id'     => (int) $item['id'],
                'name'   => $item['name'] . ($item['cost_type'] === 'percent_material' ? ' (' . rtrim(rtrim(number_format((float) $item['amount'], 2), '0'), '.') . '% of material)' : ''),
                'type'   => $item['cost_type'],
                'amount' => $amount,
            ];
        }

        return [
            'recipe'             => $recipe,
            'lines'              => $materials['lines'],
            'material_cost'      => $materials['material_cost'],
            'other_cost'         => round($otherCost, 2),
            'components'         => $components,
            'total_cost'         => round($materials['material_cost'] + $otherCost, 2),
            'missing_cost'       => $materials['missing_cost'],
            'missing_conversion' => $materials['missing_conversion'],
        ];
    }

    /** Effective pricing configuration for a product/variant. */
    public static function pricingConfig(array $product, ?array $variant = null): array
    {
        $pick = static function (string $key) use ($product, $variant) {
            if ($variant !== null && array_key_exists($key, $variant) && $variant[$key] !== null) {
                return $variant[$key];
            }
            return $product[$key] ?? null;
        };

        return [
            'method'       => (string) ($product['pricing_method'] ?? 'fixed'),
            'price_mode'   => in_array($product['price_mode'] ?? 'manual', self::PRICE_MODES, true) ? $product['price_mode'] : 'manual',
            'markup_value' => (float) ($product['markup_value'] ?? 0),
            'manual_price' => (float) ($variant['selling_price'] ?? $product['base_price'] ?? 0),
            'rate'         => $pick('pricing_rate') !== null ? (float) $pick('pricing_rate') : null,
            'units'        => $pick('pricing_units') !== null ? (float) $pick('pricing_units') : null,
            'width'        => $variant['width'] ?? null,
            'height'       => $variant['height'] ?? null,
        ];
    }

    /**
     * Suggested selling price, profit, margin and warnings for one unit.
     *
     * @return array{method: string, price_mode: string, manual_price: float,
     *               calculated_price: float, cost: float, profit: float, margin: ?float,
     *               warnings: array, breakdown: array, config: array}
     */
    public static function quote(array $product, ?array $variant = null): array
    {
        $breakdown = self::costBreakdown($product, $variant);
        $config = self::pricingConfig($product, $variant);
        $warnings = [];
        $cost = $breakdown['total_cost'];
        $price = null;

        if ($config['method'] === 'per_sheet') {
            if ($config['rate'] !== null) {
                $price = $config['rate'] * ($config['units'] ?? 1);
            } else {
                $warnings[] = 'No per-sheet rate configured; using the manual price.';
            }
        } elseif ($config['method'] === 'dimension') {
            $width = (float) ($config['width'] ?? 0);
            $height = (float) ($config['height'] ?? 0);
            if ($config['rate'] !== null && $width > 0 && $height > 0) {
                $price = $config['rate'] * $width * $height;
            } elseif ($config['rate'] !== null && $config['units'] !== null) {
                $price = $config['rate'] * $config['units'];
            } else {
                $warnings[] = 'No dimension or rate configured; using the manual price.';
            }
        }

        if ($price === null) {
            if ($config['price_mode'] === 'markup_fixed' && $cost > 0) {
                $price = $cost + $config['markup_value'];
            } elseif ($config['price_mode'] === 'markup_percent' && $cost > 0) {
                $price = $cost * (1 + $config['markup_value'] / 100);
            } else {
                $price = $config['manual_price'];
                if ($config['price_mode'] !== 'manual' && $cost <= 0) {
                    $warnings[] = 'No estimated cost yet; using the manual price.';
                }
            }
        }

        $price = round(max(0.0, $price), 2);
        $profit = round($price - $cost, 2);
        $margin = ($price > 0 && $cost > 0) ? round($profit / $price * 100, 2) : null;

        if ($cost <= 0) {
            $warnings[] = 'No estimated production cost yet; margin is not shown.';
        }
        if ($breakdown['missing_conversion']) {
            $warnings[] = 'Missing unit conversion for: ' . implode(', ', $breakdown['missing_conversion']) . '.';
        }
        if ($breakdown['missing_cost']) {
            $warnings[] = 'No material cost recorded for: ' . implode(', ', $breakdown['missing_cost']) . '.';
        }

        return [
            'method'           => $config['method'],
            'price_mode'       => $config['price_mode'],
            'manual_price'     => round($config['manual_price'], 2),
            'calculated_price' => $price,
            'cost'             => $cost,
            'profit'           => $profit,
            'margin'           => $margin,
            'warnings'         => $warnings,
            'breakdown'        => $breakdown,
            'config'           => $config,
        ];
    }
}

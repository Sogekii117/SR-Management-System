<?php

namespace Modules\Products\Controllers;

use App\Core\ActivityLog;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Uploader;
use App\Core\Validator;
use App\Models\Product;
use App\Services\MaterialRequirementService;
use App\Services\PricingService;
use App\Services\UnitConverter;

class ProductController extends Controller
{
    private const PRICING_METHODS = ['fixed', 'per_piece', 'per_sheet', 'dimension', 'custom'];
    private const PRICE_MODES = PricingService::PRICE_MODES;
    private const COST_TYPES = PricingService::COST_TYPES;

    public function index(): void
    {
        $search = trim((string) $this->query('q', ''));
        $categoryId = (int) $this->query('category_id', 0);
        $status = (string) $this->query('status', '');
        $pdo = Database::connection();

        $sql = 'SELECT p.*, c.name AS category_name,
                       (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS variant_count
                FROM products p
                LEFT JOIN product_categories c ON c.id = p.category_id';
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.name LIKE ? OR p.product_code LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        if ($categoryId > 0) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($status === 'active') {
            $where[] = 'p.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'p.is_active = 0';
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY p.is_active DESC, p.name LIMIT 500';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $this->view('products/index', [
            'pageTitle'  => 'Products & Pricing',
            'products'   => $stmt->fetchAll(),
            'search'     => $search,
            'categoryId' => $categoryId,
            'status'     => $status,
            'categories' => $this->categories(),
            'subnav'     => $this->subnav(),
        ]);
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $product = (new Product())->find((int) $this->query('id'));
        if (!$product) {
            Flash::set('danger', 'Product not found.');
            $this->redirect('products');
        }

        $variantStmt = $pdo->prepare(
            'SELECT pv.*, u.abbreviation AS unit_abbr, u.name AS unit_name,
                    (SELECT COUNT(*) FROM product_recipe_items pri
                     JOIN product_recipes pr ON pr.id = pri.recipe_id
                     WHERE pr.product_variant_id = pv.id AND pr.is_active = 1) AS recipe_item_count
             FROM product_variants pv
             LEFT JOIN units u ON u.id = pv.unit_id
             WHERE pv.product_id = ? ORDER BY pv.name'
        );
        $variantStmt->execute([$product['id']]);
        $variants = $variantStmt->fetchAll();
        foreach ($variants as &$variantRow) {
            $variantRow['quote'] = PricingService::quote($product, $variantRow);
        }
        unset($variantRow);

        $recipeStmt = $pdo->prepare(
            'SELECT pr.*, (SELECT COUNT(*) FROM product_recipe_items pri WHERE pri.recipe_id = pr.id) AS item_count
             FROM product_recipes pr
             WHERE pr.product_id = ? AND pr.product_variant_id IS NULL AND pr.is_active = 1 LIMIT 1'
        );
        $recipeStmt->execute([$product['id']]);
        $productRecipe = $recipeStmt->fetch() ?: null;

        $costStmt = $pdo->prepare(
            'SELECT pci.*, pv.name AS variant_name
             FROM product_cost_items pci
             LEFT JOIN product_variants pv ON pv.id = pci.product_variant_id
             WHERE pci.product_id = ? ORDER BY pci.is_active DESC, pci.id'
        );
        $costStmt->execute([$product['id']]);

        $this->view('products/show', [
            'pageTitle' => $product['name'],
            'product'   => $product,
            'variants'  => $variants,
            'productRecipe' => $productRecipe,
            'productQuote'  => PricingService::quote($product),
            'costItems' => $costStmt->fetchAll(),
            'units'     => $this->units(),
            'priceModes'=> self::PRICE_MODES,
            'costTypes' => self::COST_TYPES,
            'subnav'    => $this->subnav(),
        ]);
    }

    public function create(): void
    {
        $this->view('products/form', [
            'pageTitle' => 'New product',
            'product'   => null,
            'errors'    => [],
            'categories'=> $this->categories(),
            'pricingMethods' => self::PRICING_METHODS,
            'priceModes' => self::PRICE_MODES,
            'subnav'    => $this->subnav(),
        ]);
    }

    public function store(): void
    {
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('products/form', [
                'pageTitle' => 'New product', 'product' => $_POST, 'errors' => $validator->errors(),
                'categories' => $this->categories(), 'pricingMethods' => self::PRICING_METHODS,
                'priceModes' => self::PRICE_MODES, 'subnav' => $this->subnav(),
            ]);
            return;
        }

        $imagePath = $this->handleImage($_FILES['image'] ?? null, null);
        $id = (new Product())->create([
            'category_id'    => $this->post('category_id') ?: null,
            'name'           => $this->input('name'),
            'product_code'   => $this->input('product_code') ?: null,
            'description'    => $this->input('description') ?: null,
            'image_path'     => $imagePath,
            'pricing_method' => $this->input('pricing_method', 'fixed'),
            'base_price'     => (float) $this->post('base_price', 0),
            'price_mode'     => $this->input('price_mode', 'manual'),
            'markup_value'   => (float) $this->post('markup_value', 0),
            'pricing_rate'   => $this->nullableNumber('pricing_rate'),
            'pricing_units'  => $this->nullableNumber('pricing_units'),
            'is_active'      => 1,
        ]);
        ActivityLog::record('product_created', 'product', $id, $this->input('name'));
        Flash::set('success', 'Product added. Add sizes or a material recipe next.');
        $this->redirect('products/view', ['id' => $id]);
    }

    public function edit(): void
    {
        $product = (new Product())->find((int) $this->query('id'));
        if (!$product) {
            Flash::set('danger', 'Product not found.');
            $this->redirect('products');
        }
        $this->view('products/form', [
            'pageTitle' => 'Edit product', 'product' => $product, 'errors' => [],
            'categories' => $this->categories(), 'pricingMethods' => self::PRICING_METHODS,
            'priceModes' => self::PRICE_MODES, 'subnav' => $this->subnav(),
        ]);
    }

    public function update(): void
    {
        $id = (int) $this->post('id');
        $model = new Product();
        $product = $model->find($id);
        if (!$product) {
            Flash::set('danger', 'Product not found.');
            $this->redirect('products');
        }
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('products/form', [
                'pageTitle' => 'Edit product', 'product' => array_merge($product, $_POST), 'errors' => $validator->errors(),
                'categories' => $this->categories(), 'pricingMethods' => self::PRICING_METHODS,
                'priceModes' => self::PRICE_MODES, 'subnav' => $this->subnav(),
            ]);
            return;
        }
        $imagePath = $this->handleImage($_FILES['image'] ?? null, $product['image_path']);
        $model->update($id, [
            'category_id'    => $this->post('category_id') ?: null,
            'name'           => $this->input('name'),
            'product_code'   => $this->input('product_code') ?: null,
            'description'    => $this->input('description') ?: null,
            'image_path'     => $imagePath,
            'pricing_method' => $this->input('pricing_method', 'fixed'),
            'base_price'     => (float) $this->post('base_price', 0),
            'price_mode'     => $this->input('price_mode', 'manual'),
            'markup_value'   => (float) $this->post('markup_value', 0),
            'pricing_rate'   => $this->nullableNumber('pricing_rate'),
            'pricing_units'  => $this->nullableNumber('pricing_units'),
        ]);
        ActivityLog::record('product_updated', 'product', $id, $this->input('name'));
        Flash::set('success', 'Product updated. Existing order prices and requirements are unchanged.');
        $this->redirect('products/view', ['id' => $id]);
    }

    public function toggle(): void
    {
        $id = (int) $this->post('id');
        $model = new Product();
        $product = $model->find($id);
        if ($product) {
            $model->update($id, ['is_active' => $product['is_active'] ? 0 : 1]);
            ActivityLog::record('product_toggled', 'product', $id);
            Flash::set('success', $product['is_active'] ? 'Product deactivated.' : 'Product activated.');
        }
        $this->redirect('products');
    }

    public function variantStore(): void
    {
        $productId = (int) $this->post('product_id');
        $product = (new Product())->find($productId);
        if (!$product) {
            Flash::set('danger', 'Product not found.');
            $this->redirect('products');
        }
        $validator = (new Validator($_POST))
            ->required('name', 'Variant name')
            ->max('name', 120, 'Variant name')
            ->max('sku', 60, 'SKU')
            ->max('dimensions', 120, 'Dimensions')
            ->numeric('selling_price', 'Selling price')
            ->minValue('selling_price', 0, 'Selling price')
            ->numeric('width', 'Width')
            ->minValue('width', 0, 'Width')
            ->numeric('height', 'Height')
            ->minValue('height', 0, 'Height')
            ->numeric('pricing_rate', 'Pricing rate')
            ->minValue('pricing_rate', 0, 'Pricing rate')
            ->numeric('pricing_units', 'Pricing units')
            ->minValue('pricing_units', 0, 'Pricing units');
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('products/view', ['id' => $productId]);
        }

        $price = $this->input('selling_price');
        Database::connection()->prepare(
            'INSERT INTO product_variants
                (product_id, name, sku, dimensions, width, height, unit_id, selling_price, pricing_rate, pricing_units, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        )->execute([
            $productId,
            $this->input('name'),
            $this->input('sku') ?: null,
            $this->input('dimensions') ?: null,
            $this->nullableNumber('width'),
            $this->nullableNumber('height'),
            (int) ($_POST['unit_id'] ?? 0) ?: null,
            $price === '' ? null : (float) $price,
            $this->nullableNumber('pricing_rate'),
            $this->nullableNumber('pricing_units'),
        ]);
        $id = (int) Database::connection()->lastInsertId();
        ActivityLog::record('variant_created', 'product_variant', $id, $this->input('name'));
        Flash::set('success', 'Size / variant added. You can now define its required materials.');
        $this->redirect('products/view', ['id' => $productId]);
    }

    public function variantEdit(): void
    {
        $pdo = Database::connection();
        $id = (int) $this->query('id');
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id = ?');
        $stmt->execute([$id]);
        $variant = $stmt->fetch();
        if (!$variant) {
            Flash::set('danger', 'Variant not found.');
            $this->redirect('products');
        }
        $product = (new Product())->find((int) $variant['product_id']);
        $this->view('products/variant-edit', [
            'pageTitle' => 'Edit variant · ' . $variant['name'],
            'product'   => $product,
            'variant'   => $variant,
            'units'     => $this->units(),
            'subnav'    => $this->subnav(),
        ]);
    }

    public function variantUpdate(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id = ?');
        $stmt->execute([$id]);
        $variant = $stmt->fetch();
        if (!$variant) {
            Flash::set('danger', 'Variant not found.');
            $this->redirect('products');
        }
        $validator = (new Validator($_POST))
            ->required('name', 'Variant name')
            ->max('name', 120, 'Variant name')
            ->max('sku', 60, 'SKU')
            ->max('dimensions', 120, 'Dimensions')
            ->numeric('selling_price', 'Selling price')
            ->minValue('selling_price', 0, 'Selling price')
            ->numeric('width', 'Width')
            ->minValue('width', 0, 'Width')
            ->numeric('height', 'Height')
            ->minValue('height', 0, 'Height')
            ->numeric('pricing_rate', 'Pricing rate')
            ->minValue('pricing_rate', 0, 'Pricing rate')
            ->numeric('pricing_units', 'Pricing units')
            ->minValue('pricing_units', 0, 'Pricing units');
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('products/variant-edit', ['id' => $id]);
        }

        $price = $this->input('selling_price');
        $pdo->prepare(
            'UPDATE product_variants
             SET name = ?, sku = ?, dimensions = ?, width = ?, height = ?, unit_id = ?,
                 selling_price = ?, pricing_rate = ?, pricing_units = ?
             WHERE id = ?'
        )->execute([
            $this->input('name'),
            $this->input('sku') ?: null,
            $this->input('dimensions') ?: null,
            $this->nullableNumber('width'),
            $this->nullableNumber('height'),
            (int) ($_POST['unit_id'] ?? 0) ?: null,
            $price === '' ? null : (float) $price,
            $this->nullableNumber('pricing_rate'),
            $this->nullableNumber('pricing_units'),
            $id,
        ]);
        ActivityLog::record('variant_updated', 'product_variant', $id, $this->input('name'));
        Flash::set('success', 'Variant updated. Existing orders are unchanged.');
        $this->redirect('products/view', ['id' => (int) $variant['product_id']]);
    }

    public function variantToggle(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id = ?');
        $stmt->execute([$id]);
        $variant = $stmt->fetch();
        if ($variant) {
            $pdo->prepare('UPDATE product_variants SET is_active = ? WHERE id = ?')
                ->execute([$variant['is_active'] ? 0 : 1, $id]);
            ActivityLog::record('variant_toggled', 'product_variant', $id);
            Flash::set('success', $variant['is_active'] ? 'Variant deactivated.' : 'Variant activated.');
            $this->redirect('products/view', ['id' => $variant['product_id']]);
        }
        $this->redirect('products');
    }

    public function recipe(): void
    {
        $pdo = Database::connection();
        $productId = (int) $this->query('product_id');
        $product = (new Product())->find($productId);
        if (!$product) {
            Flash::set('danger', 'Product not found.');
            $this->redirect('products');
        }
        $variantId = (int) $this->query('variant_id') ?: null;
        $variant = null;
        if ($variantId) {
            $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id = ? AND product_id = ?');
            $stmt->execute([$variantId, $productId]);
            $variant = $stmt->fetch();
            if (!$variant) {
                Flash::set('danger', 'Variant not found for this product.');
                $this->redirect('products/view', ['id' => $productId]);
            }
        }

        $recipe = MaterialRequirementService::findRecipe($productId, $variantId);
        $items = [];
        $materialSummary = ['lines' => [], 'material_cost' => 0.0, 'missing_cost' => [], 'missing_conversion' => []];
        if ($recipe) {
            $stmt = $pdo->prepare(
                'SELECT pri.*, m.name AS material_name, m.unit_id AS material_unit_id, mu.abbreviation AS material_unit_abbr,
                        u.abbreviation AS unit_abbr
                 FROM product_recipe_items pri
                 JOIN materials m ON m.id = pri.material_id
                 LEFT JOIN units mu ON mu.id = m.unit_id
                 LEFT JOIN units u ON u.id = pri.unit_id
                 WHERE pri.recipe_id = ? ORDER BY pri.id'
            );
            $stmt->execute([$recipe['id']]);
            $items = $stmt->fetchAll();
            $materialSummary = PricingService::materialCost($recipe);
            $costByItem = [];
            foreach ($materialSummary['lines'] as $line) {
                $costByItem[(int) $line['id']] = $line;
            }
            foreach ($items as &$item) {
                $line = $costByItem[(int) $item['id']] ?? null;
                $item['conversion_factor'] = UnitConverter::factor((int) $item['material_id'], (int) $item['unit_id'], (int) $item['material_unit_id']);
                $item['conversion_ok'] = $line ? $line['conversion_ok'] : $item['conversion_factor'] !== null;
                $item['line_cost'] = $line['line_cost'] ?? null;
                $item['cost_known'] = $line['cost_known'] ?? false;
                $item['stock_unit_cost'] = $line['stock_unit_cost'] ?? null;
                $item['converted_quantity'] = $line['converted_quantity'] ?? null;
            }
            unset($item);
        }

        $this->view('products/recipe', [
            'pageTitle' => 'Required materials · ' . $product['name'] . ($variant ? ' · ' . $variant['name'] : ''),
            'product'   => $product,
            'variant'   => $variant,
            'recipe'    => $recipe,
            'items'     => $items,
            'materialSummary' => $materialSummary,
            'materials' => $pdo->query(
                'SELECT m.id, m.name, m.unit_id, u.abbreviation AS unit_abbr FROM materials m
                 LEFT JOIN units u ON u.id = m.unit_id WHERE m.is_active = 1 ORDER BY m.name'
            )->fetchAll(),
            'units'     => $this->units(),
            'subnav'    => $this->subnav(),
        ]);
    }

    public function recipeItemStore(): void
    {
        $productId = (int) $this->post('product_id');
        $variantId = (int) ($this->post('variant_id') ?: 0) ?: null;
        $materialId = (int) $this->post('material_id');
        $unitId = (int) $this->post('unit_id');
        $quantity = (float) ($_POST['quantity_per_unit'] ?? 0);
        $wastage = max(0, (float) ($_POST['wastage_percent'] ?? 0));
        $notes = $this->input('notes') ?: null;

        $product = (new Product())->find($productId);
        $materialStmt = Database::connection()->prepare('SELECT * FROM materials WHERE id = ?');
        $materialStmt->execute([$materialId]);
        $material = $materialStmt->fetch();

        if (!$product || !$material || $unitId <= 0 || $quantity <= 0) {
            Flash::set('danger', 'Choose a material, a unit and a quantity greater than zero.');
            $this->redirect('products/recipe', ['product_id' => $productId, 'variant_id' => $variantId]);
        }

        $recipe = MaterialRequirementService::findRecipe($productId, $variantId);
        if (!$recipe) {
            Database::connection()->prepare('INSERT INTO product_recipes (product_id, product_variant_id, is_active) VALUES (?, ?, 1)')
                ->execute([$productId, $variantId]);
            $recipeId = (int) Database::connection()->lastInsertId();
        } else {
            $recipeId = (int) $recipe['id'];
        }

        Database::connection()->prepare(
            'INSERT INTO product_recipe_items (recipe_id, material_id, quantity_per_unit, unit_id, wastage_percent, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$recipeId, $materialId, $quantity, $unitId, $wastage, $notes]);

        ActivityLog::record('recipe_item_added', 'product_recipe', $recipeId, $material['name']);

        if (UnitConverter::factor($materialId, $unitId, (int) $material['unit_id']) === null) {
            Flash::set('warning', 'Saved, but there is no unit conversion from the recipe unit to the material stock unit. Requirements cannot be calculated until you add one in Settings → Unit conversions.');
        } elseif ((float) $material['cost_per_unit'] <= 0) {
            Flash::set('warning', 'Saved, but this material has no recorded cost, so its cost contribution is flagged as unknown. Update the material cost first.');
        } else {
            Flash::set('success', 'Material added to the recipe.');
        }
        $this->redirect('products/recipe', ['product_id' => $productId, 'variant_id' => $variantId]);
    }

    public function recipeItemEdit(): void
    {
        $id = (int) $this->query('id');
        $stmt = Database::connection()->prepare(
            'SELECT pri.*, pr.product_id, pr.product_variant_id, m.name AS material_name,
                    m.unit_id AS stock_unit_id, mu.abbreviation AS stock_unit_abbr, u.abbreviation AS unit_abbr
             FROM product_recipe_items pri
             JOIN product_recipes pr ON pr.id = pri.recipe_id
             JOIN materials m ON m.id = pri.material_id
             LEFT JOIN units mu ON mu.id = m.unit_id
             LEFT JOIN units u ON u.id = pri.unit_id
             WHERE pri.id = ?'
        );
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if (!$item) {
            Flash::set('danger', 'Recipe item not found.');
            $this->redirect('products');
        }
        $product = (new Product())->find((int) $item['product_id']);
        $this->view('products/recipe-item-edit', [
            'pageTitle' => 'Edit material usage · ' . $item['material_name'],
            'item'      => $item,
            'product'   => $product,
            'units'     => $this->units(),
            'subnav'    => $this->subnav(),
        ]);
    }

    public function recipeItemUpdate(): void
    {
        $id = (int) $this->post('id');
        $quantity = (float) ($_POST['quantity_per_unit'] ?? 0);
        $unitId = (int) $this->post('unit_id');
        $wastage = (float) ($_POST['wastage_percent'] ?? 0);
        $notes = $this->input('notes') ?: null;

        $stmt = Database::connection()->prepare(
            'SELECT pri.*, pr.product_id, pr.product_variant_id, m.unit_id AS stock_unit_id
             FROM product_recipe_items pri
             JOIN product_recipes pr ON pr.id = pri.recipe_id
             JOIN materials m ON m.id = pri.material_id
             WHERE pri.id = ?'
        );
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if (!$item) {
            Flash::set('danger', 'Recipe item not found.');
            $this->redirect('products');
        }
        if ($quantity <= 0 || $unitId <= 0 || $wastage < 0) {
            Flash::set('danger', 'Enter a quantity greater than zero, a unit, and a non-negative wastage.');
            $this->redirect('products/recipe-item-edit', ['id' => $id]);
        }

        Database::connection()->prepare(
            'UPDATE product_recipe_items SET quantity_per_unit = ?, unit_id = ?, wastage_percent = ?, notes = ? WHERE id = ?'
        )->execute([$quantity, $unitId, $wastage, $notes, $id]);

        ActivityLog::record('recipe_item_updated', 'product_recipe', (int) $item['product_id'], 'Recipe item #' . $id);
        if (UnitConverter::factor((int) $item['material_id'], $unitId, (int) $item['stock_unit_id']) === null) {
            Flash::set('warning', 'Updated, but there is no unit conversion from the recipe unit to the material stock unit.');
        } else {
            Flash::set('success', 'Material usage updated.');
        }
        $this->redirect('products/recipe', ['product_id' => $item['product_id'], 'variant_id' => $item['product_variant_id']]);
    }

    public function recipeItemDelete(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT pri.id, pr.product_id, pr.product_variant_id FROM product_recipe_items pri
             JOIN product_recipes pr ON pr.id = pri.recipe_id WHERE pri.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare('DELETE FROM product_recipe_items WHERE id = ?')->execute([$id]);
            ActivityLog::record('recipe_item_deleted', 'product_recipe', (int) $row['product_id']);
            Flash::set('success', 'Material removed from the recipe.');
            $this->redirect('products/recipe', ['product_id' => $row['product_id'], 'variant_id' => $row['product_variant_id']]);
        }
        $this->redirect('products');
    }

    public function costItemStore(): void
    {
        $productId = (int) $this->post('product_id');
        $variantId = (int) ($this->post('product_variant_id') ?: 0) ?: null;
        $name = $this->input('name');
        $type = $this->input('cost_type', 'fixed');
        $amount = (float) ($_POST['amount'] ?? 0);
        $notes = $this->input('notes') ?: null;
        $product = (new Product())->find($productId);

        if (!$product || $name === '' || !in_array($type, self::COST_TYPES, true) || $amount < 0) {
            Flash::set('danger', 'Enter a cost name, a valid type and a non-negative amount.');
            $this->redirect('products/view', ['id' => $productId]);
        }
        if ($variantId !== null) {
            $variant = Database::connection()->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ?');
            $variant->execute([$variantId, $productId]);
            if (!$variant->fetch()) {
                Flash::set('danger', 'That variant does not belong to this product.');
                $this->redirect('products/view', ['id' => $productId]);
            }
        }

        Database::connection()->prepare(
            'INSERT INTO product_cost_items (product_id, product_variant_id, name, cost_type, amount, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$productId, $variantId, $name, $type, $amount, $notes]);
        $id = (int) Database::connection()->lastInsertId();
        ActivityLog::record('cost_item_added', 'product', $productId, $name);
        Flash::set('success', 'Cost component added.');
        $this->redirect('products/view', ['id' => $productId]);
    }

    public function costItemToggle(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM product_cost_items WHERE id = ?');
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if ($item) {
            $pdo->prepare('UPDATE product_cost_items SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
            ActivityLog::record('cost_item_toggled', 'product', (int) $item['product_id']);
            Flash::set('success', $item['is_active'] ? 'Cost component deactivated.' : 'Cost component activated.');
            $this->redirect('products/view', ['id' => (int) $item['product_id']]);
        }
        $this->redirect('products');
    }

    public function costItemDelete(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT product_id FROM product_cost_items WHERE id = ?');
        $stmt->execute([$id]);
        $productId = (int) $stmt->fetchColumn();
        $pdo->prepare('DELETE FROM product_cost_items WHERE id = ?')->execute([$id]);
        ActivityLog::record('cost_item_deleted', 'product', $productId);
        Flash::set('success', 'Cost component removed.');
        $this->redirect('products/view', ['id' => $productId]);
    }

    public function image(): void
    {
        $product = (new Product())->find((int) $this->query('id'));
        if (!$product || !$product['image_path']) {
            http_response_code(404);
            return;
        }
        $file = realpath(BASE_PATH . '/' . $product['image_path']);
        $uploadsRoot = realpath(BASE_PATH . '/storage/uploads');
        if ($file === false || $uploadsRoot === false || !str_starts_with($file, $uploadsRoot) || !is_file($file)) {
            http_response_code(404);
            return;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        header('Content-Type: ' . $finfo->file($file));
        header('Content-Length: ' . filesize($file));
        readfile($file);
    }

    private function handleImage(?array $file, ?string $oldPath): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $oldPath;
        }
        try {
            $path = Uploader::store($file, 'products');
            if ($oldPath && is_file(BASE_PATH . '/' . $oldPath)) {
                @unlink(BASE_PATH . '/' . $oldPath);
            }
            return $path;
        } catch (\RuntimeException $e) {
            Flash::set('warning', 'Image not saved: ' . $e->getMessage());
            return $oldPath;
        }
    }

    private function validate(array $data): Validator
    {
        return (new Validator($data))
            ->required('name', 'Product name')
            ->max('name', 150, 'Product name')
            ->max('product_code', 50, 'Product code')
            ->numeric('base_price', 'Base price')
            ->minValue('base_price', 0, 'Base price')
            ->in('pricing_method', self::PRICING_METHODS, 'Pricing method')
            ->in('price_mode', self::PRICE_MODES, 'Price mode')
            ->numeric('markup_value', 'Markup')
            ->minValue('markup_value', 0, 'Markup')
            ->numeric('pricing_rate', 'Pricing rate')
            ->minValue('pricing_rate', 0, 'Pricing rate')
            ->numeric('pricing_units', 'Pricing units')
            ->minValue('pricing_units', 0, 'Pricing units');
    }

    private function nullableNumber(string $key): ?float
    {
        $value = $this->post($key);
        return ($value === null || $value === '') ? null : (float) $value;
    }

    private function categories(): array
    {
        return Database::connection()
            ->query('SELECT * FROM product_categories WHERE is_active = 1 ORDER BY name')
            ->fetchAll();
    }

    private function units(): array
    {
        return Database::connection()->query('SELECT * FROM units ORDER BY name')->fetchAll();
    }

    private function subnav(): array
    {
        return [
            ['label' => 'Orders', 'route' => 'orders'],
            ['label' => 'Customers', 'route' => 'customers'],
            ['label' => 'Products', 'route' => 'products', 'active' => true],
        ];
    }
}

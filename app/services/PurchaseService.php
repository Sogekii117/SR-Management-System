<?php

namespace App\Services;

use App\Core\Database;

/**
 * Purchase order workflow. Creating or editing a purchase order NEVER moves
 * stock; only PurchaseReceiptService does. Every line keeps a snapshot of the
 * material name, the unit conversion used and the converted stock quantities so
 * later material or conversion edits never rewrite purchase history.
 */
class PurchaseService
{
    /** Database status => friendly label (existing enum values are reused). */
    public const STATUS_LABELS = [
        'draft'     => 'Draft',
        'ordered'   => 'Ordered',
        'partial'   => 'Partially received',
        'received'  => 'Fully received',
        'cancelled' => 'Cancelled',
    ];

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucwords(str_replace('_', ' ', $status));
    }

    /** Allowed forward transitions. Received and cancelled are terminal. */
    public static function canTransition(string $from, string $to): bool
    {
        return match ($from) {
            'draft'   => in_array($to, ['ordered', 'cancelled'], true),
            'ordered' => in_array($to, ['partial', 'received', 'cancelled'], true),
            'partial' => in_array($to, ['received', 'cancelled'], true),
            default   => false,
        };
    }

    /**
     * Recalculate the order subtotal and final total from the stored lines.
     * total = subtotal + shipping - discount, never below zero.
     */
    public static function recalculate(int $purchaseOrderId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(line_total), 0) FROM purchase_order_items WHERE purchase_order_id = ?');
        $stmt->execute([$purchaseOrderId]);
        $subtotal = round((float) $stmt->fetchColumn(), 2);

        $orderStmt = $pdo->prepare('SELECT shipping_cost, discount_amount FROM purchase_orders WHERE id = ?');
        $orderStmt->execute([$purchaseOrderId]);
        $order = $orderStmt->fetch() ?: ['shipping_cost' => 0, 'discount_amount' => 0];
        $total = round(max(0.0, $subtotal + (float) $order['shipping_cost'] - (float) $order['discount_amount']), 2);

        $pdo->prepare('UPDATE purchase_orders SET subtotal = ?, total_amount = ? WHERE id = ?')
            ->execute([$subtotal, $total, $purchaseOrderId]);
    }

    /**
     * Add a line. The unit conversion must exist for the ordered unit unless it
     * is the material's own stock unit. Returns the new item id.
     */
    public static function addItem(
        int $purchaseOrderId,
        int $materialId,
        int $unitId,
        float $quantity,
        float $unitCost,
        ?int $userId = null
    ): int {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Enter a quantity greater than zero.');
        }
        if ($unitCost < 0) {
            throw new \InvalidArgumentException('Unit price cannot be negative.');
        }

        return Database::transaction(function () use ($purchaseOrderId, $materialId, $unitId, $quantity, $unitCost) {
            $pdo = Database::connection();
            $orderStmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE');
            $orderStmt->execute([$purchaseOrderId]);
            $order = $orderStmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Purchase order not found.');
            }
            if ($order['status'] === 'cancelled') {
                throw new \InvalidArgumentException('A cancelled purchase order cannot be changed.');
            }
            if ($order['status'] === 'received') {
                throw new \InvalidArgumentException('A fully received purchase order cannot be changed.');
            }

            $materialStmt = $pdo->prepare('SELECT * FROM materials WHERE id = ?');
            $materialStmt->execute([$materialId]);
            $material = $materialStmt->fetch();
            if (!$material) {
                throw new \InvalidArgumentException('Choose a valid material.');
            }

            $stockUnit = (int) $material['unit_id'];
            $unitId = $unitId > 0 ? $unitId : $stockUnit;
            $factor = UnitConverter::factor($materialId, $unitId, $stockUnit);
            if ($factor === null) {
                throw new \InvalidArgumentException(
                    'No unit conversion for ' . $material['name'] . ' from the chosen unit to its stock unit. Add one in Settings → Unit conversions first.'
                );
            }
            $stockQuantity = round($quantity * $factor, 3);
            $stockUnitCost = $factor > 0 ? $unitCost / $factor : $unitCost;

            $pdo->prepare(
                'INSERT INTO purchase_order_items
                    (purchase_order_id, material_id, material_name_snapshot, unit_id, unit_factor,
                     quantity_ordered, stock_quantity, unit_cost, stock_unit_cost, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $purchaseOrderId, $materialId, $material['name'], $unitId, $factor,
                $quantity, $stockQuantity, $unitCost, $stockUnitCost, round($quantity * $unitCost, 2),
            ]);
            $itemId = (int) $pdo->lastInsertId();

            self::recalculate($purchaseOrderId);
            // Supplier price suggestions are refreshed only when the order is
            // placed. Draft lines (and cancelled drafts) must not replace the
            // last known price.
            return $itemId;
        });
    }

    /** Edit an outstanding line. Never touches already received quantities. */
    public static function updateItem(int $itemId, float $quantity, float $unitCost): void
    {
        if ($unitCost < 0) {
            throw new \InvalidArgumentException('Unit price cannot be negative.');
        }

        Database::transaction(function () use ($itemId, $quantity, $unitCost) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM purchase_order_items WHERE id = ? FOR UPDATE');
            $stmt->execute([$itemId]);
            $item = $stmt->fetch();
            if (!$item) {
                throw new \InvalidArgumentException('Purchase order item not found.');
            }
            $status = (string) $pdo->query('SELECT status FROM purchase_orders WHERE id = ' . (int) $item['purchase_order_id'])->fetchColumn();
            if (!in_array($status, ['draft', 'ordered', 'partial'], true)) {
                throw new \InvalidArgumentException('This purchase order can no longer be edited.');
            }
            $received = (float) $item['quantity_received'];
            if ($quantity + 0.0001 < $received) {
                throw new \InvalidArgumentException(
                    'The ordered quantity cannot be lower than what was already received (' . rtrim(rtrim(number_format($received, 3, '.', ''), '0'), '.') . ').'
                );
            }
            if ($quantity <= 0) {
                throw new \InvalidArgumentException('Enter a quantity greater than zero.');
            }

            $factor = $item['unit_factor'] !== null ? (float) $item['unit_factor'] : 1.0;
            $stockQuantity = round($quantity * $factor, 3);
            $stockUnitCost = $factor > 0 ? $unitCost / $factor : $unitCost;

            $pdo->prepare(
                'UPDATE purchase_order_items
                 SET quantity_ordered = ?, stock_quantity = ?, unit_cost = ?, stock_unit_cost = ?, line_total = ?
                 WHERE id = ?'
            )->execute([$quantity, $stockQuantity, $unitCost, $stockUnitCost, round($quantity * $unitCost, 2), $itemId]);

            self::recalculate((int) $item['purchase_order_id']);
        });
    }

    /** Remove a line only when nothing has been received against it. */
    public static function removeItem(int $itemId): int
    {
        return Database::transaction(function () use ($itemId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM purchase_order_items WHERE id = ? FOR UPDATE');
            $stmt->execute([$itemId]);
            $item = $stmt->fetch();
            if (!$item) {
                throw new \InvalidArgumentException('Purchase order item not found.');
            }
            $status = (string) $pdo->query('SELECT status FROM purchase_orders WHERE id = ' . (int) $item['purchase_order_id'])->fetchColumn();
            if (!in_array($status, ['draft', 'ordered', 'partial'], true)) {
                throw new \InvalidArgumentException('This purchase order can no longer be edited.');
            }
            if ((float) $item['quantity_received'] > 0) {
                throw new \InvalidArgumentException('Cannot remove an item that has already been received.');
            }
            $pdo->prepare('DELETE FROM purchase_order_items WHERE id = ?')->execute([$itemId]);
            self::recalculate((int) $item['purchase_order_id']);
            return (int) $item['purchase_order_id'];
        });
    }

    /**
     * Update the order header. The supplier cannot change once a receipt exists
     * because receipts record the supplier they were received against.
     */
    public static function updateHeader(int $purchaseOrderId, array $data): void
    {
        Database::transaction(function () use ($purchaseOrderId, $data) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$purchaseOrderId]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Purchase order not found.');
            }
            if ($order['status'] === 'cancelled') {
                throw new \InvalidArgumentException('A cancelled purchase order cannot be changed.');
            }
            if ($order['status'] === 'received') {
                throw new \InvalidArgumentException('A fully received purchase order cannot be changed.');
            }
            $hasReceipts = (int) $pdo->query('SELECT COUNT(*) FROM purchase_receipts WHERE purchase_order_id = ' . $purchaseOrderId)->fetchColumn() > 0;
            $supplierId = $data['supplier_id'] ?? null;
            if ($hasReceipts && (int) $supplierId !== (int) $order['supplier_id']) {
                throw new \InvalidArgumentException('The supplier cannot be changed after materials have been received.');
            }

            $pdo->prepare(
                'UPDATE purchase_orders
                 SET supplier_id = ?, order_date = ?, expected_date = ?, notes = ?, shipping_cost = ?, discount_amount = ?
                 WHERE id = ?'
            )->execute([
                $supplierId ?: null,
                $data['order_date'],
                $data['expected_date'] ?: null,
                $data['notes'] ?: null,
                max(0, (float) ($data['shipping_cost'] ?? 0)),
                max(0, (float) ($data['discount_amount'] ?? 0)),
                $purchaseOrderId,
            ]);
            self::recalculate($purchaseOrderId);
        });
    }

    /** Draft -> ordered. Records when it was placed and refreshes supplier prices. */
    public static function place(int $purchaseOrderId): void
    {
        Database::transaction(function () use ($purchaseOrderId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$purchaseOrderId]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Purchase order not found.');
            }
            if (!self::canTransition((string) $order['status'], 'ordered')) {
                throw new \InvalidArgumentException('Only a draft purchase order can be placed.');
            }
            if ((int) $pdo->query('SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id = ' . $purchaseOrderId)->fetchColumn() === 0) {
                throw new \InvalidArgumentException('Add at least one material before placing the order.');
            }
            $pdo->prepare("UPDATE purchase_orders SET status = 'ordered', placed_at = NOW() WHERE id = ?")->execute([$purchaseOrderId]);

            $items = $pdo->prepare('SELECT material_id, unit_id, unit_cost FROM purchase_order_items WHERE purchase_order_id = ?');
            $items->execute([$purchaseOrderId]);
            foreach ($items->fetchAll() as $item) {
                if (!empty($order['supplier_id'])) {
                    self::touchSupplierMaterial((int) $order['supplier_id'], (int) $item['material_id'], (int) $item['unit_id'], (float) $item['unit_cost']);
                }
            }
        });
    }

    /**
     * Cancel an order. Received material and receipts are preserved exactly;
     * nothing is reversed and no stock moves.
     */
    public static function cancel(int $purchaseOrderId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new \InvalidArgumentException('Enter a reason for cancelling.');
        }
        Database::transaction(function () use ($purchaseOrderId, $reason) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$purchaseOrderId]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Purchase order not found.');
            }
            if (!self::canTransition((string) $order['status'], 'cancelled')) {
                throw new \InvalidArgumentException('This purchase order can no longer be cancelled.');
            }
            $pdo->prepare("UPDATE purchase_orders SET status = 'cancelled', cancelled_at = NOW(), cancelled_reason = ? WHERE id = ?")
                ->execute([$reason, $purchaseOrderId]);
        });
    }

    /** Remember the supplier's latest price for a material (a convenience cache only). */
    public static function touchSupplierMaterial(int $supplierId, int $materialId, int $unitId, float $unitCost): void
    {
        if ($supplierId <= 0 || $materialId <= 0) {
            return;
        }
        Database::connection()->prepare(
            'INSERT INTO supplier_materials (supplier_id, material_id, last_price, purchase_unit_id)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE last_price = VALUES(last_price), purchase_unit_id = VALUES(purchase_unit_id)'
        )->execute([$supplierId, $materialId, $unitCost, $unitId > 0 ? $unitId : null]);
    }
}

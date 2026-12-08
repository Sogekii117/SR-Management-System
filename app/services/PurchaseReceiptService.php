<?php

namespace App\Services;

use App\Core\Database;

/**
 * Receives materials against an existing purchase order: converts the ordered
 * unit to the material's stock unit with the material-specific conversion,
 * records one stock-in movement per received line, and updates the PO.
 */
class PurchaseReceiptService
{
    /**
     * @param array<int, mixed> $receivedInput purchase_order_item_id => quantity received
     */
    public static function receive(
        int $purchaseOrderId,
        array $receivedInput,
        string $receivedDate,
        ?string $notes,
        string $token,
        ?int $userId
    ): int {
        if ($token === '' || strlen($token) > 64) {
            throw new \InvalidArgumentException('The receiving form expired. Reload the purchase order and try again.');
        }

        return Database::transaction(function () use ($purchaseOrderId, $receivedInput, $receivedDate, $notes, $token, $userId) {
            $pdo = Database::connection();
            $poStmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE');
            $poStmt->execute([$purchaseOrderId]);
            $order = $poStmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Purchase order not found.');
            }
            if (!in_array($order['status'], ['ordered', 'partial'], true)) {
                throw new \InvalidArgumentException('Only an ordered or partially received purchase order can be received.');
            }

            try {
                $pdo->prepare(
                    'INSERT INTO purchase_receipts (purchase_order_id, supplier_id, received_date, notes, created_by, submission_token)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$purchaseOrderId, $order['supplier_id'], $receivedDate, $notes, $userId, $token]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \InvalidArgumentException('This delivery was already submitted. Reload the purchase order before receiving again.');
                }
                throw $e;
            }
            $receiptId = (int) $pdo->lastInsertId();

            $itemsStmt = $pdo->prepare(
                'SELECT poi.*, m.unit_id AS stock_unit_id, m.name AS material_name
                 FROM purchase_order_items poi JOIN materials m ON m.id = poi.material_id
                 WHERE poi.purchase_order_id = ? ORDER BY poi.id'
            );
            $itemsStmt->execute([$purchaseOrderId]);
            $itemStmt = $pdo->prepare(
                'INSERT INTO purchase_receipt_items
                    (purchase_receipt_id, purchase_order_item_id, material_id, unit_id, quantity, input_quantity, unit_cost, stock_movement_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $updateItem = $pdo->prepare('UPDATE purchase_order_items SET quantity_received = quantity_received + ? WHERE id = ?');

            $anyReceived = false;
            foreach ($itemsStmt->fetchAll() as $item) {
                $requested = (float) ($receivedInput[$item['id']] ?? 0);
                $remaining = (float) $item['quantity_ordered'] - (float) $item['quantity_received'];
                $quantity = min($requested, max(0, $remaining));
                if ($quantity <= 0) {
                    continue;
                }

                $orderUnit = (int) ($item['unit_id'] ?: $item['stock_unit_id']);
                $stockUnit = (int) $item['stock_unit_id'];
                $factor = UnitConverter::factor((int) $item['material_id'], $orderUnit, $stockUnit);
                if ($factor === null) {
                    throw new \InvalidArgumentException(
                        "No unit conversion for {$item['material_name']} from the order unit to its stock unit. Add one in Settings → Unit conversions."
                    );
                }
                $stockQuantity = $quantity * $factor;
                $unitCostPerStock = $factor > 0 ? (float) $item['unit_cost'] / $factor : (float) $item['unit_cost'];

                $anyReceived = true;
                StockService::lockMaterial((int) $item['material_id']);
                $movementId = StockService::record(
                    (int) $item['material_id'], 'purchase_receipt', 'in', $stockQuantity,
                    $unitCostPerStock, 'purchase_receipt', $receiptId,
                    'Received on PO #' . $order['po_number'], $userId
                );
                $itemStmt->execute([
                    $receiptId, $item['id'], $item['material_id'], $orderUnit,
                    $stockQuantity, $quantity, $item['unit_cost'], $movementId,
                ]);
                $updateItem->execute([$quantity, $item['id']]);
            }

            if (!$anyReceived) {
                throw new \InvalidArgumentException('Enter at least one received quantity.');
            }

            $statusRows = $pdo->prepare('SELECT quantity_ordered, quantity_received FROM purchase_order_items WHERE purchase_order_id = ?');
            $statusRows->execute([$purchaseOrderId]);
            $allComplete = true;
            $anyReceivedTotal = false;
            foreach ($statusRows->fetchAll() as $row) {
                if ((float) $row['quantity_received'] > 0) {
                    $anyReceivedTotal = true;
                }
                if ((float) $row['quantity_received'] + 0.0001 < (float) $row['quantity_ordered']) {
                    $allComplete = false;
                }
            }
            $status = $allComplete ? 'received' : ($anyReceivedTotal ? 'partial' : 'ordered');
            $pdo->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?')->execute([$status, $purchaseOrderId]);

            return $receiptId;
        });
    }
}

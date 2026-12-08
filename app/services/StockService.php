<?php

namespace App\Services;

use App\Core\Database;

/**
 * Inventory ledger. Stock quantities are always derived from movements.
 * available = on-hand - reserved (reservations are a placeholder for later phases).
 */
class StockService
{
    public static function record(
        int $materialId,
        string $type,
        string $direction,
        float $quantity,
        float $unitCost = 0.0,
        ?string $referenceType = null,
        int|string|null $referenceId = null,
        ?string $notes = null,
        ?int $userId = null
    ): int {
        $stmt = Database::connection()->prepare(
            'INSERT INTO material_stock_movements
                (material_id, movement_type, direction, quantity, unit_cost,
                 reference_type, reference_id, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $materialId, $type, $direction, $quantity, $unitCost, $referenceType,
            $referenceId !== null ? (int) $referenceId : null, $notes, $userId,
        ]);
        return (int) Database::connection()->lastInsertId();
    }

    public static function currentStock(int $materialId): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END), 0)
             FROM material_stock_movements WHERE material_id = ?"
        );
        $stmt->execute([$materialId]);
        return (float) $stmt->fetchColumn();
    }

    public static function reserved(int $materialId): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations
             WHERE material_id = ? AND status = 'reserved'"
        );
        $stmt->execute([$materialId]);
        return (float) $stmt->fetchColumn();
    }

    /**
     * Quantity issued to production and not yet reconciled. Issuing already
     * removed it from physical stock; this is the separately tracked balance.
     */
    public static function issued(int $materialId): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT
                COALESCE((SELECT SUM(pmii.issued_quantity) FROM production_material_issue_items pmii
                          WHERE pmii.material_id = ?), 0)
              - COALESCE((SELECT SUM(pr.consumed_quantity + pr.returned_quantity + pr.wastage_quantity)
                          FROM production_material_reconciliations pr
                          JOIN order_item_material_requirements r ON r.id = pr.requirement_id
                          WHERE r.material_id = ? AND pr.status = 'applied'), 0)"
        );
        $stmt->execute([$materialId, $materialId]);
        return max(0.0, (float) $stmt->fetchColumn());
    }

    /**
     * Material on open purchase orders, converted to the stock unit.
     * @return array{quantity: float, missing_conversion: bool, lines: array}
     */
    public static function incoming(int $materialId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT poi.quantity_ordered - poi.quantity_received AS remaining,
                    poi.unit_id, m.unit_id AS stock_unit_id, po.po_number,
                    u.abbreviation AS order_unit_abbr, su.abbreviation AS stock_unit_abbr
             FROM purchase_order_items poi
             JOIN purchase_orders po ON po.id = poi.purchase_order_id
             JOIN materials m ON m.id = poi.material_id
             LEFT JOIN units u ON u.id = poi.unit_id
             LEFT JOIN units su ON su.id = m.unit_id
             WHERE poi.material_id = ?
               AND po.status IN (\'ordered\', \'partial\')
               AND poi.quantity_ordered - poi.quantity_received > 0
             ORDER BY poi.id'
        );
        $stmt->execute([$materialId]);

        $total = 0.0;
        $missing = false;
        $lines = [];
        foreach ($stmt->fetchAll() as $row) {
            $remaining = (float) $row['remaining'];
            $from = (int) ($row['unit_id'] ?: $row['stock_unit_id']);
            $to = (int) $row['stock_unit_id'];
            $factor = UnitConverter::factor($materialId, $from, $to);
            $converted = $factor === null ? null : $remaining * $factor;
            if ($converted === null) {
                $missing = true;
            } else {
                $total += $converted;
            }
            $lines[] = [
                'po_number' => $row['po_number'],
                'remaining' => $remaining,
                'order_unit_abbr' => $row['order_unit_abbr'] ?? '',
                'converted' => $converted,
                'stock_unit_abbr' => $row['stock_unit_abbr'] ?? '',
            ];
        }
        return ['quantity' => round($total, 3), 'missing_conversion' => $missing, 'lines' => $lines];
    }

    /**
     * All inventory views for one material.
     * @return array{physical: float, reserved: float, available: float, issued: float,
     *               incoming: float, incoming_missing: bool, min_stock: float,
     *               is_low: bool, is_out: bool, is_short: bool, shortage: float}
     */
    public static function summary(int $materialId): array
    {
        $materialStmt = Database::connection()->prepare('SELECT min_stock FROM materials WHERE id = ?');
        $materialStmt->execute([$materialId]);
        $minStock = (float) ($materialStmt->fetchColumn() ?: 0);

        $physical = self::currentStock($materialId);
        $reserved = self::reserved($materialId);
        $incoming = self::incoming($materialId);
        $shortage = max(0.0, $reserved - $physical);

        return [
            'physical' => $physical,
            'reserved' => $reserved,
            'available' => $physical - $reserved,
            'issued' => self::issued($materialId),
            'incoming' => $incoming['quantity'],
            'incoming_missing' => $incoming['missing_conversion'],
            'min_stock' => $minStock,
            'is_low' => $physical < $minStock,
            'is_out' => $physical <= 0.0001,
            'is_short' => $shortage > 0.0001,
            'shortage' => $shortage,
        ];
    }

    /** Lock a material row for the duration of a stock-changing transaction. */
    public static function lockMaterial(int $materialId): void
    {
        $stmt = Database::connection()->prepare('SELECT id FROM materials WHERE id = ? FOR UPDATE');
        $stmt->execute([$materialId]);
    }

    /**
     * Record a controlled adjustment: either a physical-count correction or a
     * typed movement. Never overwrites the ledger.
     *
     * @param array<int, string> $allowedTypes
     * @return array{movement_id: int, type: string, direction: string, quantity: float, previous: float, resulting: float}
     */
    public static function adjust(
        int $materialId,
        ?float $physicalCount,
        string $type,
        string $direction,
        float $quantity,
        ?string $notes,
        ?int $userId,
        array $allowedTypes
    ): array {
        return Database::transaction(function () use ($materialId, $physicalCount, $type, $direction, $quantity, $notes, $userId, $allowedTypes) {
            self::lockMaterial($materialId);
            $materialStmt = Database::connection()->prepare('SELECT cost_per_unit FROM materials WHERE id = ?');
            $materialStmt->execute([$materialId]);
            $material = $materialStmt->fetch();
            if (!$material) {
                throw new \InvalidArgumentException('Material not found.');
            }

            $current = self::currentStock($materialId);
            if ($physicalCount !== null) {
                if ($physicalCount < 0) {
                    throw new \InvalidArgumentException('Enter a valid physical count (zero or more).');
                }
                if ($notes === null || trim($notes) === '') {
                    throw new \InvalidArgumentException('Enter a reason for the stock adjustment.');
                }
                $difference = round($physicalCount - $current, 3);
                if (abs($difference) < 0.0005) {
                    throw new \InvalidArgumentException('The physical count matches the system quantity; nothing to adjust.');
                }
                $type = 'adjustment';
                $direction = $difference > 0 ? 'in' : 'out';
                $quantity = abs($difference);
                $notes = 'Physical count ' . $physicalCount . ' (system ' . $current . '): ' . $notes;
            } else {
                if (!in_array($type, $allowedTypes, true)) {
                    $type = 'adjustment';
                }
                $direction = in_array($direction, ['in', 'out'], true) ? $direction : 'in';
                if ($type === 'return') {
                    $direction = 'in';
                } elseif ($type === 'damage') {
                    $direction = 'out';
                }
                if ($quantity <= 0) {
                    throw new \InvalidArgumentException('Enter a quantity greater than zero.');
                }
                if ($direction === 'out' && $quantity > $current + 0.0001) {
                    throw new \InvalidArgumentException('Cannot remove more than the current stock.');
                }
                $notes = $notes ?: status_label($type);
            }

            $movementId = self::record(
                $materialId, $type, $direction, $quantity,
                (float) ($material['cost_per_unit'] ?? 0), 'manual', null, $notes, $userId
            );
            return [
                'movement_id' => $movementId,
                'type' => $type,
                'direction' => $direction,
                'quantity' => $quantity,
                'previous' => $current,
                'resulting' => $current + ($direction === 'in' ? $quantity : -$quantity),
            ];
        });
    }

    /** @return array<int, float> material_id => on-hand quantity */
    public static function stockMap(): array
    {
        $rows = Database::connection()->query(
            "SELECT material_id,
                    SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) AS qty
             FROM material_stock_movements GROUP BY material_id"
        )->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['material_id']] = (float) $row['qty'];
        }
        return $map;
    }
}

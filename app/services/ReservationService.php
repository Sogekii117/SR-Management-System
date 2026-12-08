<?php

namespace App\Services;

use App\Core\Database;

/**
 * Reserves available stock for an order's material requirement snapshots.
 * Available = physical stock - active reservations. Never over-reserves and
 * never touches physical stock (reservations are a separate balance).
 */
class ReservationService
{
    /**
     * Reserve whatever is still missing for an order.
     * Kept for existing callers; identical to a full sync.
     *
     * @return array{reserved: float, released: float, shortages: array, skipped: array}
     */
    public static function reserveForOrder(int $orderId, ?int $userId): array
    {
        return self::syncForOrder($orderId, $userId, 'Materials reserved');
    }

    /**
     * Reconcile an order's reservations with its current requirement snapshots:
     * release excess (requirement reduced) and reserve the difference (increased).
     * Idempotent: revisiting an order never creates duplicate reservations.
     *
     * @return array{reserved: float, released: float, shortages: array, skipped: array}
     */
    public static function syncForOrder(int $orderId, ?int $userId, ?string $reason = null): array
    {
        return Database::transaction(function () use ($orderId, $userId, $reason) {
            $pdo = Database::connection();
            $orderStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $orderStmt->execute([$orderId]);
            $order = $orderStmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Order not found.');
            }
            if ($order['status'] === 'cancelled') {
                $released = self::releaseForOrder($orderId, $reason ?? 'Order cancelled');
                return ['reserved' => 0.0, 'released' => (float) $released, 'shortages' => [], 'skipped' => []];
            }

            $reqStmt = $pdo->prepare(
                'SELECT r.* FROM order_item_material_requirements r
                 JOIN order_items oi ON oi.id = r.order_item_id
                 WHERE oi.order_id = ? ORDER BY r.id'
            );
            $reqStmt->execute([$orderId]);
            $requirements = $reqStmt->fetchAll();

            $materialIds = array_values(array_unique(array_map(static fn ($r) => (int) $r['material_id'], $requirements)));
            sort($materialIds);
            foreach ($materialIds as $materialId) {
                StockService::lockMaterial($materialId);
            }

            $sumReserved = $pdo->prepare(
                "SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations WHERE requirement_id = ? AND status = 'reserved'"
            );
            $updateReq = $pdo->prepare('UPDATE order_item_material_requirements SET reserved_quantity = ? WHERE id = ?');
            $jobStmt = $pdo->prepare('SELECT id FROM production_jobs WHERE order_item_id = ? LIMIT 1');
            $insert = $pdo->prepare(
                "INSERT INTO stock_reservations
                    (material_id, production_job_id, order_id, order_item_id, requirement_id, quantity, status, notes, created_by, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'reserved', ?, ?, NOW())"
            );

            $reservedTotal = 0.0;
            $releasedTotal = 0.0;
            $shortages = [];
            $skipped = [];

            foreach ($requirements as $req) {
                $sumReserved->execute([$req['id']]);
                $already = round((float) $sumReserved->fetchColumn(), 3);
                $required = round((float) $req['required_quantity'], 3);

                if ($already > $required + 0.0001) {
                    $excess = round($already - $required, 3);
                    $released = self::takeFromRequirement(
                        (int) $req['id'], $excess, 'released', $reason ?? 'Requirement reduced'
                    );
                    $releasedTotal += $released;
                    $already = round($already - $released, 3);
                } elseif ($already + 0.0001 < $required) {
                    if ((int) $req['conversion_missing'] === 1) {
                        $skipped[] = $req['material_name'] . ' (no unit conversion configured)';
                    } else {
                        $needed = round($required - $already, 3);
                        $physical = StockService::currentStock((int) $req['material_id']);
                        $reservedAll = StockService::reserved((int) $req['material_id']);
                        $available = max(0.0, $physical - $reservedAll);
                        $toReserve = round(min($needed, $available), 3);
                        if ($toReserve > 0) {
                            $jobStmt->execute([$req['order_item_id']]);
                            $jobId = (int) ($jobStmt->fetchColumn() ?: 0) ?: null;
                            $insert->execute([
                                $req['material_id'], $jobId, $orderId, $req['order_item_id'], $req['id'],
                                $toReserve, $reason ?? 'Materials reserved', $userId,
                            ]);
                            $reservedTotal += $toReserve;
                            $already = round($already + $toReserve, 3);
                        }
                        $short = round($needed - $toReserve, 3);
                        if ($short > 0.0001) {
                            $shortages[] = [
                                'material' => $req['material_name'],
                                'shortage' => $short,
                                'unit' => $req['stock_unit_id'] ? '' : '',
                            ];
                        }
                    }
                }

                $updateReq->execute([$already, $req['id']]);
            }

            return [
                'reserved' => round($reservedTotal, 3),
                'released' => round($releasedTotal, 3),
                'shortages' => $shortages,
                'skipped' => $skipped,
            ];
        });
    }

    /** Release every still-active reservation for an order (e.g. on cancellation). */
    public static function releaseForOrder(int $orderId, ?string $reason = null): int
    {
        return Database::transaction(function () use ($orderId, $reason) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                "UPDATE stock_reservations
                 SET status = 'released', updated_at = NOW(),
                     notes = LEFT(CONCAT_WS(' · ', NULLIF(notes, ''), ?), 255)
                 WHERE order_id = ? AND status = 'reserved'"
            );
            $stmt->execute([$reason ?? 'Reservation released', $orderId]);
            $count = $stmt->rowCount();

            $pdo->prepare(
                "UPDATE order_item_material_requirements r
                 SET reserved_quantity = (
                    SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations s
                    WHERE s.requirement_id = r.id AND s.status = 'reserved'
                 )
                 WHERE r.order_item_id IN (SELECT id FROM order_items WHERE order_id = ?)"
            )->execute([$orderId]);

            return $count;
        });
    }

    /**
     * Take quantity out of a requirement's active reservations FIFO.
     * For a partial row, a new row keeps the taken quantity and the original
     * row keeps the remainder, so the total and the status history stay intact.
     */
    public static function takeFromRequirement(int $requirementId, float $quantity, string $status, string $note): float
    {
        if (!in_array($status, ['consumed', 'released'], true) || $quantity <= 0) {
            return 0.0;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT * FROM stock_reservations
             WHERE requirement_id = ? AND status = 'reserved'
             ORDER BY id FOR UPDATE"
        );
        $stmt->execute([$requirementId]);
        $rows = $stmt->fetchAll();

        $remaining = round($quantity, 3);
        $taken = 0.0;
        $updateFull = $pdo->prepare(
            "UPDATE stock_reservations
             SET status = ?, updated_at = NOW(), notes = LEFT(CONCAT_WS(' · ', NULLIF(notes, ''), ?), 255)
             WHERE id = ?"
        );
        $split = $pdo->prepare(
            "INSERT INTO stock_reservations
                (material_id, production_job_id, order_id, order_item_id, requirement_id, quantity, status, notes, created_by, created_at, updated_at)
             SELECT material_id, production_job_id, order_id, order_item_id, requirement_id, ?, ?, ?, created_by, created_at, NOW()
             FROM stock_reservations WHERE id = ?"
        );
        $reduce = $pdo->prepare('UPDATE stock_reservations SET quantity = quantity - ?, updated_at = NOW() WHERE id = ?');

        foreach ($rows as $row) {
            if ($remaining <= 0.0001) {
                break;
            }
            $rowQty = round((float) $row['quantity'], 3);
            if ($rowQty <= $remaining + 0.0001) {
                $updateFull->execute([$status, $note, $row['id']]);
                $remaining = round($remaining - $rowQty, 3);
                $taken += $rowQty;
            } else {
                $split->execute([$remaining, $status, $note, $row['id']]);
                $reduce->execute([$remaining, $row['id']]);
                $taken += $remaining;
                $remaining = 0.0;
            }
        }
        return round($taken, 3);
    }
}

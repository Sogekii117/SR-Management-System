<?php

namespace App\Services;

use App\Core\Database;

/**
 * Issues materials to a production job (stock out) and reconciles estimated
 * vs actual usage. Issuing removes physical stock exactly once; reconciliation
 * never deducts it again and only returns unused material to stock.
 */
class ProductionIssueService
{
    /**
     * @param ?array<int, float> $quantities requirement_id => quantity (null = issue all remaining)
     * @return array{issued: array, shortages: array}
     */
    public static function issue(int $jobId, ?int $userId, ?array $quantities = null, string $token = ''): array
    {
        if ($token === '' || strlen($token) > 64) {
            throw new \InvalidArgumentException('The issue form expired. Reload the job and try again.');
        }

        return Database::transaction(function () use ($jobId, $userId, $quantities, $token) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                'SELECT pj.*, oi.order_id FROM production_jobs pj
                 JOIN order_items oi ON oi.id = pj.order_item_id
                 WHERE pj.id = ? FOR UPDATE'
            );
            $stmt->execute([$jobId]);
            $job = $stmt->fetch();
            if (!$job) {
                throw new \InvalidArgumentException('Production job not found.');
            }
            $orderStmt = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
            $orderStmt->execute([$job['order_id']]);
            if ($orderStmt->fetchColumn() === 'cancelled') {
                throw new \InvalidArgumentException('Cannot issue materials for a cancelled order.');
            }

            $reqStmt = $pdo->prepare(
                'SELECT * FROM order_item_material_requirements WHERE order_item_id = ? ORDER BY id'
            );
            $reqStmt->execute([$job['order_item_id']]);
            $requirements = $reqStmt->fetchAll();

            // 1. Requested quantity per requirement.
            $issueAll = $quantities === null;
            $plan = [];
            $shortages = [];
            foreach ($requirements as $req) {
                $remaining = round((float) $req['required_quantity'] - (float) $req['issued_quantity'], 3);
                if ($remaining <= 0.0001) {
                    continue;
                }
                if ((int) $req['conversion_missing'] === 1) {
                    if ($issueAll || array_key_exists($req['id'], $quantities)) {
                        $shortages[] = ['material' => $req['material_name'], 'shortage' => $remaining, 'note' => 'no unit conversion'];
                    }
                    continue;
                }
                if (!$issueAll) {
                    if (!array_key_exists($req['id'], $quantities)) {
                        continue;
                    }
                    $requested = (float) $quantities[$req['id']];
                } else {
                    $requested = $remaining;
                }
                if ($requested <= 0.0001) {
                    continue;
                }
                if ($requested > $remaining + 0.0001) {
                    $shortages[] = ['material' => $req['material_name'], 'shortage' => round($requested - $remaining, 3), 'note' => 'more than remaining'];
                    continue;
                }
                $plan[] = ['req' => $req, 'quantity' => round($requested, 3)];
            }

            // 2. Lock every affected material in a consistent order.
            $materialIds = array_values(array_unique(array_map(static fn ($p) => (int) $p['req']['material_id'], $plan)));
            sort($materialIds);
            foreach ($materialIds as $materialId) {
                StockService::lockMaterial($materialId);
            }

            // 3. Validate availability (own reservation + unreserved physical stock),
            //    simulating consumption so several requirements share correctly.
            $simulated = [];
            foreach ($materialIds as $materialId) {
                $simulated[$materialId] = [
                    'physical' => StockService::currentStock($materialId),
                    'reserved' => StockService::reserved($materialId),
                ];
            }
            $reservedForReq = $pdo->prepare(
                "SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations WHERE requirement_id = ? AND status = 'reserved'"
            );
            foreach ($plan as $index => $entry) {
                $materialId = (int) $entry['req']['material_id'];
                $reservedForReq->execute([$entry['req']['id']]);
                $ownReservation = (float) $reservedForReq->fetchColumn();
                $unreserved = max(0.0, $simulated[$materialId]['physical'] - $simulated[$materialId]['reserved']);
                $allowed = $ownReservation + $unreserved;
                if ($entry['quantity'] > $allowed + 0.0001) {
                    $shortages[] = [
                        'material' => $entry['req']['material_name'],
                        'shortage' => round($entry['quantity'] - $allowed, 3),
                        'note' => 'insufficient available stock',
                    ];
                    continue;
                }
                $simulated[$materialId]['physical'] = round($simulated[$materialId]['physical'] - $entry['quantity'], 3);
                $simulated[$materialId]['reserved'] = round($simulated[$materialId]['reserved'] - min($entry['quantity'], $ownReservation), 3);
            }

            if ($shortages) {
                return ['issued' => [], 'shortages' => $shortages];
            }
            if (!$plan) {
                return ['issued' => [], 'shortages' => []];
            }

            // 4. Record the issue header once (the token blocks duplicate submissions).
            try {
                $pdo->prepare(
                    'INSERT INTO production_material_issues (production_job_id, order_item_id, issued_date, notes, created_by, submission_token)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$jobId, $job['order_item_id'], date('Y-m-d'), 'Materials issued to production', $userId, $token]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \InvalidArgumentException('This material issue was already submitted. Reload the job before issuing again.');
                }
                throw $e;
            }
            $issueId = (int) $pdo->lastInsertId();

            $issueItem = $pdo->prepare(
                'INSERT INTO production_material_issue_items
                    (issue_id, requirement_id, material_id, required_quantity, issued_quantity, unit_cost, stock_movement_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $updateReq = $pdo->prepare('UPDATE order_item_material_requirements SET issued_quantity = issued_quantity + ? WHERE id = ?');
            $refreshReserved = $pdo->prepare(
                "UPDATE order_item_material_requirements SET reserved_quantity = (
                    SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations WHERE requirement_id = ? AND status = 'reserved'
                 ) WHERE id = ?"
            );

            $issued = [];
            foreach ($plan as $entry) {
                $req = $entry['req'];
                $quantity = $entry['quantity'];
                $movementId = StockService::record(
                    (int) $req['material_id'], 'production_consumption', 'out', $quantity,
                    (float) $req['unit_cost'], 'production_issue', $issueId,
                    'Issued to job #' . $job['job_reference'], $userId
                );
                $issueItem->execute([$issueId, $req['id'], $req['material_id'], $quantity, $quantity, $req['unit_cost'], $movementId]);
                $updateReq->execute([$quantity, $req['id']]);
                ReservationService::takeFromRequirement((int) $req['id'], $quantity, 'consumed', 'Issued to production (issue #' . $issueId . ')');
                $refreshReserved->execute([$req['id'], $req['id']]);
                $issued[] = ['material' => $req['material_name'], 'quantity' => $quantity];
            }

            return ['issued' => $issued, 'shortages' => []];
        });
    }

    /**
     * Reconcile material issued to a job.
     *
     * Each row must satisfy: outstanding issued = consumed + returned + wasted.
     * Consumed and wasted are already out of stock from issuing, so only the
     * returned quantity creates a stock-in movement. History is append-only.
     *
     * @param array<int, array{consumed?: float, returned?: float, wasted?: float, notes?: string}> $rows requirement_id => values
     * @return array{reconciled: int, errors: array}
     */
    public static function reconcile(int $jobId, array $rows, ?int $userId): array
    {
        return Database::transaction(function () use ($jobId, $rows, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT pj.* FROM production_jobs pj WHERE pj.id = ? FOR UPDATE');
            $stmt->execute([$jobId]);
            $job = $stmt->fetch();
            if (!$job) {
                return ['reconciled' => 0, 'errors' => ['Production job not found.']];
            }

            $reqStmt = $pdo->prepare(
                'SELECT r.* FROM order_item_material_requirements r WHERE r.order_item_id = ? ORDER BY r.id'
            );
            $reqStmt->execute([$job['order_item_id']]);
            $requirements = $reqStmt->fetchAll();

            $issuedStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(issued_quantity), 0) FROM production_material_issue_items WHERE requirement_id = ?'
            );
            $reconciledStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(consumed_quantity + returned_quantity + wastage_quantity), 0)
                 FROM production_material_reconciliations WHERE requirement_id = ? AND status = 'applied'"
            );

            $plan = [];
            $errors = [];
            foreach ($requirements as $req) {
                if (!array_key_exists($req['id'], $rows)) {
                    continue;
                }
                $input = $rows[$req['id']];
                $consumed = max(0.0, round((float) ($input['consumed'] ?? 0), 3));
                $returned = max(0.0, round((float) ($input['returned'] ?? 0), 3));
                $wasted = max(0.0, round((float) ($input['wasted'] ?? 0), 3));
                $notes = trim((string) ($input['notes'] ?? '')) ?: null;

                $issuedStmt->execute([$req['id']]);
                $reconciledStmt->execute([$req['id']]);
                $outstanding = round((float) $issuedStmt->fetchColumn() - (float) $reconciledStmt->fetchColumn(), 3);
                if ($outstanding <= 0.0001) {
                    $errors[] = $req['material_name'] . ': nothing issued is waiting for reconciliation.';
                    continue;
                }
                $sum = round($consumed + $returned + $wasted, 3);
                if (abs($sum - $outstanding) > 0.001) {
                    $errors[] = $req['material_name'] . ': consumed + returned + wasted must equal the outstanding issued quantity (' . qty($outstanding) . ').';
                    continue;
                }
                $plan[] = [
                    'req' => $req,
                    'issued' => $outstanding,
                    'consumed' => $consumed,
                    'returned' => $returned,
                    'wasted' => $wasted,
                    'notes' => $notes,
                ];
            }

            if ($errors) {
                return ['reconciled' => 0, 'errors' => $errors];
            }
            if (!$plan) {
                return ['reconciled' => 0, 'errors' => ['Enter reconciliation quantities.']];
            }

            $insert = $pdo->prepare(
                'INSERT INTO production_material_reconciliations
                    (production_job_id, requirement_id, issued_quantity, consumed_quantity, returned_quantity,
                     wastage_quantity, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $updateReq = $pdo->prepare(
                'UPDATE order_item_material_requirements
                 SET actual_quantity = actual_quantity + ?, wastage_actual = wastage_actual + ?, is_reconciled = 1
                 WHERE id = ?'
            );
            $linkMovement = $pdo->prepare('UPDATE production_material_reconciliations SET return_movement_id = ? WHERE id = ?');

            foreach ($plan as $entry) {
                $req = $entry['req'];
                $insert->execute([
                    $jobId, $req['id'], $entry['issued'], $entry['consumed'], $entry['returned'],
                    $entry['wasted'], $entry['notes'], $userId,
                ]);
                $reconciliationId = (int) $pdo->lastInsertId();

                if ($entry['returned'] > 0.0001) {
                    StockService::lockMaterial((int) $req['material_id']);
                    $movementId = StockService::record(
                        (int) $req['material_id'], 'return', 'in', $entry['returned'],
                        (float) $req['unit_cost'], 'production_reconciliation', $reconciliationId,
                        'Unused material returned from job #' . $job['job_reference'], $userId
                    );
                    $linkMovement->execute([$movementId, $reconciliationId]);
                }
                $updateReq->execute([$entry['consumed'], $entry['wasted'], $req['id']]);
                \App\Core\ActivityLog::record(
                    'production_reconciled', 'production_job', $jobId,
                    $req['material_name'] . ': used ' . qty($entry['consumed']) . ', returned ' . qty($entry['returned']) . ', wasted ' . qty($entry['wasted'])
                );
            }

            return ['reconciled' => count($plan), 'errors' => []];
        });
    }

    /** Reverse one reconciliation record with a traceable stock correction. */
    public static function reverseReconciliation(int $reconciliationId, string $reason, ?int $userId): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Enter a reason for the correction.');
        }

        Database::transaction(function () use ($reconciliationId, $reason, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM production_material_reconciliations WHERE id = ? FOR UPDATE');
            $stmt->execute([$reconciliationId]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new \InvalidArgumentException('Reconciliation record not found.');
            }
            if ($row['status'] !== 'applied') {
                throw new \InvalidArgumentException('That reconciliation was already reversed.');
            }

            $reqStmt = $pdo->prepare('SELECT * FROM order_item_material_requirements WHERE id = ?');
            $reqStmt->execute([$row['requirement_id']]);
            $req = $reqStmt->fetch();
            if (!$req) {
                throw new \InvalidArgumentException('The linked requirement no longer exists.');
            }

            $reverseMovementId = null;
            if ((float) $row['returned_quantity'] > 0.0001) {
                StockService::lockMaterial((int) $req['material_id']);
                if (StockService::currentStock((int) $req['material_id']) + 0.0001 < (float) $row['returned_quantity']) {
                    throw new \InvalidArgumentException('Not enough stock to reverse the returned quantity; it may already have been used.');
                }
                $reverseMovementId = StockService::record(
                    (int) $req['material_id'], 'adjustment', 'out', (float) $row['returned_quantity'],
                    (float) $req['unit_cost'], 'reconciliation_reversal', $reconciliationId,
                    'Reversed reconciliation #' . $reconciliationId . ': ' . $reason, $userId
                );
            }

            $pdo->prepare(
                "UPDATE production_material_reconciliations
                 SET status = 'reversed', reversed_at = NOW(), reversed_by = ?, reverse_movement_id = ?
                 WHERE id = ?"
            )->execute([$userId, $reverseMovementId, $reconciliationId]);

            $pdo->prepare(
                'UPDATE order_item_material_requirements
                 SET actual_quantity = GREATEST(0, actual_quantity - ?),
                     wastage_actual = GREATEST(0, wastage_actual - ?),
                     is_reconciled = 0
                 WHERE id = ?'
            )->execute([(float) $row['consumed_quantity'], (float) $row['wastage_quantity'], $row['requirement_id']]);

            \App\Core\ActivityLog::record(
                'production_reconciliation_reversed', 'production_job', (int) $row['production_job_id'],
                'Reconciliation #' . $reconciliationId . ': ' . $reason
            );
        });
    }
}

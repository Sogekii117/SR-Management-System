<?php

namespace App\Services;

use App\Core\Database;

/**
 * Creates orders atomically: order, items (with price snapshots),
 * one production job per item, and an optional initial payment.
 */
class OrderService
{
    public const PAYMENT_METHODS = ['cash', 'gcash', 'maya', 'bank', 'other'];

    /** Allowed order status transitions (production status is separate). */
    public const TRANSITIONS = [
        'pending'   => ['confirmed', 'cancelled'],
        'confirmed' => ['completed', 'cancelled'],
        'completed' => ['confirmed'],
        'cancelled' => ['pending'],
    ];

    /**
     * @param array $order customer_id, sales_channel_id, order_date, due_date, status, notes, discount
     * @param array $items each: product_id, product_name, pricing_method, quantity,
     *                      calculated_unit_price, final_unit_price, line_discount, notes
     */
    public static function create(
        array $order,
        array $items,
        ?float $initialPayment,
        ?int $accountId,
        ?int $userId,
        string $paymentMethod = 'cash',
        ?array $newCustomer = null
    ): int {
        if (empty($items)) {
            throw new \InvalidArgumentException('An order needs at least one product.');
        }
        $orderName = trim((string) ($order['order_name'] ?? ''));
        if (mb_strlen($orderName) > 150) {
            throw new \InvalidArgumentException('Order name must be at most 150 characters.');
        }
        $order['order_name'] = $orderName !== '' ? $orderName : null;

        return Database::transaction(function () use ($order, $items, $initialPayment, $accountId, $userId, $paymentMethod, $newCustomer) {
            $pdo = Database::connection();

            if ($newCustomer !== null) {
                $pdo->prepare(
                    'INSERT INTO customers (name, contact_number, email, address, notes, is_active)
                     VALUES (?, ?, ?, ?, ?, 1)'
                )->execute([
                    $newCustomer['name'],
                    $newCustomer['contact_number'] ?? null,
                    $newCustomer['email'] ?? null,
                    $newCustomer['address'] ?? null,
                    $newCustomer['notes'] ?? null,
                ]);
                $order['customer_id'] = (int) $pdo->lastInsertId();
            }

            $subtotal = 0.0;
            $prepared = [];
            foreach ($items as $item) {
                $quantity = (float) ($item['quantity'] ?? 0);
                $unitPrice = (float) ($item['final_unit_price'] ?? 0);
                $lineDiscount = (float) ($item['line_discount'] ?? 0);
                if ($quantity <= 0) {
                    throw new \InvalidArgumentException('Each order item needs a quantity greater than zero.');
                }
                if ($unitPrice < 0) {
                    throw new \InvalidArgumentException('Unit price cannot be negative.');
                }
                $lineTotal = max(0.0, round($quantity * $unitPrice - $lineDiscount, 2));
                $subtotal += $lineTotal;
                $prepared[] = [
                    'product_id'            => $item['product_id'] ?: null,
                    'product_variant_id'    => $item['product_variant_id'] ?? null,
                    'product_name'          => $item['product_name'],
                    'variant_name'          => $item['variant_name'] ?? null,
                    'pricing_method'        => $item['pricing_method'] ?? 'fixed',
                    'quantity'              => $quantity,
                    'calculated_unit_price' => (float) ($item['calculated_unit_price'] ?? $unitPrice),
                    'final_unit_price'      => $unitPrice,
                    'estimated_unit_cost'   => isset($item['estimated_unit_cost']) ? (float) $item['estimated_unit_cost'] : null,
                    'line_discount'         => $lineDiscount,
                    'line_total'            => $lineTotal,
                    'price_adjustment_reason' => $item['price_adjustment_reason'] ?? null,
                    'notes'                 => $item['notes'] ?? null,
                ];
            }

            $discount = max(0.0, (float) ($order['discount'] ?? 0));
            $total = max(0.0, round($subtotal - $discount, 2));
            $orderNumber = NumberGenerator::next('ORD', 'orders', 'order_number');

            $pdo->prepare(
                'INSERT INTO orders
                    (order_number, order_name, customer_id, sales_channel_id, order_date, due_date, status,
                     notes, subtotal, discount, total_amount, amount_paid, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)'
            )->execute([
                $orderNumber,
                $order['order_name'] ?? null,
                $order['customer_id'] ?: null,
                $order['sales_channel_id'] ?: null,
                $order['order_date'],
                $order['due_date'] ?: null,
                $order['status'] ?? 'pending',
                $order['notes'] ?? null,
                round($subtotal, 2),
                round($discount, 2),
                $total,
                $userId,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items
                    (order_id, product_id, product_variant_id, product_name, variant_name, pricing_method, quantity,
                     calculated_unit_price, final_unit_price, estimated_unit_cost, line_discount, line_total,
                     price_adjustment_reason, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $jobStmt = $pdo->prepare(
                'INSERT INTO production_jobs (job_reference, order_item_id, product_id, quantity, status, expected_date)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );

            foreach ($prepared as $item) {
                $itemStmt->execute([
                    $orderId, $item['product_id'], $item['product_variant_id'], $item['product_name'],
                    $item['variant_name'], $item['pricing_method'],
                    $item['quantity'], $item['calculated_unit_price'], $item['final_unit_price'],
                    $item['estimated_unit_cost'] ?? null, $item['line_discount'], $item['line_total'],
                    $item['price_adjustment_reason'] ?? null, $item['notes'],
                ]);
                $orderItemId = (int) $pdo->lastInsertId();

                $jobReference = NumberGenerator::next('PRD', 'production_jobs', 'job_reference');
                $jobStmt->execute([$jobReference, $orderItemId, $item['product_id'], $item['quantity'], 'not_started', $order['due_date'] ?: null]);

                // Snapshot the material requirements so later recipe edits do not change this order.
                if ($item['product_id']) {
                    $variantId = $item['product_variant_id'] ? (int) $item['product_variant_id'] : null;
                    $recipe = MaterialRequirementService::findRecipe((int) $item['product_id'], $variantId);
                    if ($recipe) {
                        $pdo->prepare('UPDATE order_items SET recipe_id = ? WHERE id = ?')
                            ->execute([$recipe['id'], $orderItemId]);
                    }
                    MaterialRequirementService::snapshotForOrderItem(
                        $orderItemId, (int) $item['product_id'], $variantId, (float) $item['quantity']
                    );
                }
            }

            $initialPayment = round((float) ($initialPayment ?? 0), 2);
            if ($initialPayment > 0) {
                if (!$accountId) {
                    throw new \InvalidArgumentException('Choose an account for the initial payment.');
                }
                $paymentStmt = $pdo->prepare(
                    'INSERT INTO payments (order_id, amount, method, account_id, paid_at, created_by)
                     VALUES (?, ?, ?, ?, NOW(), ?)'
                );
                $paymentStmt->execute([$orderId, $initialPayment, $paymentMethod, $accountId, $userId]);
                $paymentId = (int) $pdo->lastInsertId();

                $txId = FinanceService::record(
                    $accountId, 'customer_payment', $initialPayment, $order['order_date'],
                    'payment', $paymentId, "Initial payment for {$orderNumber}", $userId
                );
                $pdo->prepare('UPDATE payments SET financial_transaction_id = ? WHERE id = ?')
                    ->execute([$txId, $paymentId]);
                $pdo->prepare('UPDATE orders SET amount_paid = ? WHERE id = ?')
                    ->execute([$initialPayment, $orderId]);
            }

            if (($order['status'] ?? 'pending') === 'confirmed') {
                ReservationService::syncForOrder($orderId, $userId, 'Automatic reservation on confirmed order');
            }

            return $orderId;
        });
    }

    /** Update the order header fields (not its items) and refresh totals. */
    public static function updateDetails(int $orderId, array $data): void
    {
        $orderName = trim((string) ($data['order_name'] ?? ''));
        if (mb_strlen($orderName) > 150) {
            throw new \InvalidArgumentException('Order name must be at most 150 characters.');
        }
        $data['order_name'] = $orderName;

        Database::transaction(function () use ($orderId, $data) {
            Database::connection()->prepare(
                'UPDATE orders SET customer_id = ?, sales_channel_id = ?, order_name = ?, order_date = ?,
                    due_date = ?, notes = ?, discount = ? WHERE id = ?'
            )->execute([
                (int) ($data['customer_id'] ?? 0) ?: null,
                (int) ($data['sales_channel_id'] ?? 0) ?: null,
                ($data['order_name'] ?? '') !== '' ? $data['order_name'] : null,
                $data['order_date'],
                ($data['due_date'] ?? '') ?: null,
                ($data['notes'] ?? '') ?: null,
                max(0.0, (float) ($data['discount'] ?? 0)),
                $orderId,
            ]);
            self::recalculate($orderId);
        });
    }

    /** Recalculate an order's subtotal and total from its items. */
    public static function recalculate(int $orderId): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT discount, amount_paid FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new \InvalidArgumentException('Order not found.');
        }

        $sum = $pdo->prepare('SELECT COALESCE(SUM(line_total), 0) FROM order_items WHERE order_id = ?');
        $sum->execute([$orderId]);
        $subtotal = round((float) $sum->fetchColumn(), 2);
        $discount = (float) $order['discount'];
        if ($discount > $subtotal + 0.005) {
            throw new \InvalidArgumentException('The order discount is larger than the new item subtotal. Reduce the discount first.');
        }
        $total = max(0.0, round($subtotal - $discount, 2));
        if ($total + 0.005 < (float) $order['amount_paid']) {
            throw new \InvalidArgumentException(
                'This change would make the order total (' . number_format($total, 2) . ') lower than the '
                . number_format((float) $order['amount_paid'], 2) . ' already paid. Void or adjust payments first.'
            );
        }

        $pdo->prepare('UPDATE orders SET subtotal = ?, total_amount = ? WHERE id = ?')
            ->execute([$subtotal, $total, $orderId]);
        return ['subtotal' => $subtotal, 'total' => $total];
    }

    /** Add one item to an existing order, with its job and recipe snapshot. */
    public static function addItem(int $orderId, array $item, ?int $userId = null): int
    {
        return Database::transaction(function () use ($orderId, $item, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Order not found.');
            }
            if (!in_array($order['status'], ['pending', 'confirmed'], true)) {
                throw new \InvalidArgumentException('Items can only be added while the order is pending or confirmed.');
            }

            $pdo->prepare(
                'INSERT INTO order_items
                    (order_id, product_id, product_variant_id, product_name, variant_name, pricing_method,
                     quantity, calculated_unit_price, final_unit_price, estimated_unit_cost, line_discount,
                     line_total, price_adjustment_reason, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $orderId, $item['product_id'], $item['product_variant_id'], $item['product_name'],
                $item['variant_name'], $item['pricing_method'], $item['quantity'],
                $item['calculated_unit_price'], $item['final_unit_price'], $item['estimated_unit_cost'] ?? null,
                $item['line_discount'], $item['line_total'], $item['price_adjustment_reason'] ?? null,
                $item['notes'],
            ]);
            $orderItemId = (int) $pdo->lastInsertId();

            if ($item['product_id']) {
                $recipe = MaterialRequirementService::findRecipe((int) $item['product_id'], $item['product_variant_id']);
                if ($recipe) {
                    $pdo->prepare('UPDATE order_items SET recipe_id = ? WHERE id = ?')->execute([$recipe['id'], $orderItemId]);
                }
                MaterialRequirementService::snapshotForOrderItem(
                    $orderItemId, (int) $item['product_id'], $item['product_variant_id'], (float) $item['quantity']
                );
            }

            $jobReference = NumberGenerator::next('PRD', 'production_jobs', 'job_reference');
            $pdo->prepare(
                'INSERT INTO production_jobs (job_reference, order_item_id, product_id, quantity, status, expected_date)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$jobReference, $orderItemId, $item['product_id'], $item['quantity'], 'not_started', $order['due_date'] ?: null]);

            self::recalculate($orderId);
            if ($order['status'] === 'confirmed') {
                ReservationService::syncForOrder($orderId, $userId, 'Item added to confirmed order');
            }
            return $orderItemId;
        });
    }

    /**
     * Update an order item's quantity, price, discount or specifications.
     * The material snapshot is scaled (not re-read from the current recipe),
     * so historical recipe data stays intact.
     */
    public static function updateItem(
        int $orderId,
        int $itemId,
        float $quantity,
        float $unitPrice,
        float $lineDiscount,
        ?string $specifications,
        ?string $adjustmentReason = null,
        ?int $userId = null
    ): ?array {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than zero.');
        }
        if ($unitPrice < 0 || $lineDiscount < 0) {
            throw new \InvalidArgumentException('Price and discount cannot be negative.');
        }

        return Database::transaction(function () use ($orderId, $itemId, $quantity, $unitPrice, $lineDiscount, $specifications, $adjustmentReason, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                'SELECT oi.*, o.status AS order_status FROM order_items oi
                 JOIN orders o ON o.id = oi.order_id
                 WHERE oi.id = ? AND oi.order_id = ? FOR UPDATE'
            );
            $stmt->execute([$itemId, $orderId]);
            $item = $stmt->fetch();
            if (!$item) {
                throw new \InvalidArgumentException('Order item not found.');
            }
            if (!in_array($item['order_status'], ['pending', 'confirmed'], true)) {
                throw new \InvalidArgumentException('Items can only be edited while the order is pending or confirmed.');
            }
            self::assertItemEditable($item, true);

            $oldQuantity = (float) $item['quantity'];
            $lineTotal = max(0.0, round($quantity * $unitPrice - $lineDiscount, 2));

            $pdo->prepare(
                'UPDATE order_items
                 SET quantity = ?, final_unit_price = ?, line_discount = ?, line_total = ?,
                     price_adjustment_reason = ?, notes = ?
                 WHERE id = ?'
            )->execute([$quantity, $unitPrice, $lineDiscount, $lineTotal, $adjustmentReason, $specifications, $itemId]);

            if ($oldQuantity > 0 && abs($quantity - $oldQuantity) > 0.0001) {
                $pdo->prepare(
                    'UPDATE order_item_material_requirements
                     SET required_quantity = ROUND(required_quantity * ? / ?, 3),
                         wastage_quantity = ROUND(wastage_quantity * ? / ?, 3)
                     WHERE order_item_id = ?'
                )->execute([$quantity, $oldQuantity, $quantity, $oldQuantity, $itemId]);
            }

            $pdo->prepare('UPDATE production_jobs SET quantity = ? WHERE order_item_id = ?')
                ->execute([$quantity, $itemId]);

            self::recalculate($orderId);
            return $item['order_status'] === 'confirmed'
                ? ReservationService::syncForOrder($orderId, $userId, 'Order item quantity changed')
                : null;
        });
    }

    /** Remove an order item that has not entered production. */
    public static function removeItem(int $orderId, int $itemId, ?int $userId = null): void
    {
        Database::transaction(function () use ($orderId, $itemId, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                'SELECT oi.*, o.status AS order_status FROM order_items oi
                 JOIN orders o ON o.id = oi.order_id
                 WHERE oi.id = ? AND oi.order_id = ? FOR UPDATE'
            );
            $stmt->execute([$itemId, $orderId]);
            $item = $stmt->fetch();
            if (!$item) {
                throw new \InvalidArgumentException('Order item not found.');
            }
            if (!in_array($item['order_status'], ['pending', 'confirmed'], true)) {
                throw new \InvalidArgumentException('Items can only be removed while the order is pending or confirmed.');
            }

            $count = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ?');
            $count->execute([$orderId]);
            if ((int) $count->fetchColumn() <= 1) {
                throw new \InvalidArgumentException('An order needs at least one item. Cancel the order instead.');
            }

            self::assertItemEditable($item, true);

            // Keep reservation history: release and detach it before the item cascade.
            $pdo->prepare(
                "UPDATE stock_reservations
                 SET status = 'released', updated_at = NOW(), order_item_id = NULL, requirement_id = NULL,
                     notes = LEFT(CONCAT_WS(' · ', NULLIF(notes, ''), 'Item removed from order'), 255)
                 WHERE order_item_id = ? AND status = 'reserved'"
            )->execute([$itemId]);

            $pdo->prepare('DELETE FROM order_items WHERE id = ?')->execute([$itemId]);
            self::recalculate($orderId);
            if ($item['order_status'] === 'confirmed') {
                ReservationService::syncForOrder($orderId, $userId, 'Order item removed');
            }
        });
    }

    /**
     * Record a customer payment atomically: payment row, financial
     * transaction, allocation trigger and order paid amount.
     */
    public static function addPayment(
        int $orderId,
        float $amount,
        int $accountId,
        string $method,
        string $paidAt,
        ?string $reference,
        ?string $notes,
        string $token,
        ?int $userId
    ): int {
        if ($token === '' || strlen($token) > 64) {
            throw new \InvalidArgumentException('The payment form expired. Reload the order and try again.');
        }
        if ($reference !== null && mb_strlen($reference) > 100) {
            throw new \InvalidArgumentException('The reference number is too long.');
        }
        if ($notes !== null && mb_strlen($notes) > 255) {
            throw new \InvalidArgumentException('Payment notes are too long.');
        }

        return Database::transaction(function () use ($orderId, $amount, $accountId, $method, $paidAt, $reference, $notes, $token, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Order not found.');
            }
            if ($order['status'] === 'cancelled') {
                throw new \InvalidArgumentException('Cannot add a payment to a cancelled order.');
            }

            $balance = round((float) $order['total_amount'] - (float) $order['amount_paid'], 2);
            if ($amount <= 0) {
                throw new \InvalidArgumentException('Enter a payment amount greater than zero.');
            }
            if ($amount > $balance + 0.005) {
                throw new \InvalidArgumentException('Payment cannot exceed the remaining balance of ' . number_format($balance, 2) . '.');
            }

            $account = $pdo->prepare('SELECT id FROM financial_accounts WHERE id = ? AND is_active = 1');
            $account->execute([$accountId]);
            if (!$account->fetch()) {
                throw new \InvalidArgumentException('Choose an active account that received the payment.');
            }
            if (!in_array($method, self::PAYMENT_METHODS, true)) {
                $method = 'cash';
            }

            try {
                $pdo->prepare(
                    'INSERT INTO payments (order_id, amount, method, reference_number, submission_token, account_id, paid_at, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $orderId, round($amount, 2), $method, $reference, $token, $accountId,
                    $paidAt . ' 00:00:00', $notes, $userId,
                ]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \InvalidArgumentException('This payment was already submitted. Reload the order before adding another.');
                }
                throw $e;
            }
            $paymentId = (int) $pdo->lastInsertId();

            $txId = FinanceService::record(
                $accountId, 'customer_payment', $amount, $paidAt,
                'payment', $paymentId, 'Payment for ' . $order['order_number'], $userId
            );
            $pdo->prepare('UPDATE payments SET financial_transaction_id = ? WHERE id = ?')
                ->execute([$txId, $paymentId]);
            self::refreshPaid($orderId);

            return $paymentId;
        });
    }

    /**
     * Void/refund a payment. The payment row and its ledger row are kept,
     * marked void, and any allocations are reversed.
     */
    public static function voidPayment(int $paymentId, string $reason, ?int $userId): int
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Enter a reason for voiding the payment.');
        }

        return Database::transaction(function () use ($paymentId, $reason, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE');
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch();
            if (!$payment) {
                throw new \InvalidArgumentException('Payment not found.');
            }
            if ((int) $payment['is_void'] === 1) {
                throw new \InvalidArgumentException('That payment is already void.');
            }

            $pdo->prepare(
                'UPDATE payments SET is_void = 1, void_reason = ?, voided_at = NOW(), voided_by = ? WHERE id = ? AND is_void = 0'
            )->execute([$reason, $userId, $paymentId]);

            if ($payment['financial_transaction_id']) {
                FinanceService::void((int) $payment['financial_transaction_id'], $reason, $userId);
                AllocationService::reverseForTransaction((int) $payment['financial_transaction_id'], $userId);
            }
            self::refreshPaid((int) $payment['order_id']);

            return (int) $payment['order_id'];
        });
    }

    /**
     * Change an order's status using the allowed transitions.
     * @return array{from: string, to: string, released: int, reopened: bool}
     */
    public static function changeStatus(int $orderId, string $target, ?string $reason, ?int $userId = null): array
    {
        $reason = trim((string) $reason);

        return Database::transaction(function () use ($orderId, $target, $reason, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new \InvalidArgumentException('Order not found.');
            }

            $current = $order['status'];
            $allowed = self::TRANSITIONS[$current] ?? [];
            if (!in_array($target, $allowed, true)) {
                throw new \InvalidArgumentException(
                    'A ' . ucfirst($current) . ' order cannot be changed to ' . ucfirst($target) . '.'
                );
            }

            $isReopen = ($current === 'completed' && $target === 'confirmed')
                || ($current === 'cancelled' && $target === 'pending');
            $needsReason = $target === 'cancelled' || $isReopen;
            if ($needsReason && $reason === '') {
                throw new \InvalidArgumentException('Enter a reason for this status change.');
            }

            $released = 0;
            $reservation = null;
            if ($target === 'cancelled') {
                $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?")
                    ->execute([$reason ?: 'Cancelled by user', $orderId]);
                $released = ReservationService::releaseForOrder($orderId, $reason ?: 'Order cancelled');
            } elseif ($isReopen) {
                $pdo->prepare('UPDATE orders SET status = ?, cancelled_at = NULL, cancel_reason = NULL WHERE id = ?')
                    ->execute([$target, $orderId]);
            } else {
                $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$target, $orderId]);
            }
            if ($target === 'confirmed') {
                $reservation = ReservationService::syncForOrder($orderId, $userId, $isReopen ? 'Order reopened as confirmed' : 'Order confirmed');
            }

            return ['from' => $current, 'to' => $target, 'released' => $released, 'reopened' => $isReopen, 'reservation' => $reservation];
        });
    }

    /** Block item changes once production or issued materials exist. */
    private static function assertItemEditable(array $item, bool $allowReserved = false): void
    {
        $pdo = Database::connection();
        $job = $pdo->prepare('SELECT status FROM production_jobs WHERE order_item_id = ?');
        $job->execute([$item['id']]);
        foreach ($job->fetchAll(\PDO::FETCH_COLUMN) as $status) {
            if ($status !== 'not_started') {
                throw new \InvalidArgumentException('Production has already started for ' . $item['product_name'] . '. Its item can no longer be changed.');
            }
        }

        if (!$allowReserved) {
            $reserved = $pdo->prepare("SELECT COUNT(*) FROM stock_reservations WHERE order_item_id = ? AND status = 'reserved'");
            $reserved->execute([$item['id']]);
            if ((int) $reserved->fetchColumn() > 0) {
                throw new \InvalidArgumentException('Materials are reserved for ' . $item['product_name'] . '. Release the reservation before changing it.');
            }
        }

        $used = $pdo->prepare(
            'SELECT COALESCE(SUM(issued_quantity), 0) + COALESCE(SUM(actual_quantity), 0)
             FROM order_item_material_requirements WHERE order_item_id = ?'
        );
        $used->execute([$item['id']]);
        if ((float) $used->fetchColumn() > 0.0001) {
            throw new \InvalidArgumentException('Materials have already been issued for ' . $item['product_name'] . '. Its item can no longer be changed.');
        }

        $issues = $pdo->prepare('SELECT COUNT(*) FROM production_material_issues WHERE order_item_id = ?');
        $issues->execute([$item['id']]);
        if ((int) $issues->fetchColumn() > 0) {
            throw new \InvalidArgumentException('A material issue exists for ' . $item['product_name'] . '. Its item can no longer be changed.');
        }
    }

    /** Recalculate amount_paid from non-void payments. */
    public static function refreshPaid(int $orderId): void
    {
        Database::connection()->prepare(
            'UPDATE orders o SET o.amount_paid = (
                SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.order_id = o.id AND p.is_void = 0
             ) WHERE o.id = ?'
        )->execute([$orderId]);
    }
}

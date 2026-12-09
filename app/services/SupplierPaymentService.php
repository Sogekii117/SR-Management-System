<?php

namespace App\Services;

use App\Core\Database;

/**
 * Money paid to a supplier. Each payment creates exactly ONE
 * financial transaction of type supplier_payment and is never counted twice.
 * Receiving materials never creates money: inventory and money stay separate.
 * Payments are voided (with their ledger row) rather than deleted.
 */
class SupplierPaymentService
{
    public static function record(
        int $supplierId,
        ?int $purchaseOrderId,
        int $accountId,
        float $amount,
        string $paymentDate,
        ?string $method,
        ?string $reference,
        ?string $notes,
        string $token,
        ?int $userId
    ): int {
        if ($token === '' || strlen($token) > 64) {
            throw new \InvalidArgumentException('The payment form expired. Reload the page and try again.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter a payment amount greater than zero.');
        }

        return Database::transaction(function () use ($supplierId, $purchaseOrderId, $accountId, $amount, $paymentDate, $method, $reference, $notes, $token, $userId) {
            $pdo = Database::connection();

            $supplierStmt = $pdo->prepare('SELECT id, name FROM suppliers WHERE id = ?');
            $supplierStmt->execute([$supplierId]);
            $supplier = $supplierStmt->fetch();
            if (!$supplier) {
                throw new \InvalidArgumentException('Choose a valid supplier.');
            }
            $accountStmt = $pdo->prepare('SELECT id FROM financial_accounts WHERE id = ?');
            $accountStmt->execute([$accountId]);
            if (!$accountStmt->fetchColumn()) {
                throw new \InvalidArgumentException('Choose the account the payment came from.');
            }

            $poNumber = null;
            if ($purchaseOrderId) {
                // Lock the order so two concurrent payments cannot both pass the
                // remaining-payable check.
                $poStmt = $pdo->prepare('SELECT po_number, supplier_id FROM purchase_orders WHERE id = ? FOR UPDATE');
                $poStmt->execute([$purchaseOrderId]);
                $po = $poStmt->fetch();
                if (!$po) {
                    throw new \InvalidArgumentException('Purchase order not found.');
                }
                if ((int) $po['supplier_id'] !== $supplierId) {
                    throw new \InvalidArgumentException('The purchase order does not belong to this supplier.');
                }
                $poNumber = $po['po_number'];

                // A payment linked to a PO may not exceed the value actually
                // received for that PO (from receipt snapshots) minus what has
                // already been paid against it. General supplier payments are
                // still allowed and may produce a supplier credit balance.
                $receivedStmt = $pdo->prepare(
                    'SELECT COALESCE(SUM(COALESCE(pri.input_quantity, pri.quantity) * pri.unit_cost), 0)
                     FROM purchase_receipt_items pri
                     JOIN purchase_receipts pr ON pr.id = pri.purchase_receipt_id
                     WHERE pr.purchase_order_id = ?'
                );
                $receivedStmt->execute([$purchaseOrderId]);
                $receivedValue = round((float) $receivedStmt->fetchColumn(), 2);

                $paidStmt = $pdo->prepare(
                    'SELECT COALESCE(SUM(amount), 0) FROM supplier_payments
                     WHERE purchase_order_id = ? AND is_void = 0'
                );
                $paidStmt->execute([$purchaseOrderId]);
                $paidValue = round((float) $paidStmt->fetchColumn(), 2);

                $remaining = round($receivedValue - $paidValue, 2);
                if (round($amount, 2) > $remaining + 0.005) {
                    throw new \InvalidArgumentException(
                        'This payment exceeds the remaining payable for the purchase order ('
                        . number_format(max(0, $remaining), 2) . '). '
                        . 'Use a general supplier payment for any extra amount.'
                    );
                }
            }

            try {
                $pdo->prepare(
                    'INSERT INTO supplier_payments
                        (supplier_id, purchase_order_id, account_id, amount, payment_date, payment_method,
                         reference, notes, submission_token, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $supplierId, $purchaseOrderId ?: null, $accountId, round($amount, 2), $paymentDate,
                    $method ?: null, $reference ?: null, $notes ?: null, $token, $userId,
                ]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \InvalidArgumentException('This payment was already submitted. Reload the page before paying again.');
                }
                throw $e;
            }
            $paymentId = (int) $pdo->lastInsertId();

            $description = 'Supplier payment to ' . $supplier['name'] . ($poNumber ? ' for ' . $poNumber : '');
            $txId = FinanceService::record(
                $accountId, 'supplier_payment', $amount, $paymentDate,
                'supplier_payment', $paymentId, $description, $userId
            );
            $pdo->prepare('UPDATE supplier_payments SET financial_transaction_id = ? WHERE id = ?')->execute([$txId, $paymentId]);

            return $paymentId;
        });
    }

    /** Void a payment and its single ledger row. History is kept. */
    public static function void(int $paymentId, string $reason, ?int $userId): void
    {
        if (trim($reason) === '') {
            throw new \InvalidArgumentException('Enter a reason for voiding the payment.');
        }
        Database::transaction(function () use ($paymentId, $reason, $userId) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT * FROM supplier_payments WHERE id = ? FOR UPDATE');
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch();
            if (!$payment) {
                throw new \InvalidArgumentException('Payment not found.');
            }
            if ((int) $payment['is_void'] === 1) {
                throw new \InvalidArgumentException('This payment is already void.');
            }
            if (!empty($payment['financial_transaction_id'])) {
                FinanceService::void((int) $payment['financial_transaction_id'], $reason, $userId);
            }
            $pdo->prepare(
                'UPDATE supplier_payments
                 SET is_void = 1, void_reason = ?, voided_at = NOW(), voided_by = ?
                 WHERE id = ?'
            )->execute([$reason, $userId, $paymentId]);
        });
    }
}

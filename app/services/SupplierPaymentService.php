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
                $poStmt = $pdo->prepare('SELECT po_number, supplier_id FROM purchase_orders WHERE id = ?');
                $poStmt->execute([$purchaseOrderId]);
                $po = $poStmt->fetch();
                if (!$po) {
                    throw new \InvalidArgumentException('Purchase order not found.');
                }
                if ((int) $po['supplier_id'] !== $supplierId) {
                    throw new \InvalidArgumentException('The purchase order does not belong to this supplier.');
                }
                $poNumber = $po['po_number'];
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

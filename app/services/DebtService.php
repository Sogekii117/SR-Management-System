<?php

namespace App\Services;

use App\Core\Database;

/**
 * Debts and their payments.
 *
 * A debt payment is one debt_payments row plus exactly one linked
 * financial_transactions expense row, written in the same transaction.
 * Voiding marks the ledger row void (history is kept) and restores the
 * debt balance; the payment row is never deleted.
 */
class DebtService
{
    public static function create(array $data): int
    {
        $creditor = trim((string) ($data['creditor_name'] ?? ''));
        $amount = round((float) ($data['original_amount'] ?? 0), 2);
        $debtDate = (string) ($data['debt_date'] ?? '');
        $dueDate = trim((string) ($data['due_date'] ?? '')) ?: null;
        $purchaseOrderId = (int) ($data['purchase_order_id'] ?? 0) ?: null;
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;

        if ($creditor === '') {
            throw new \InvalidArgumentException('Creditor is required.');
        }
        if (mb_strlen($creditor) > 150) {
            throw new \InvalidArgumentException('Creditor must be at most 150 characters.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter an original amount greater than zero.');
        }
        if (!self::validDate($debtDate)) {
            throw new \InvalidArgumentException('Enter a valid debt date.');
        }
        if ($dueDate !== null && !self::validDate($dueDate)) {
            throw new \InvalidArgumentException('Enter a valid due date.');
        }

        $pdo = Database::connection();
        if ($purchaseOrderId !== null) {
            $po = $pdo->prepare('SELECT id FROM purchase_orders WHERE id = ?');
            $po->execute([$purchaseOrderId]);
            if (!$po->fetch()) {
                throw new \InvalidArgumentException('The selected purchase order does not exist.');
            }
        }

        $pdo->prepare(
            'INSERT INTO debts (creditor_name, original_amount, outstanding_balance, debt_date, due_date, status, purchase_order_id, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$creditor, $amount, $amount, $debtDate, $dueDate, 'active', $purchaseOrderId, $notes]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Record one debt payment and its single ledger expense atomically.
     *
     * @return array{payment_id: int, transaction_id: int, balance: float, status: string}
     */
    public static function addPayment(
        int $debtId,
        float $amount,
        int $accountId,
        string $paidAt,
        ?string $notes,
        ?int $userId,
        ?string $submissionToken = null
    ): array {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter a payment amount greater than zero.');
        }
        if (!self::validDate($paidAt)) {
            throw new \InvalidArgumentException('Enter a valid payment date.');
        }

        return Database::transaction(function () use ($debtId, $amount, $accountId, $paidAt, $notes, $userId, $submissionToken): array {
            $pdo = Database::connection();

            $stmt = $pdo->prepare('SELECT * FROM debts WHERE id = ? FOR UPDATE');
            $stmt->execute([$debtId]);
            $debt = $stmt->fetch();
            if (!$debt) {
                throw new \InvalidArgumentException('Debt not found.');
            }
            if (in_array($debt['status'], ['paid', 'cancelled'], true)) {
                throw new \InvalidArgumentException('This debt is closed.');
            }

            $account = $pdo->prepare('SELECT id FROM financial_accounts WHERE id = ? AND is_active = 1');
            $account->execute([$accountId]);
            if (!$account->fetch()) {
                throw new \InvalidArgumentException('Choose an active account the payment came from.');
            }
            if ($amount > (float) $debt['outstanding_balance'] + 0.005) {
                throw new \InvalidArgumentException('Payment cannot exceed the outstanding balance.');
            }

            $pdo->prepare(
                'INSERT INTO debt_payments (debt_id, amount, account_id, paid_at, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$debtId, $amount, $accountId, $paidAt, $notes, $userId]);
            $paymentId = (int) $pdo->lastInsertId();

            $txId = FinanceService::record(
                $accountId, 'debt_payment', $amount, $paidAt,
                'debt_payment', $paymentId, 'Debt payment to ' . $debt['creditor_name'], $userId,
                null, $submissionToken
            );
            $pdo->prepare('UPDATE debt_payments SET financial_transaction_id = ? WHERE id = ?')->execute([$txId, $paymentId]);

            $newBalance = max(0.0, round((float) $debt['outstanding_balance'] - $amount, 2));
            $status = $newBalance <= 0
                ? 'paid'
                : (($debt['status'] === 'overdue' || (!empty($debt['due_date']) && $debt['due_date'] < today())) ? 'overdue' : 'active');
            $pdo->prepare('UPDATE debts SET outstanding_balance = ?, status = ? WHERE id = ?')
                ->execute([$newBalance, $status, $debtId]);

            return ['payment_id' => $paymentId, 'transaction_id' => $txId, 'balance' => $newBalance, 'status' => $status];
        });
    }

    /**
     * Void a debt payment through the existing ledger void workflow.
     * The payment row is kept; its financial transaction is marked void.
     */
    public static function voidPayment(int $paymentId, string $reason, ?int $userId): int
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Enter a reason for voiding the payment.');
        }

        return Database::transaction(function () use ($paymentId, $reason, $userId): int {
            $pdo = Database::connection();

            $stmt = $pdo->prepare('SELECT * FROM debt_payments WHERE id = ? FOR UPDATE');
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch();
            if (!$payment) {
                throw new \InvalidArgumentException('Payment not found.');
            }
            if (empty($payment['financial_transaction_id'])) {
                throw new \InvalidArgumentException('This payment has no ledger entry to void. Correct it from its source record instead.');
            }

            $txStmt = $pdo->prepare('SELECT * FROM financial_transactions WHERE id = ? FOR UPDATE');
            $txStmt->execute([(int) $payment['financial_transaction_id']]);
            $tx = $txStmt->fetch();
            if (!$tx) {
                throw new \InvalidArgumentException('The linked ledger entry was not found.');
            }
            if ((int) $tx['is_void'] === 1) {
                throw new \InvalidArgumentException('This payment was already voided.');
            }

            $debtStmt = $pdo->prepare('SELECT * FROM debts WHERE id = ? FOR UPDATE');
            $debtStmt->execute([(int) $payment['debt_id']]);
            $debt = $debtStmt->fetch();
            if (!$debt) {
                throw new \InvalidArgumentException('Debt not found.');
            }

            FinanceService::void((int) $payment['financial_transaction_id'], $reason, $userId);
            AllocationService::reverseForTransaction((int) $payment['financial_transaction_id'], $userId);

            $newBalance = min(
                (float) $debt['original_amount'],
                round((float) $debt['outstanding_balance'] + (float) $payment['amount'], 2)
            );
            $status = $debt['status'] === 'cancelled'
                ? 'cancelled'
                : ($newBalance <= 0 ? 'paid' : ((!empty($debt['due_date']) && $debt['due_date'] < today()) ? 'overdue' : 'active'));
            $pdo->prepare('UPDATE debts SET outstanding_balance = ?, status = ? WHERE id = ?')
                ->execute([$newBalance, $status, (int) $debt['id']]);

            return (int) $debt['id'];
        });
    }

    public static function cancel(int $debtId): bool
    {
        return Database::transaction(function () use ($debtId): bool {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('SELECT status FROM debts WHERE id = ? FOR UPDATE');
            $stmt->execute([$debtId]);
            $status = $stmt->fetchColumn();
            if ($status === false || $status === 'cancelled') {
                return false;
            }
            $pdo->prepare("UPDATE debts SET status = 'cancelled' WHERE id = ?")->execute([$debtId]);
            return true;
        });
    }

    private static function validDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return false;
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}

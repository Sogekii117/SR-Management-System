<?php

namespace App\Services;

use App\Core\Database;

/**
 * Money ledger. Every cash movement is a financial_transactions row.
 * Account transfers are two rows (out/in) sharing a transfer_group_id and
 * are never counted as income or expense.
 */
class FinanceService
{
    public const INFLOW_TYPES = [
        'income', 'customer_payment', 'transfer_in', 'owner_contribution', 'adjustment',
    ];

    public static function record(
        int $accountId,
        string $type,
        float $amount,
        string $date,
        ?string $referenceType = null,
        int|string|null $referenceId = null,
        ?string $description = null,
        ?int $userId = null,
        ?string $transferGroupId = null,
        ?string $submissionToken = null
    ): int {
        $stmt = Database::connection()->prepare(
            'INSERT INTO financial_transactions
                (account_id, transaction_type, amount, reference_type, reference_id,
                 transfer_group_id, description, transaction_date, created_by, submission_token)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $accountId, $type, round($amount, 2), $referenceType,
            $referenceId !== null ? (int) $referenceId : null,
            $transferGroupId, $description, $date, $userId, $submissionToken,
        ]);
        $id = (int) Database::connection()->lastInsertId();

        // Only genuine business income triggers allocation. Transfers, owner
        // contributions/withdrawals, debt payments and expenses never do.
        if (AllocationService::isEligible($type)) {
            AllocationService::processForTransaction($id, $userId);
        }

        return $id;
    }

    /** Ledger effect of one transaction on its account balance. */
    public static function signedAmount(string $type, float $amount): float
    {
        return in_array($type, self::INFLOW_TYPES, true) ? $amount : -$amount;
    }

    /** Current balance = opening balance + signed ledger sum (voids excluded). */
    public static function balance(int $accountId): float
    {
        $inflow = implode(',', array_map(fn ($t) => "'" . $t . "'", self::INFLOW_TYPES));
        $stmt = Database::connection()->prepare(
            "SELECT
                (SELECT opening_balance FROM financial_accounts WHERE id = :id) +
                COALESCE(SUM(CASE WHEN transaction_type IN ({$inflow}) THEN amount ELSE -amount END), 0)
             FROM financial_transactions
             WHERE account_id = :id2 AND is_void = 0"
        );
        $stmt->execute(['id' => $accountId, 'id2' => $accountId]);
        return (float) $stmt->fetchColumn();
    }

    /**
     * Move money between accounts. Does not affect income/expense totals.
     */
    public static function transfer(
        int $fromAccountId,
        int $toAccountId,
        float $amount,
        string $date,
        ?string $notes,
        ?int $userId,
        ?string $submissionToken = null
    ): string {
        if ($fromAccountId === $toAccountId) {
            throw new \InvalidArgumentException('Choose two different accounts.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Transfer amount must be greater than zero.');
        }

        return Database::transaction(function () use ($fromAccountId, $toAccountId, $amount, $date, $notes, $userId, $submissionToken) {
            $groupId = 'TRF-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

            $pdo = Database::connection();
            $accountCheck = $pdo->prepare('SELECT COUNT(*) FROM financial_accounts WHERE id IN (?, ?)');
            $accountCheck->execute([$fromAccountId, $toAccountId]);
            if ((int) $accountCheck->fetchColumn() < 2) {
                throw new \InvalidArgumentException('Choose two valid accounts.');
            }

            $pdo->prepare(
                'INSERT INTO account_transfers
                    (transfer_group_id, submission_token, from_account_id, to_account_id, amount, transfer_date, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$groupId, $submissionToken, $fromAccountId, $toAccountId, $amount, $date, $notes, $userId]);

            self::record($fromAccountId, 'transfer_out', $amount, $date, 'account_transfer', null,
                $notes ?: 'Transfer out', $userId, $groupId);
            self::record($toAccountId, 'transfer_in', $amount, $date, 'account_transfer', null,
                $notes ?: 'Transfer in', $userId, $groupId);

            return $groupId;
        });
    }

    public static function void(int $transactionId, string $reason, ?int $userId): void
    {
        Database::connection()->prepare(
            'UPDATE financial_transactions
             SET is_void = 1, void_reason = ?, voided_by = ?, voided_at = NOW()
             WHERE id = ? AND is_void = 0'
        )->execute([$reason, $userId, $transactionId]);
    }
}

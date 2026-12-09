<?php

namespace App\Services;

use App\Core\Database;

/**
 * Owner capital movements.
 *
 * Contributions, withdrawals and profit distributions are stored in their own
 * tables and, when an account is chosen, create exactly one ledger entry of a
 * distinct transaction type. They are never business income/expense for money
 * allocation, so the allocation engine ignores them.
 */
class OwnerFinanceService
{
    private const KINDS = [
        'contribution' => ['tx' => 'owner_contribution', 'table' => 'capital_contributions', 'date' => 'contribution_date', 'label' => 'Capital contribution'],
        'withdrawal'   => ['tx' => 'owner_withdrawal', 'table' => 'owner_withdrawals', 'date' => 'withdrawal_date', 'label' => 'Owner withdrawal'],
        'distribution' => ['tx' => 'profit_distribution', 'table' => 'profit_distributions', 'date' => 'distribution_date', 'label' => 'Profit distribution'],
    ];

    /**
     * @return array{record_id: int, transaction_id: ?int, label: string}
     */
    public static function recordMovement(string $kind, array $data, ?int $userId): array
    {
        if (!isset(self::KINDS[$kind])) {
            throw new \InvalidArgumentException('Unknown owner movement type.');
        }
        $meta = self::KINDS[$kind];

        $ownerId = (int) ($data['owner_id'] ?? 0);
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $accountId = (int) ($data['account_id'] ?? 0);
        $date = trim((string) ($data['entry_date'] ?? '')) ?: today();
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;
        $token = trim((string) ($data['submission_token'] ?? '')) ?: null;
        $periodLabel = trim((string) ($data['period_label'] ?? '')) ?: null;

        if ($ownerId <= 0) {
            throw new \InvalidArgumentException('Choose an owner.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter an amount greater than zero.');
        }
        if ($amount > 999999999999.99) {
            throw new \InvalidArgumentException('Amount is too large.');
        }
        if (!self::validDate($date)) {
            throw new \InvalidArgumentException('Enter a valid date.');
        }
        if ($notes !== null && mb_strlen($notes) > 255) {
            throw new \InvalidArgumentException('Notes must be at most 255 characters.');
        }

        return Database::transaction(function () use ($meta, $kind, $ownerId, $amount, $accountId, $date, $notes, $token, $periodLabel, $userId): array {
            $pdo = Database::connection();

            $ownerStmt = $pdo->prepare('SELECT * FROM owners WHERE id = ? FOR UPDATE');
            $ownerStmt->execute([$ownerId]);
            $owner = $ownerStmt->fetch();
            if (!$owner) {
                throw new \InvalidArgumentException('Owner not found.');
            }
            if ($accountId > 0) {
                $account = $pdo->prepare('SELECT id FROM financial_accounts WHERE id = ? AND is_active = 1');
                $account->execute([$accountId]);
                if (!$account->fetch()) {
                    throw new \InvalidArgumentException('Choose an active account, or leave it blank to record without a ledger entry.');
                }
            }

            $columns = ['owner_id', 'amount', $meta['date'], 'account_id', 'notes'];
            $values = [$ownerId, $amount, $date, $accountId ?: null, $notes];
            if ($meta['table'] === 'profit_distributions') {
                $columns[] = 'period_label';
                $values[] = $periodLabel;
            }
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $pdo->prepare("INSERT INTO {$meta['table']} (" . implode(', ', $columns) . ") VALUES ({$placeholders})")
                ->execute($values);
            $recordId = (int) $pdo->lastInsertId();

            $txId = null;
            if ($accountId > 0) {
                $txId = FinanceService::record(
                    $accountId, $meta['tx'], $amount, $date, $meta['table'], $recordId,
                    $meta['label'] . ' · ' . $owner['name'], $userId, null, $token
                );
                $pdo->prepare("UPDATE {$meta['table']} SET financial_transaction_id = ? WHERE id = ?")
                    ->execute([$txId, $recordId]);
            }

            return ['record_id' => $recordId, 'transaction_id' => $txId, 'label' => $meta['label']];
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

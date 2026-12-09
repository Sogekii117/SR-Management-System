<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;

/**
 * Money allocation engine.
 *
 * Eligible incoming business money (customer payments and income) is
 * automatically split into designated funds according to configurable rules.
 * Allocation is an internal designation only - it never changes an actual
 * financial account balance.
 *
 * Documented allocation base for an eligible amount A:
 *   base = A - operating reserve
 * where reserve = allocation_reserve_amount + A * allocation_reserve_percent / 100
 * (both configurable, default 0). Rules then allocate from that base in
 * priority order and can never allocate more than the base.
 *
 * Existing business obligations are represented by the owner's rules
 * (e.g. Materials, Debt Payments, target-based Savings). The engine does not
 * invent obligation amounts. If owners need a buffer for outstanding
 * obligations they configure the reserve or a target-based rule.
 */
class AllocationService
{
    public const ELIGIBLE_TYPES = ['customer_payment', 'income'];
    public const METHODS = ['percentage', 'fixed', 'target'];

    public static function isEligible(string $transactionType): bool
    {
        return in_array($transactionType, self::ELIGIBLE_TYPES, true);
    }

    public static function reserveFor(float $amount): float
    {
        $percent = (float) (Setting::get('allocation_reserve_percent', '0') ?? 0);
        $fixed = (float) (Setting::get('allocation_reserve_amount', '0') ?? 0);
        return min($amount, max(0.0, round($fixed + $amount * $percent / 100, 2)));
    }

    /**
     * Run the rules for one newly recorded eligible financial transaction.
     * Safe to call twice: a transaction is never allocated twice.
     *
     * @return array{processed: bool, base: float, allocated: float, remaining: float}
     */
    public static function processForTransaction(int $transactionId, ?int $userId = null): array
    {
        return Database::transaction(function () use ($transactionId, $userId): array {
            $pdo = Database::connection();
            $empty = ['processed' => false, 'base' => 0.0, 'allocated' => 0.0, 'remaining' => 0.0];

            // Lock the receipt row so two concurrent calls cannot allocate it twice.
            $txStmt = $pdo->prepare(
                'SELECT id, amount, transaction_date, transaction_type, is_void
                 FROM financial_transactions WHERE id = ? FOR UPDATE'
            );
            $txStmt->execute([$transactionId]);
            $tx = $txStmt->fetch();
            if (!$tx || (int) $tx['is_void'] === 1 || !self::isEligible($tx['transaction_type'])) {
                return $empty;
            }

            $existing = $pdo->prepare(
                "SELECT COUNT(*) FROM allocation_records
                 WHERE financial_transaction_id = ? AND record_type = 'auto'"
            );
            $existing->execute([$transactionId]);
            if ((int) $existing->fetchColumn() > 0) {
                return $empty;
            }

            $amount = round((float) $tx['amount'], 2);
            $date = (string) $tx['transaction_date'];
            $base = max(0.0, round($amount - self::reserveFor($amount), 2));
            $remaining = $base;
            $allocated = 0.0;

            $rules = $pdo->query(
                'SELECT r.* FROM allocation_rules r
                 JOIN allocation_categories ac ON ac.id = r.allocation_category_id
                 WHERE r.is_active = 1 AND ac.is_active = 1
                 ORDER BY r.priority ASC, r.id ASC'
            )->fetchAll();

            $insert = $pdo->prepare(
                'INSERT INTO allocation_records
                    (allocation_category_id, amount, direction, record_type, status, financial_transaction_id,
                     allocation_rule_id, allocation_date, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($rules as $rule) {
                $categoryId = (int) $rule['allocation_category_id'];
                $method = (string) $rule['method'];

                $requested = match ($method) {
                    'percentage' => $base * ((float) $rule['value_amount'] / 100),
                    'fixed'      => (float) $rule['value_amount'],
                    'target'     => max(0.0, (float) ($rule['target_balance'] ?? 0) - self::fundBalance($categoryId)),
                    default      => 0.0,
                };
                if ($rule['max_allocation'] !== null) {
                    $requested = min($requested, (float) $rule['max_allocation']);
                }
                $requested = round(max(0.0, $requested), 2);
                if ($requested <= 0) {
                    continue;
                }

                $give = round(min($requested, max(0.0, $remaining)), 2);
                if ($give <= 0.001) {
                    $status = 'skipped';
                    $give = 0.0;
                } elseif ($give + 0.001 < $requested) {
                    $status = 'partial';
                } else {
                    $status = 'applied';
                }

                $note = self::ruleDescription($rule) . ' - ' . $status;
                $insert->execute([
                    $categoryId, $give, 'in', 'auto', $status, $transactionId,
                    $rule['id'], $date, $note, $userId,
                ]);

                $allocated += $give;
                $remaining = round($remaining - $give, 2);
            }

            return [
                'processed' => true,
                'base' => $base,
                'allocated' => round($allocated, 2),
                'remaining' => max(0.0, $remaining),
            ];
        });
    }

    /** Remaining designated balance for one fund. */
    public static function fundBalance(int $categoryId): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN direction = 'in' AND status IN ('applied','partial') THEN amount ELSE 0 END), 0)
              - COALESCE(SUM(CASE WHEN direction = 'out' AND record_type IN ('spend','reassignment') THEN amount ELSE 0 END), 0)
             FROM allocation_records WHERE allocation_category_id = ?"
        );
        $stmt->execute([$categoryId]);
        return (float) $stmt->fetchColumn();
    }

    /** @return array{allocated: float, used: float, remaining: float} */
    public static function fundSummary(int $categoryId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN direction = 'in' AND status IN ('applied','partial') THEN amount ELSE 0 END), 0) AS allocated,
                COALESCE(SUM(CASE WHEN direction = 'out' AND record_type = 'spend' THEN amount ELSE 0 END), 0) AS used,
                COALESCE(SUM(CASE WHEN direction = 'out' AND record_type = 'reassignment' THEN amount ELSE 0 END), 0) AS reassigned_out
             FROM allocation_records WHERE allocation_category_id = ?"
        );
        $stmt->execute([$categoryId]);
        $row = $stmt->fetch();
        $allocated = (float) $row['allocated'];
        $used = (float) $row['used'];
        $reassignedOut = (float) $row['reassigned_out'];
        return ['allocated' => $allocated, 'used' => $used, 'remaining' => $allocated - $used - $reassignedOut];
    }

    /** @return array<int, array> categories with summary and rule description */
    public static function fundSummaries(): array
    {
        $pdo = Database::connection();
        $categories = $pdo->query('SELECT * FROM allocation_categories ORDER BY name')->fetchAll();
        $rules = $pdo->query('SELECT * FROM allocation_rules ORDER BY priority, id')->fetchAll();
        $rulesByCategory = [];
        foreach ($rules as $rule) {
            $rulesByCategory[(int) $rule['allocation_category_id']][] = $rule;
        }
        foreach ($categories as &$category) {
            $summary = self::fundSummary((int) $category['id']);
            $category['allocated'] = $summary['allocated'];
            $category['used'] = $summary['used'];
            $category['remaining'] = $summary['remaining'];
            $category['rules'] = $rulesByCategory[(int) $category['id']] ?? [];
        }
        unset($category);
        return $categories;
    }

    public static function totalDesignated(): float
    {
        $row = Database::connection()->query(
            "SELECT
                COALESCE(SUM(CASE WHEN direction = 'in' AND status IN ('applied','partial') THEN amount ELSE 0 END), 0)
              - COALESCE(SUM(CASE WHEN direction = 'out' AND record_type IN ('spend','reassignment') THEN amount ELSE 0 END), 0)
             FROM allocation_records"
        )->fetchColumn();
        return (float) $row;
    }

    public static function totalUsed(): float
    {
        return (float) Database::connection()->query(
            "SELECT COALESCE(SUM(amount), 0) FROM allocation_records WHERE direction = 'out' AND record_type = 'spend'"
        )->fetchColumn();
    }

    public static function eligibleInflowTotal(): float
    {
        return (float) Database::connection()->query(
            "SELECT COALESCE(SUM(amount), 0) FROM financial_transactions
             WHERE is_void = 0 AND transaction_type IN ('customer_payment','income')"
        )->fetchColumn();
    }

    /** Money received that has not been designated to a fund yet. */
    public static function unallocated(): float
    {
        $pdo = Database::connection();
        $activeIn = (float) $pdo->query(
            "SELECT COALESCE(SUM(amount), 0) FROM allocation_records
             WHERE direction = 'in' AND status IN ('applied','partial')"
        )->fetchColumn();
        $reassignedOut = (float) $pdo->query(
            "SELECT COALESCE(SUM(amount), 0) FROM allocation_records
             WHERE direction = 'out' AND record_type = 'reassignment'"
        )->fetchColumn();
        return max(0.0, round(self::eligibleInflowTotal() - $activeIn + $reassignedOut, 2));
    }

    /** @return array{eligible_inflow: float, designated: float, used: float, unallocated: float} */
    public static function overview(): array
    {
        return [
            'eligible_inflow' => self::eligibleInflowTotal(),
            'designated'      => self::totalDesignated(),
            'used'            => self::totalUsed(),
            'unallocated'     => self::unallocated(),
        ];
    }

    public static function manualAllocate(
        int $categoryId,
        float $amount,
        string $date,
        ?int $userId,
        ?string $notes,
        ?string $submissionToken = null
    ): int {
        return Database::transaction(function () use ($categoryId, $amount, $date, $userId, $notes, $submissionToken): int {
            $pdo = Database::connection();
            $cat = $pdo->prepare('SELECT id FROM allocation_categories WHERE id = ? AND is_active = 1 FOR UPDATE');
            $cat->execute([$categoryId]);
            if (!$cat->fetch()) {
                throw new \InvalidArgumentException('Choose a valid, active fund.');
            }
            if ($amount <= 0) {
                throw new \InvalidArgumentException('Enter an amount greater than zero.');
            }
            $available = self::unallocated();
            if ($amount > $available + 0.001) {
                throw new \InvalidArgumentException('Only ' . money($available) . ' is unallocated.');
            }
            $pdo->prepare(
                "INSERT INTO allocation_records
                    (allocation_category_id, amount, direction, record_type, status, allocation_date, notes, created_by, submission_token)
                 VALUES (?, ?, 'in', 'manual', 'applied', ?, ?, ?, ?)"
            )->execute([$categoryId, round($amount, 2), $date, $notes, $userId, $submissionToken]);
            return (int) $pdo->lastInsertId();
        });
    }

    public static function reassign(
        int $fromCategoryId,
        int $toCategoryId,
        float $amount,
        string $date,
        ?int $userId,
        ?string $notes,
        ?string $submissionToken = null
    ): void {
        if ($fromCategoryId === $toCategoryId) {
            throw new \InvalidArgumentException('Choose two different funds.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter an amount greater than zero.');
        }

        Database::transaction(function () use ($fromCategoryId, $toCategoryId, $amount, $date, $userId, $notes, $submissionToken) {
            $pdo = Database::connection();
            $ids = [$fromCategoryId, $toCategoryId];
            sort($ids);
            $check = $pdo->prepare('SELECT id FROM allocation_categories WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $check->execute($ids);
            if (count($check->fetchAll(\PDO::FETCH_COLUMN)) < 2) {
                throw new \InvalidArgumentException('Choose two valid funds.');
            }
            if ($amount > self::fundBalance($fromCategoryId) + 0.001) {
                throw new \InvalidArgumentException('The source fund does not have enough remaining balance.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO allocation_records
                    (allocation_category_id, amount, direction, record_type, status, allocation_date, notes, created_by, submission_token)
                 VALUES (?, ?, ?, 'reassignment', 'applied', ?, ?, ?, ?)"
            );
            $stmt->execute([$fromCategoryId, round($amount, 2), 'out', $date, $notes ?: 'Reassigned out', $userId, $submissionToken]);
            $stmt->execute([$toCategoryId, round($amount, 2), 'in', $date, $notes ?: 'Reassigned in', $userId, null]);
        });
    }

    /** Spend real money from a fund: records an expense and reduces the fund. */
    public static function spend(
        int $categoryId,
        float $amount,
        int $accountId,
        string $date,
        ?string $description,
        ?int $userId,
        ?string $submissionToken = null
    ): int {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter an amount greater than zero.');
        }

        return Database::transaction(function () use ($categoryId, $amount, $accountId, $date, $description, $userId, $submissionToken) {
            $pdo = Database::connection();
            $cat = $pdo->prepare('SELECT name FROM allocation_categories WHERE id = ? FOR UPDATE');
            $cat->execute([$categoryId]);
            $categoryName = $cat->fetchColumn();
            if ($categoryName === false) {
                throw new \InvalidArgumentException('Choose a valid fund.');
            }
            if ($amount > self::fundBalance($categoryId) + 0.001) {
                throw new \InvalidArgumentException('The fund does not have enough remaining balance.');
            }

            $txId = FinanceService::record(
                $accountId, 'expense', $amount, $date, 'allocation_spend', null,
                'Spent from ' . $categoryName . ' fund' . ($description ? ': ' . $description : ''), $userId,
                null, $submissionToken
            );
            $pdo->prepare(
                "INSERT INTO allocation_records
                    (allocation_category_id, amount, direction, record_type, status, financial_transaction_id, allocation_date, notes, created_by, submission_token)
                 VALUES (?, ?, 'out', 'spend', 'applied', ?, ?, ?, ?, ?)"
            )->execute([$categoryId, round($amount, 2), $txId, $date, $description ?: 'Fund spending', $userId, $submissionToken]);
            return $txId;
        });
    }

    /**
     * Reverse the allocations of a voided financial transaction.
     * Original records are kept and marked 'reversed'; offsetting reversal
     * records preserve the audit trail.
     */
    public static function reverseForTransaction(int $transactionId, ?int $userId): int
    {
        return Database::transaction(function () use ($transactionId, $userId): int {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                "SELECT * FROM allocation_records
                 WHERE financial_transaction_id = ? AND direction = 'in' AND status IN ('applied','partial')
                   AND record_type IN ('auto','manual')
                 ORDER BY id FOR UPDATE"
            );
            $stmt->execute([$transactionId]);
            $records = $stmt->fetchAll();

            $insert = $pdo->prepare(
                "INSERT INTO allocation_records
                    (allocation_category_id, amount, direction, record_type, status, financial_transaction_id,
                     reverses_id, allocation_date, notes, created_by)
                 VALUES (?, ?, 'out', 'reversal', 'applied', ?, ?, ?, ?, ?)"
            );
            $mark = $pdo->prepare("UPDATE allocation_records SET status = 'reversed' WHERE id = ?");

            foreach ($records as $record) {
                $insert->execute([
                    $record['allocation_category_id'], $record['amount'], $transactionId, $record['id'],
                    $record['allocation_date'], 'Reversal of allocation #' . $record['id'], $userId,
                ]);
                $mark->execute([$record['id']]);
            }
            return count($records);
        });
    }

    /** How many rules can currently run (rule and fund both active). */
    public static function activeRuleCount(): int
    {
        return (int) Database::connection()->query(
            'SELECT COUNT(*) FROM allocation_rules r
             JOIN allocation_categories ac ON ac.id = r.allocation_category_id
             WHERE r.is_active = 1 AND ac.is_active = 1'
        )->fetchColumn();
    }

    /** @return array<int, array> rules joined with their fund name, ordered by priority */
    public static function rulesWithCategory(): array
    {
        return Database::connection()->query(
            'SELECT r.*, ac.name AS category_name, ac.is_active AS category_active
             FROM allocation_rules r
             JOIN allocation_categories ac ON ac.id = r.allocation_category_id
             ORDER BY r.priority ASC, r.id ASC'
        )->fetchAll();
    }

    /** @return array<int, array> */
    public static function activeCategories(): array
    {
        return Database::connection()->query(
            'SELECT * FROM allocation_categories WHERE is_active = 1 ORDER BY name'
        )->fetchAll();
    }

    /**
     * Allocation history with the source transaction, fund and rule applied.
     *
     * @return array<int, array>
     */
    public static function history(int $limit = 100): array
    {
        $limit = max(1, $limit);
        return Database::connection()->query(
            "SELECT ar.*, ac.name AS category_name,
                    r.method AS rule_method, r.value_amount AS rule_value, r.target_balance AS rule_target,
                    ft.description AS tx_description, ft.transaction_type AS tx_type, ft.is_void AS tx_void,
                    u.name AS user_name
             FROM allocation_records ar
             JOIN allocation_categories ac ON ac.id = ar.allocation_category_id
             LEFT JOIN allocation_rules r ON r.id = ar.allocation_rule_id
             LEFT JOIN financial_transactions ft ON ft.id = ar.financial_transaction_id
             LEFT JOIN users u ON u.id = ar.created_by
             ORDER BY ar.allocation_date DESC, ar.id DESC
             LIMIT {$limit}"
        )->fetchAll();
    }

    /** Eligible money received, with how much each receipt has been allocated. */
    public static function recentEligibleTransactions(int $limit = 15): array
    {
        $limit = max(1, $limit);
        $rows = Database::connection()->query(
            "SELECT ft.*, fa.name AS account_name,
                    COALESCE((SELECT SUM(ar.amount) FROM allocation_records ar
                              WHERE ar.financial_transaction_id = ft.id
                                AND ar.direction = 'in' AND ar.status IN ('applied','partial')), 0) AS allocated
             FROM financial_transactions ft
             JOIN financial_accounts fa ON fa.id = ft.account_id
             WHERE ft.is_void = 0 AND ft.transaction_type IN ('customer_payment','income')
             ORDER BY ft.transaction_date DESC, ft.id DESC
             LIMIT {$limit}"
        )->fetchAll();
        foreach ($rows as &$row) {
            $row['base'] = max(0.0, round((float) $row['amount'] - self::reserveFor((float) $row['amount']), 2));
        }
        unset($row);
        return $rows;
    }

    /** Full designation ledger for one fund. */
    public static function fundLedger(int $categoryId, int $limit = 200): array
    {
        $limit = max(1, $limit);
        $stmt = Database::connection()->prepare(
            "SELECT ar.*, r.method AS rule_method, r.value_amount AS rule_value, r.target_balance AS rule_target,
                    ft.description AS tx_description, ft.transaction_type AS tx_type, ft.is_void AS tx_void,
                    fa.name AS account_name, u.name AS user_name
             FROM allocation_records ar
             LEFT JOIN allocation_rules r ON r.id = ar.allocation_rule_id
             LEFT JOIN financial_transactions ft ON ft.id = ar.financial_transaction_id
             LEFT JOIN financial_accounts fa ON fa.id = ft.account_id
             LEFT JOIN users u ON u.id = ar.created_by
             WHERE ar.allocation_category_id = ?
             ORDER BY ar.allocation_date DESC, ar.id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([$categoryId]);
        return $stmt->fetchAll();
    }

    /** All designation records produced by one financial transaction. */
    public static function transactionRecords(int $transactionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ar.*, ac.name AS category_name, r.method AS rule_method, r.value_amount AS rule_value,
                    r.target_balance AS rule_target
             FROM allocation_records ar
             JOIN allocation_categories ac ON ac.id = ar.allocation_category_id
             LEFT JOIN allocation_rules r ON r.id = ar.allocation_rule_id
             WHERE ar.financial_transaction_id = ?
             ORDER BY ar.id ASC'
        );
        $stmt->execute([$transactionId]);
        return $stmt->fetchAll();
    }

    public static function category(int $categoryId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM allocation_categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        return $stmt->fetch() ?: null;
    }

    public static function ruleDescription(?array $rule): string
    {
        if (!$rule) {
            return 'Manual';
        }
        return match ($rule['method']) {
            'percentage' => (rtrim(rtrim(number_format((float) $rule['value_amount'], 2), '0'), '.') . '% of base'),
            'fixed'      => money($rule['value_amount']) . ' fixed',
            'target'     => 'up to target ' . money($rule['target_balance']),
            default      => (string) $rule['method'],
        };
    }
}

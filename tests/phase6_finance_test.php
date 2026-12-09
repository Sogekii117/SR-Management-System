<?php
/**
 * Phase 6 finance integration test.
 *
 * Runs against the configured database and removes only the rows it creates.
 * Usage: C:\xampp\php\php.exe tests\phase6_finance_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Services\AllocationService;
use App\Services\FinanceService;

$pdo = Database::connection();
$marker = '__PHASE6_TEST_' . date('YmdHis') . '_' . bin2hex(random_bytes(3));
$startIds = [];
foreach (['financial_transactions', 'account_transfers', 'allocation_records'] as $table) {
    $startIds[$table] = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM {$table}")->fetchColumn();
}

$passed = 0;
$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "  ok - {$message}\n";
};

$accounts = $pdo->query('SELECT id FROM financial_accounts WHERE is_active = 1 ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
$account = (int) ($accounts[0] ?? 0);
$account2 = (int) ($accounts[1] ?? 0);
$userId = (int) $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: null;
$balance = static fn (int $id): float => FinanceService::balance($id);
$autoCount = static function (int $txId) use ($pdo): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM allocation_records WHERE financial_transaction_id = ? AND record_type = 'auto'");
    $stmt->execute([$txId]);
    return (int) $stmt->fetchColumn();
};

try {
    echo "Phase 6 finance test\n";
    $check($account > 0 && $account2 > 0 && $account !== $account2, 'two active accounts are available for testing');

    $accountBefore = $balance($account);
    $account2Before = $balance($account2);

    // ---- Ledger balance and duplicate submission -------------------------
    $incomeToken = $marker . '_income';
    $incomeTx = FinanceService::record($account, 'income', 123.45, today(), 'manual', null, $marker . ' income', $userId, null, $incomeToken);
    $check(abs(($balance($account) - $accountBefore) - 123.45) < 0.01, 'account balance is derived from the posted ledger entry');

    $duplicateBlocked = false;
    try {
        FinanceService::record($account, 'income', 123.45, today(), 'manual', null, $marker . ' duplicate', $userId, null, $incomeToken);
    } catch (PDOException $e) {
        $duplicateBlocked = $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
    $check($duplicateBlocked, 'a repeated submission token is rejected by the ledger');

    // ---- Transfer pairing ------------------------------------------------
    $accountBeforeTransfer = $balance($account);
    $account2BeforeTransfer = $balance($account2);
    $transferToken = $marker . '_transfer';
    $group = FinanceService::transfer($account, $account2, 50.00, today(), $marker . ' transfer', $userId, $transferToken);
    $stmt = $pdo->prepare('SELECT * FROM financial_transactions WHERE transfer_group_id = ? ORDER BY id');
    $stmt->execute([$group]);
    $transferRows = $stmt->fetchAll();
    $types = array_column($transferRows, 'transaction_type');
    sort($types);
    $check(count($transferRows) === 2 && $types === ['transfer_in', 'transfer_out'], 'a transfer creates exactly one outgoing and one incoming entry, linked by group');
    $check(abs(($balance($account) - $accountBeforeTransfer) + 50.00) < 0.01
        && abs(($balance($account2) - $account2BeforeTransfer) - 50.00) < 0.01, 'the transfer moves the amount between the two account balances');
    $transferAllocated = 0;
    foreach ($transferRows as $row) {
        $transferAllocated += $autoCount((int) $row['id']);
    }
    $check($transferAllocated === 0, 'transfer entries are not allocated as income');

    $duplicateTransferBlocked = false;
    try {
        FinanceService::transfer($account, $account2, 10.00, today(), $marker . ' duplicate transfer', $userId, $transferToken);
    } catch (PDOException $e) {
        $duplicateTransferBlocked = $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
    $check($duplicateTransferBlocked, 'a repeated transfer submission token is rejected');

    // ---- Voiding the transfer -------------------------------------------
    foreach ($transferRows as $row) {
        FinanceService::void((int) $row['id'], $marker . ' void transfer', $userId);
    }
    $check(abs($balance($account) - $accountBeforeTransfer) < 0.01 && abs($balance($account2) - $account2BeforeTransfer) < 0.01,
        'voided transfer entries no longer affect either account balance');
    $voidRow = $pdo->prepare('SELECT is_void, void_reason, voided_by FROM financial_transactions WHERE id = ?');
    $voidRow->execute([(int) $transferRows[0]['id']]);
    $voidData = $voidRow->fetch();
    $check((int) $voidData['is_void'] === 1 && $voidData['void_reason'] === $marker . ' void transfer',
        'voiding keeps the original row and records the reason');
    $check($userId === null || (int) $voidData['voided_by'] === $userId, 'voiding records who voided the entry');
    $headerExists = $pdo->prepare('SELECT COUNT(*) FROM account_transfers WHERE transfer_group_id = ?');
    $headerExists->execute([$group]);
    $check((int) $headerExists->fetchColumn() === 1, 'the transfer header is kept for history after voiding');

    // ---- Voiding an eligible receipt reverses allocations ----------------
    $reversed = AllocationService::reverseForTransaction($incomeTx, $userId);
    FinanceService::void($incomeTx, $marker . ' void income', $userId);
    $check(abs($balance($account) - $accountBefore) < 0.01, 'voiding an eligible receipt removes it from the account balance');
    $reverseRows = $pdo->prepare("SELECT COUNT(*) FROM allocation_records WHERE financial_transaction_id = ? AND record_type = 'reversal'");
    $reverseRows->execute([$incomeTx]);
    $check((int) $reverseRows->fetchColumn() === $reversed, 'each allocation reversal is kept as an offsetting record');
    $processAgain = AllocationService::processForTransaction($incomeTx, $userId);
    $check($processAgain['processed'] === false, 'a voided receipt cannot be allocated again');
} finally {
    $pdo->prepare('UPDATE allocation_records SET reverses_id = NULL WHERE id > ?')->execute([$startIds['allocation_records']]);
    $pdo->prepare('DELETE FROM allocation_records WHERE id > ?')->execute([$startIds['allocation_records']]);
    $pdo->prepare('DELETE FROM account_transfers WHERE id > ?')->execute([$startIds['account_transfers']]);
    $pdo->prepare('DELETE FROM financial_transactions WHERE id > ?')->execute([$startIds['financial_transactions']]);
    echo "  cleanup - test rows removed\n";
}

echo "PASS: {$passed} checks\n";

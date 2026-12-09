<?php
/**
 * Phase 7 debt and owner finance integration test.
 *
 * Runs inside a transaction that is rolled back, so no test data is left behind.
 * Usage: C:\xampp\php\php.exe tests\phase7_finance_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Services\DebtService;
use App\Services\FinanceService;
use App\Services\OwnerFinanceService;

final class Phase7Rollback extends RuntimeException
{
}

$pdo = Database::connection();
$marker = '__PHASE7_TEST_' . date('YmdHis') . '_' . bin2hex(random_bytes(3));
$passed = 0;
$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "  ok - {$message}\n";
};
$reject = static function (callable $callback, string $message) use ($check): void {
    $rejected = false;
    try {
        $callback();
    } catch (InvalidArgumentException $e) {
        $rejected = true;
    }
    $check($rejected, $message);
};
$balance = static fn (int $accountId): float => FinanceService::balance($accountId);
$autoCount = static function (int $txId) use ($pdo): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM allocation_records WHERE financial_transaction_id = ? AND record_type = 'auto'");
    $stmt->execute([$txId]);
    return (int) $stmt->fetchColumn();
};

try {
    Database::transaction(function () use ($pdo, $marker, $check, $reject, $balance, $autoCount) {
        echo "Phase 7 debt and owner finance test\n";

        $account = (int) $pdo->query('SELECT id FROM financial_accounts WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $userId = (int) $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: null;
        $check($account > 0, 'an active financial account is available');

        // ---- Debt creation ---------------------------------------------
        $debtId = DebtService::create([
            'creditor_name' => 'Test Creditor ' . $marker,
            'original_amount' => 500,
            'debt_date' => today(),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'notes' => $marker,
        ]);
        $debtStmt = $pdo->prepare('SELECT * FROM debts WHERE id = ?');
        $debtStmt->execute([$debtId]);
        $debt = $debtStmt->fetch();
        $check(abs((float) $debt['original_amount'] - 500) < 0.01
            && abs((float) $debt['outstanding_balance'] - 500) < 0.01
            && $debt['status'] === 'active', 'a debt stores its original amount, outstanding balance and due date');

        // ---- Partial payment creates one linked ledger row ------------
        $accountBefore = $balance($account);
        $token = $marker . '_debt_payment';
        $first = DebtService::addPayment($debtId, 200, $account, today(), 'First payment', $userId, $token);
        $debtStmt->execute([$debtId]);
        $debt = $debtStmt->fetch();
        $check(abs((float) $debt['outstanding_balance'] - 300) < 0.01, 'a partial debt payment reduces the outstanding balance');
        $check(abs(($accountBefore - 200) - $balance($account)) < 0.01, 'a debt payment records one real expense');

        $txStmt = $pdo->prepare('SELECT * FROM financial_transactions WHERE id = ?');
        $txStmt->execute([$first['transaction_id']]);
        $tx = $txStmt->fetch();
        $check($tx['transaction_type'] === 'debt_payment' && abs((float) $tx['amount'] - 200) < 0.01,
            'the debt payment is linked to one debt_payment ledger entry');
        $check($autoCount($first['transaction_id']) === 0, 'a debt payment does not trigger money allocation');

        // ---- Validation -------------------------------------------------
        $paymentsBefore = (int) $pdo->query("SELECT COUNT(*) FROM debt_payments WHERE debt_id = {$debtId}")->fetchColumn();
        $reject(fn () => DebtService::addPayment($debtId, 999, $account, today(), null, $userId, bin2hex(random_bytes(16))),
            'a payment above the outstanding balance is rejected');
        $reject(fn () => DebtService::addPayment($debtId, 10, 999999, today(), null, $userId, bin2hex(random_bytes(16))),
            'an invalid account is rejected');
        $reject(fn () => DebtService::addPayment($debtId, 10, $account, '2026-02-31', null, $userId, bin2hex(random_bytes(16))),
            'an invalid payment date is rejected');
        $check((int) $pdo->query("SELECT COUNT(*) FROM debt_payments WHERE debt_id = {$debtId}")->fetchColumn() === $paymentsBefore,
            'rejected payments created no debt payment rows');

        // ---- Duplicate submission --------------------------------------
        $dupToken = $marker . '_debt_duplicate';
        DebtService::addPayment($debtId, 50, $account, today(), 'Token payment', $userId, $dupToken);
        $duplicateBlocked = false;
        try {
            DebtService::addPayment($debtId, 50, $account, today(), 'Token payment again', $userId, $dupToken);
        } catch (PDOException $e) {
            $duplicateBlocked = $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
        }
        $check($duplicateBlocked, 'a repeated debt payment submission is rejected');
        $debtStmt->execute([$debtId]);
        $check(abs((float) $debtStmt->fetch()['outstanding_balance'] - 250) < 0.01, 'the rejected duplicate did not reduce the debt twice');

        // ---- Void a payment -------------------------------------------
        $paymentStmt = $pdo->prepare("SELECT * FROM debt_payments WHERE debt_id = ? ORDER BY id DESC LIMIT 1");
        $paymentStmt->execute([$debtId]);
        $lastPayment = $paymentStmt->fetch();
        DebtService::voidPayment((int) $lastPayment['id'], 'Test void', $userId);
        $debtStmt->execute([$debtId]);
        $check(abs((float) $debtStmt->fetch()['outstanding_balance'] - 300) < 0.01, 'voiding a payment restores the debt balance');
        $txStmt->execute([(int) $lastPayment['financial_transaction_id']]);
        $voidTx = $txStmt->fetch();
        $check((int) $voidTx['is_void'] === 1 && $voidTx['void_reason'] === 'Test void', 'voiding keeps the ledger row with its reason');
        $check($userId === null || (int) $voidTx['voided_by'] === $userId, 'voiding records who voided the ledger row');
        $reject(fn () => DebtService::voidPayment((int) $lastPayment['id'], 'Again', $userId), 'a payment cannot be voided twice');

        // ---- Final payment and void of a paid debt --------------------
        DebtService::addPayment($debtId, 300, $account, today(), 'Final payment', $userId, bin2hex(random_bytes(16)));
        $debtStmt->execute([$debtId]);
        $check($debtStmt->fetch()['status'] === 'paid', 'paying the full balance marks the debt paid');
        $finalPayment = (int) $pdo->query("SELECT id FROM debt_payments WHERE debt_id = {$debtId} ORDER BY id DESC LIMIT 1")->fetchColumn();
        DebtService::voidPayment($finalPayment, 'Final void', $userId);
        $debtStmt->execute([$debtId]);
        $reopened = $debtStmt->fetch();
        $check(abs((float) $reopened['outstanding_balance'] - 300) < 0.01 && $reopened['status'] !== 'paid',
            'voiding the final payment reopens the debt');

        // ---- Owner movements ------------------------------------------
        $pdo->prepare('INSERT INTO owners (name) VALUES (?)')->execute(['Owner ' . $marker]);
        $ownerId = (int) $pdo->lastInsertId();

        $ownerAccountBefore = $balance($account);
        $contribution = OwnerFinanceService::recordMovement('contribution', [
            'owner_id' => $ownerId,
            'amount' => 100,
            'account_id' => $account,
            'entry_date' => today(),
            'notes' => $marker . ' contribution',
            'submission_token' => $marker . '_owner_token',
        ], $userId);
        $check(abs(($balance($account) - $ownerAccountBefore) - 100) < 0.01, 'a capital contribution adds exactly its ledger inflow');
        $txStmt->execute([$contribution['transaction_id']]);
        $ownerTx = $txStmt->fetch();
        $check($ownerTx['transaction_type'] === 'owner_contribution' && $autoCount((int)$contribution['transaction_id']) === 0,
            'owner contributions use their own transaction type and are not allocated');

        $duplicateOwnerBlocked = false;
        try {
            OwnerFinanceService::recordMovement('contribution', [
                'owner_id' => $ownerId,
                'amount' => 100,
                'account_id' => $account,
                'entry_date' => today(),
                'submission_token' => $marker . '_owner_token',
            ], $userId);
        } catch (PDOException $e) {
            $duplicateOwnerBlocked = $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
        }
        $check($duplicateOwnerBlocked, 'a repeated owner movement submission is rejected');
        $ownerRows = (int) $pdo->query("SELECT COUNT(*) FROM capital_contributions WHERE owner_id = {$ownerId}")->fetchColumn();
        $check($ownerRows === 1, 'the rejected duplicate created no second owner record');

        $withdrawal = OwnerFinanceService::recordMovement('withdrawal', [
            'owner_id' => $ownerId, 'amount' => 40, 'account_id' => $account, 'entry_date' => today(),
        ], $userId);
        $distribution = OwnerFinanceService::recordMovement('distribution', [
            'owner_id' => $ownerId, 'amount' => 30, 'account_id' => $account, 'entry_date' => today(),
            'period_label' => '2026 Q1',
        ], $userId);
        $txStmt->execute([$withdrawal['transaction_id']]);
        $check($txStmt->fetch()['transaction_type'] === 'owner_withdrawal', 'withdrawals use the owner_withdrawal transaction type');
        $txStmt->execute([$distribution['transaction_id']]);
        $check($txStmt->fetch()['transaction_type'] === 'profit_distribution', 'profit distributions use the profit_distribution transaction type');

        $reject(fn () => OwnerFinanceService::recordMovement('withdrawal', [
            'owner_id' => $ownerId, 'amount' => 10, 'account_id' => 999999, 'entry_date' => today(),
        ], $userId), 'an invalid owner movement account is rejected');
        $reject(fn () => OwnerFinanceService::recordMovement('withdrawal', [
            'owner_id' => $ownerId, 'amount' => 10, 'account_id' => $account, 'entry_date' => '2026-13-01',
        ], $userId), 'an invalid owner movement date is rejected');

        throw new Phase7Rollback('rollback');
    });
} catch (Phase7Rollback $e) {
    echo "  cleanup - test transaction rolled back\n";
}

echo "PASS: {$passed} checks\n";

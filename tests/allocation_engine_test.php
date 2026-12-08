<?php
/**
 * Money allocation engine integration test.
 *
 * Runs against the configured database and cleans up every row it creates.
 * Usage: C:\xampp\php\php.exe tests\allocation_engine_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Models\Setting;
use App\Services\AllocationService;
use App\Services\FinanceService;

$pdo = Database::connection();
$marker = '__ALLOC_TEST_' . date('YmdHis') . '_' . bin2hex(random_bytes(3));
$startIds = [];
foreach (['allocation_records', 'allocation_rules', 'financial_transactions', 'account_transfers'] as $table) {
    $startIds[$table] = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM {$table}")->fetchColumn();
}
$oldReservePercent = (string) Setting::get('allocation_reserve_percent', '0');
$oldReserveAmount = (string) Setting::get('allocation_reserve_amount', '0');

$passed = 0;
$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "  ok - {$message}\n";
};

$categories = [];
foreach ($pdo->query('SELECT id, name FROM allocation_categories')->fetchAll() as $row) {
    $categories[$row['name']] = (int) $row['id'];
}
$inventory = $categories['Inventory'];
$savings = $categories['Savings'];
$emergency = $categories['Emergency Fund'];
$account = (int) $pdo->query("SELECT id FROM financial_accounts WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();
$account2 = (int) $pdo->query("SELECT id FROM financial_accounts WHERE is_active = 1 AND id <> {$account} ORDER BY id LIMIT 1")->fetchColumn();

$fund = static fn (int $id): array => AllocationService::fundSummary($id);
$balance = static fn (): float => FinanceService::balance($account);
$autoCount = static function (int $txId) use ($pdo): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM allocation_records WHERE financial_transaction_id = ? AND record_type = 'auto'");
    $stmt->execute([$txId]);
    return (int) $stmt->fetchColumn();
};

try {
    echo "Allocation engine test\n";

    // ---- Setup: reserve and rules ---------------------------------------
    Setting::set('allocation_reserve_percent', '10');
    Setting::set('allocation_reserve_amount', '0');

    $emergencyTarget = round($fund($emergency)['remaining'] + 50, 2);
    $ruleStmt = $pdo->prepare(
        'INSERT INTO allocation_rules (allocation_category_id, method, value_amount, target_balance, max_allocation, priority, is_active, notes)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $ruleStmt->execute([$inventory, 'percentage', 40, null, null, 1, $marker]);
    $ruleStmt->execute([$savings, 'fixed', 100, null, null, 2, $marker]);
    $ruleStmt->execute([$emergency, 'target', 0, $emergencyTarget, null, 3, $marker]);
    $ruleStmt->execute([$inventory, 'percentage', 60, null, null, 4, $marker]);
    echo "  setup - 4 rules, base reserve 10%\n";

    $before = [
        'inventory' => $fund($inventory)['remaining'],
        'savings'   => $fund($savings)['remaining'],
        'emergency' => $fund($emergency)['remaining'],
        'account'   => $balance(),
    ];

    // ---- 1-4: eligible customer payment runs the engine ----------------
    $paymentTx = FinanceService::record(
        $account, 'customer_payment', 1000.00, today(), 'payment', null, $marker . ' customer payment', null
    );
    $after = [
        'inventory' => $fund($inventory)['remaining'],
        'savings'   => $fund($savings)['remaining'],
        'emergency' => $fund($emergency)['remaining'],
        'account'   => $balance(),
    ];
    $check($autoCount($paymentTx) === 4, 'customer payment produced one auto record per rule');
    $check(abs(($after['inventory'] - $before['inventory']) - 750) < 0.01, 'inventory received 40% then the capped 60% remainder (750)');
    $check(abs(($after['savings'] - $before['savings']) - 100) < 0.01, 'savings received the fixed 100');
    $check(abs(($after['emergency'] - $before['emergency']) - 50) < 0.01, 'emergency fund filled to its target (50)');
    $check(abs(($after['account'] - $before['account']) - 1000) < 0.01, 'actual account balance changed only by the payment');

    $totalAllocated = (float) $pdo->query(
        "SELECT COALESCE(SUM(amount), 0) FROM allocation_records
         WHERE financial_transaction_id = {$paymentTx} AND direction = 'in' AND status IN ('applied','partial')"
    )->fetchColumn();
    $check(abs($totalAllocated - 900) < 0.01, 'allocation never exceeded the 900 eligible base (1000 - 10%)');

    // ---- 9: never allocate twice ---------------------------------------
    $again = AllocationService::processForTransaction($paymentTx);
    $check($again['processed'] === false && $autoCount($paymentTx) === 4, 'processing the same payment twice is a no-op');

    // ---- income is eligible ---------------------------------------------
    $incomeTx = FinanceService::record($account, 'income', 100.00, today(), 'manual', null, $marker . ' income', null);
    $check($autoCount($incomeTx) > 0, 'other business income is allocated automatically');
    AllocationService::reverseForTransaction($incomeTx, null);

    // ---- 6-8: ineligible movements --------------------------------------
    $contributionTx = FinanceService::record($account, 'owner_contribution', 500.00, today(), 'capital_contributions', null, $marker . ' contribution', null);
    $check($autoCount($contributionTx) === 0, 'owner contribution is not allocated');

    $transferGroup = FinanceService::transfer($account, $account2, 200.00, today(), $marker . ' transfer', null);
    $transferStmt = $pdo->prepare('SELECT id FROM financial_transactions WHERE transfer_group_id = ?');
    $transferStmt->execute([$transferGroup]);
    $transferIds = $transferStmt->fetchAll(PDO::FETCH_COLUMN);
    $transferAllocated = 0;
    foreach ($transferIds as $transferId) {
        $transferAllocated += $autoCount((int) $transferId);
    }
    $check(count($transferIds) === 2 && $transferAllocated === 0, 'cash-to-GCash transfer is not allocated as revenue');

    $debtTx = FinanceService::record($account, 'debt_payment', 300.00, today(), 'debt_payment', null, $marker . ' debt payment', null);
    $check($autoCount($debtTx) === 0, 'debt payment is not allocated');

    // ---- 13: reversal ---------------------------------------------------
    $reversed = AllocationService::reverseForTransaction($paymentTx, null);
    $check($reversed === 4, 'reversal created one offset per original allocation');
    $check(AllocationService::reverseForTransaction($paymentTx, null) === 0, 'reversal is idempotent');
    $afterReverse = [
        'inventory' => $fund($inventory)['remaining'],
        'savings'   => $fund($savings)['remaining'],
        'emergency' => $fund($emergency)['remaining'],
    ];
    $check(abs($afterReverse['inventory'] - $before['inventory']) < 0.01
        && abs($afterReverse['savings'] - $before['savings']) < 0.01
        && abs($afterReverse['emergency'] - $before['emergency']) < 0.01, 'reversal restored every fund balance');
    $check((int) $pdo->query("SELECT COUNT(*) FROM allocation_records WHERE financial_transaction_id = {$paymentTx} AND status = 'reversed'")->fetchColumn() === 4, 'original allocation records are kept and marked reversed');

    // ---- 10: manual allocation cannot exceed unallocated ----------------
    $available = AllocationService::unallocated();
    $blocked = false;
    try {
        AllocationService::manualAllocate($savings, $available + 100, today(), null, $marker . ' too much');
    } catch (InvalidArgumentException $e) {
        $blocked = true;
    }
    $check($blocked, 'manual allocation above unallocated funds is rejected');

    $manualAmount = min(200.00, $available);
    AllocationService::manualAllocate($savings, $manualAmount, today(), null, $marker . ' manual');
    $check(abs($fund($savings)['remaining'] - ($before['savings'] + $manualAmount)) < 0.01, 'manual allocation increases the fund without touching accounts');

    // ---- 11: spend from a fund ------------------------------------------
    $accountBeforeSpend = $balance();
    $fundBeforeSpend = $fund($savings)['remaining'];
    AllocationService::spend($savings, 50.00, $account, today(), $marker . ' spend', null);
    $check(abs(($fundBeforeSpend - 50) - $fund($savings)['remaining']) < 0.01, 'spending reduces the fund remaining balance');
    $check(abs(($accountBeforeSpend - 50) - $balance()) < 0.01, 'spending records a real expense from the account');

    // ---- reassignment ---------------------------------------------------
    $savingsBefore = $fund($savings)['remaining'];
    $emergencyBefore = $fund($emergency)['remaining'];
    AllocationService::reassign($savings, $emergency, 25.00, today(), null, $marker . ' reassign');
    $check(abs(($savingsBefore - 25) - $fund($savings)['remaining']) < 0.01
        && abs(($emergencyBefore + 25) - $fund($emergency)['remaining']) < 0.01, 'reassignment moves designation between funds');
} finally {
    // ---- Cleanup: remove only rows created by this test ------------------
    $pdo->prepare('UPDATE allocation_records SET reverses_id = NULL WHERE id > ?')->execute([$startIds['allocation_records']]);
    $pdo->prepare('DELETE FROM allocation_records WHERE id > ?')->execute([$startIds['allocation_records']]);
    $pdo->prepare('DELETE FROM allocation_rules WHERE id > ?')->execute([$startIds['allocation_rules']]);
    $pdo->prepare('DELETE FROM account_transfers WHERE id > ?')->execute([$startIds['account_transfers']]);
    $pdo->prepare('DELETE FROM financial_transactions WHERE id > ?')->execute([$startIds['financial_transactions']]);
    Setting::set('allocation_reserve_percent', $oldReservePercent);
    Setting::set('allocation_reserve_amount', $oldReserveAmount);
    echo "  cleanup - test rows removed and reserve restored\n";
}

echo "PASS: {$passed} checks\n";

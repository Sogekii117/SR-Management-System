<?php

namespace Modules\Finance\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Services\AllocationService;
use App\Services\FinanceService;

class FinanceController extends Controller
{
    private const MANUAL_TYPES = ['income', 'expense'];

    public function index(): void
    {
        $pdo = Database::connection();
        $accounts = $pdo->query('SELECT * FROM financial_accounts ORDER BY name')->fetchAll();
        $total = 0.0;
        foreach ($accounts as &$account) {
            $account['balance'] = FinanceService::balance((int) $account['id']);
            $total += $account['balance'];
        }
        unset($account);

        $recent = $pdo->query(
            'SELECT t.*, a.name AS account_name FROM financial_transactions t
             JOIN financial_accounts a ON a.id = t.account_id
             WHERE t.is_void = 0 ORDER BY t.id DESC LIMIT 10'
        )->fetchAll();

        $allocation = AllocationService::overview();
        $debtOutstanding = (float) $pdo->query("SELECT COALESCE(SUM(outstanding_balance), 0) FROM debts WHERE status IN ('active','overdue')")->fetchColumn();

        $this->view('finance/index', [
            'pageTitle' => 'Money',
            'accounts'  => $accounts,
            'total'     => $total,
            'recent'    => $recent,
            'allocated' => $allocation['designated'],
            'unallocated' => $allocation['unallocated'],
            'debtOutstanding' => $debtOutstanding,
            'subnav'    => money_subnav('overview'),
        ]);
    }

    public function transactions(): void
    {
        $pdo = Database::connection();
        $accountId = (int) $this->query('account_id', 0);
        $type = (string) $this->query('type', '');
        $validDate = static fn (string $value): bool => $value !== ''
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
        $dateFrom = $validDate((string) $this->query('date_from', '')) ? (string) $this->query('date_from', '') : '';
        $dateTo = $validDate((string) $this->query('date_to', '')) ? (string) $this->query('date_to', '') : '';
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $where = ['1=1'];
        $params = [];
        if ($accountId > 0) {
            $where[] = 't.account_id = ?';
            $params[] = $accountId;
        }
        $allowedTypes = ['income', 'expense', 'customer_payment', 'supplier_payment', 'debt_payment', 'owner_contribution', 'owner_withdrawal', 'profit_distribution', 'transfer_in', 'transfer_out', 'adjustment'];
        if (in_array($type, $allowedTypes, true)) {
            $where[] = 't.transaction_type = ?';
            $params[] = $type;
        } else {
            $type = '';
        }
        if ($dateFrom !== '') {
            $where[] = 't.transaction_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[] = 't.transaction_date <= ?';
            $params[] = $dateTo;
        }
        $whereSql = implode(' AND ', $where);

        $stmt = $pdo->prepare(
            'SELECT t.*, a.name AS account_name, u.name AS user_name, vu.name AS voided_by_name
             FROM financial_transactions t
             JOIN financial_accounts a ON a.id = t.account_id
             LEFT JOIN users u ON u.id = t.created_by
             LEFT JOIN users vu ON vu.id = t.voided_by
             WHERE ' . $whereSql . '
             ORDER BY t.transaction_date DESC, t.id DESC LIMIT 500'
        );
        $stmt->execute($params);
        $transactions = $stmt->fetchAll();

        $inflow = implode(',', array_map(static fn (string $t): string => "'" . $t . "'", FinanceService::INFLOW_TYPES));
        $summaryStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN t.is_void = 0 AND t.transaction_type IN ({$inflow}) THEN t.amount ELSE 0 END), 0) AS money_in,
                COALESCE(SUM(CASE WHEN t.is_void = 0 AND t.transaction_type NOT IN ({$inflow}) THEN t.amount ELSE 0 END), 0) AS money_out,
                COALESCE(SUM(CASE WHEN t.is_void = 0 AND t.transaction_type IN ('income','customer_payment') THEN t.amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN t.is_void = 0 AND t.transaction_type = 'expense' THEN t.amount ELSE 0 END), 0) AS expense,
                COALESCE(SUM(CASE WHEN t.is_void = 1 THEN 1 ELSE 0 END), 0) AS void_count
             FROM financial_transactions t WHERE {$whereSql}"
        );
        $summaryStmt->execute($params);
        $summary = $summaryStmt->fetch();

        $account = null;
        $accountBalance = null;
        if ($accountId > 0) {
            $accountStmt = $pdo->prepare('SELECT * FROM financial_accounts WHERE id = ?');
            $accountStmt->execute([$accountId]);
            $account = $accountStmt->fetch() ?: null;
            $accountBalance = $account ? FinanceService::balance($accountId) : null;
        }

        // A per-row balance only makes sense for one account with no other filters.
        $showRunning = $account !== null && $type === '' && $dateFrom === '' && $dateTo === '';
        if ($showRunning) {
            $running = (float) $accountBalance;
            foreach ($transactions as &$tx) {
                $tx['balance_after'] = $running;
                if (!$tx['is_void']) {
                    $running -= FinanceService::signedAmount($tx['transaction_type'], (float) $tx['amount']);
                }
            }
            unset($tx);
        }

        $this->view('finance/transactions', [
            'pageTitle' => 'Transactions',
            'transactions' => $transactions,
            'accounts'  => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'accountId' => $accountId,
            'account'   => $account,
            'accountBalance' => $accountBalance,
            'type'      => $type,
            'types'     => $allowedTypes,
            'manualTypes' => self::MANUAL_TYPES,
            'dateFrom'  => $dateFrom,
            'dateTo'    => $dateTo,
            'summary'   => $summary,
            'showRunning' => $showRunning,
            'subnav'    => money_subnav('transactions'),
        ]);
    }

    public function storeTransaction(): void
    {
        $type = (string) $this->post('transaction_type', 'income');
        $accountId = (int) $this->post('account_id');
        $amount = round((float) ($_POST['amount'] ?? 0), 2);
        $date = $this->input('transaction_date') ?: today();
        $description = $this->input('description');
        $token = trim((string) $this->post('submission_token', '')) ?: null;

        $validator = (new Validator(array_merge($_POST, ['transaction_date' => $date])))
            ->in('transaction_type', self::MANUAL_TYPES, 'Transaction type')
            ->numeric('amount', 'Amount')
            ->minValue('amount', 0.01, 'Amount')
            ->date('transaction_date', 'Transaction date')
            ->max('description', 255, 'Description');
        $errors = $validator->errors();

        if (!in_array($type, self::MANUAL_TYPES, true)) {
            $errors['transaction_type'] = 'Choose income or expense.';
        }
        $accountStmt = Database::connection()->prepare('SELECT id FROM financial_accounts WHERE id = ? AND is_active = 1');
        $accountStmt->execute([$accountId]);
        if (!$accountStmt->fetch()) {
            $errors['account_id'] = 'Choose an active account.';
        }
        if ($amount <= 0) {
            $errors['amount'] = 'Enter an amount greater than zero.';
        }
        if ($amount > 999999999999.99) {
            $errors['amount'] = 'Amount is too large.';
        }
        if ($errors) {
            Flash::set('danger', implode(' ', $errors));
            $this->redirect('finance/transactions');
        }

        try {
            $id = Database::transaction(function () use ($accountId, $type, $amount, $date, $description, $token) {
                return FinanceService::record(
                    $accountId, $type, $amount, $date, 'manual', null,
                    $description ?: ucfirst($type), Auth::id(), null, $token
                );
            });
        } catch (\PDOException $e) {
            if ($this->isDuplicateSubmission($e)) {
                Flash::set('warning', 'This entry was already submitted. Nothing was recorded twice.');
                $this->redirect('finance/transactions');
            }
            throw $e;
        }
        ActivityLog::record('finance_' . $type, 'financial_transaction', $id, money($amount));
        Flash::set('success', ucfirst($type) . ' recorded.');
        $this->redirect('finance/transactions');
    }

    public function transferForm(): void
    {
        $pdo = Database::connection();
        $accounts = $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll();
        foreach ($accounts as &$account) {
            $account['balance'] = FinanceService::balance((int) $account['id']);
        }
        unset($account);
        $transfers = $pdo->query(
            'SELECT at.*, fa.name AS from_name, ta.name AS to_name,
                    (SELECT COUNT(*) FROM financial_transactions ft
                      WHERE ft.transfer_group_id = at.transfer_group_id AND ft.is_void = 0) AS active_entries,
                    (SELECT ft.void_reason FROM financial_transactions ft
                      WHERE ft.transfer_group_id = at.transfer_group_id AND ft.is_void = 1
                      ORDER BY ft.id LIMIT 1) AS void_reason
             FROM account_transfers at
             JOIN financial_accounts fa ON fa.id = at.from_account_id
             JOIN financial_accounts ta ON ta.id = at.to_account_id
             ORDER BY at.id DESC LIMIT 50'
        )->fetchAll();

        $this->view('finance/transfer', [
            'pageTitle' => 'Transfer money',
            'accounts'  => $accounts,
            'transfers' => $transfers,
            'subnav'    => money_subnav('transfer'),
        ]);
    }

    public function transfer(): void
    {
        $from = (int) $this->post('from_account_id');
        $to = (int) $this->post('to_account_id');
        $amount = round((float) ($_POST['amount'] ?? 0), 2);
        $date = $this->input('transfer_date') ?: today();
        $notes = $this->input('notes') ?: null;
        $token = trim((string) $this->post('submission_token', '')) ?: null;

        $validator = (new Validator(array_merge($_POST, ['transfer_date' => $date])))
            ->numeric('amount', 'Amount')
            ->minValue('amount', 0.01, 'Amount')
            ->date('transfer_date', 'Transfer date')
            ->max('notes', 255, 'Notes');
        $errors = $validator->errors();
        if ($amount <= 0) {
            $errors['amount'] = 'Enter an amount greater than zero.';
        }
        if ($amount > 999999999999.99) {
            $errors['amount'] = 'Amount is too large.';
        }
        if ($from <= 0 || $to <= 0) {
            $errors['accounts'] = 'Choose both accounts.';
        }
        if ($errors) {
            Flash::set('danger', implode(' ', $errors));
            $this->redirect('finance/transfer');
        }

        try {
            $groupId = FinanceService::transfer($from, $to, $amount, $date, $notes, Auth::id(), $token);
            ActivityLog::record('finance_transfer', 'account_transfer', null, $groupId);
            Flash::set('success', 'Transfer recorded. This is not counted as income or expense.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        } catch (\PDOException $e) {
            if ($this->isDuplicateSubmission($e)) {
                Flash::set('warning', 'This transfer was already submitted. Nothing was recorded twice.');
            } else {
                throw $e;
            }
        }

        $this->redirect('finance/transfer');
    }

    public function void(): void
    {
        $id = (int) $this->post('id');
        $reason = trim($this->input('void_reason'));
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM financial_transactions WHERE id = ?');
        $stmt->execute([$id]);
        $tx = $stmt->fetch();
        if (!$tx) {
            Flash::set('danger', 'Transaction not found.');
            $this->redirect('finance/transactions');
        }
        if ($tx['is_void']) {
            Flash::set('warning', 'Transaction is already void.');
            $this->redirect('finance/transactions');
        }
        if ($reason === '') {
            Flash::set('danger', 'Enter a reason for voiding the transaction.');
            $this->redirect('finance/transactions');
        }
        if ($tx['reference_type'] !== null && $tx['reference_type'] !== 'manual' && $tx['reference_type'] !== 'account_transfer') {
            Flash::set('danger', 'This transaction was created by another record (payment, debt, owner). Void it from that record instead.');
            $this->redirect('finance/transactions');
        }

        Database::transaction(function () use ($pdo, $tx, $id, $reason) {
            if ($tx['transfer_group_id']) {
                $stmt = $pdo->prepare('SELECT id FROM financial_transactions WHERE transfer_group_id = ? AND is_void = 0 FOR UPDATE');
                $stmt->execute([$tx['transfer_group_id']]);
                foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $voidId) {
                    FinanceService::void((int) $voidId, $reason, Auth::id());
                    AllocationService::reverseForTransaction((int) $voidId, Auth::id());
                }
            } else {
                FinanceService::void($id, $reason, Auth::id());
                AllocationService::reverseForTransaction($id, Auth::id());
            }
        });

        ActivityLog::record('finance_void', 'financial_transaction', $id, $reason);
        Flash::set('success', 'Transaction voided. It remains in history for the audit trail.');
        $this->redirect('finance/transactions');
    }

    private function isDuplicateSubmission(\PDOException $e): bool
    {
        return $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}

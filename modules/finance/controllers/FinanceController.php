<?php

namespace Modules\Finance\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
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
        }

        $stmt = $pdo->prepare(
            'SELECT t.*, a.name AS account_name, u.name AS user_name
             FROM financial_transactions t
             JOIN financial_accounts a ON a.id = t.account_id
             LEFT JOIN users u ON u.id = t.created_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY t.transaction_date DESC, t.id DESC LIMIT 500'
        );
        $stmt->execute($params);

        $accounts = $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll();

        $this->view('finance/transactions', [
            'pageTitle' => 'Transactions',
            'transactions' => $stmt->fetchAll(),
            'accounts'  => $accounts,
            'accountId' => $accountId,
            'type'      => $type,
            'types'     => $allowedTypes,
            'manualTypes' => self::MANUAL_TYPES,
            'subnav'    => money_subnav('transactions'),
        ]);
    }

    public function storeTransaction(): void
    {
        $type = (string) $this->post('transaction_type', 'income');
        $accountId = (int) $this->post('account_id');
        $amount = (float) ($_POST['amount'] ?? 0);
        $date = $this->input('transaction_date') ?: today();
        $description = $this->input('description');

        if (!in_array($type, self::MANUAL_TYPES, true)) {
            Flash::set('danger', 'Invalid transaction type.');
            $this->redirect('finance/transactions');
        }
        if ($accountId <= 0) {
            Flash::set('danger', 'Choose an account.');
            $this->redirect('finance/transactions');
        }
        if ($amount <= 0) {
            Flash::set('danger', 'Enter an amount greater than zero.');
            $this->redirect('finance/transactions');
        }

        $id = Database::transaction(function () use ($accountId, $type, $amount, $date, $description) {
            return FinanceService::record(
                $accountId, $type, $amount, $date, 'manual', null,
                $description ?: ucfirst($type), Auth::id()
            );
        });
        ActivityLog::record('finance_' . $type, 'financial_transaction', $id, money($amount));
        Flash::set('success', ucfirst($type) . ' recorded.');
        $this->redirect('finance/transactions');
    }

    public function transferForm(): void
    {
        $pdo = Database::connection();
        $accounts = $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll();
        $transfers = $pdo->query(
            'SELECT at.*, fa.name AS from_name, ta.name AS to_name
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
        $amount = (float) ($_POST['amount'] ?? 0);
        $date = $this->input('transfer_date') ?: today();

        try {
            $groupId = FinanceService::transfer($from, $to, $amount, $date, $this->input('notes') ?: null, Auth::id());
            ActivityLog::record('finance_transfer', 'account_transfer', null, $groupId);
            Flash::set('success', 'Transfer recorded. This is not counted as income or expense.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }

        $this->redirect('finance/transfer');
    }

    public function void(): void
    {
        $id = (int) $this->post('id');
        $reason = $this->input('void_reason') ?: 'Voided by user';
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
        if ($tx['reference_type'] !== null && $tx['reference_type'] !== 'manual' && $tx['reference_type'] !== 'account_transfer') {
            Flash::set('danger', 'This transaction was created by another record (payment, debt, owner). Void it from that record instead.');
            $this->redirect('finance/transactions');
        }

        Database::transaction(function () use ($pdo, $tx, $id, $reason) {
            if ($tx['transfer_group_id']) {
                $stmt = $pdo->prepare('SELECT id FROM financial_transactions WHERE transfer_group_id = ? AND is_void = 0');
                $stmt->execute([$tx['transfer_group_id']]);
                $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
                $pdo->prepare('UPDATE financial_transactions SET is_void = 1, void_reason = ? WHERE transfer_group_id = ? AND is_void = 0')
                    ->execute([$reason, $tx['transfer_group_id']]);
                foreach ($ids as $voidId) {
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
}

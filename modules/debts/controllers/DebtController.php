<?php

namespace Modules\Debts\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Services\FinanceService;

class DebtController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();
        $debts = $pdo->query(
            "SELECT d.*,
                    (SELECT COUNT(*) FROM debt_payments dp WHERE dp.debt_id = d.id) AS payment_count,
                    (SELECT COALESCE(SUM(amount),0) FROM debt_payments dp WHERE dp.debt_id = d.id) AS paid_total
             FROM debts d ORDER BY d.id DESC LIMIT 500"
        )->fetchAll();

        $summary = $pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status IN ('active','overdue') THEN outstanding_balance ELSE 0 END), 0) AS outstanding,
                COUNT(CASE WHEN status IN ('active','overdue') THEN 1 END) AS open_count
             FROM debts"
        )->fetch();

        $this->view('debts/index', [
            'pageTitle' => 'Debts',
            'debts'     => $debts,
            'summary'   => $summary,
            'subnav'    => money_subnav('debts'),
        ]);
    }

    public function create(): void
    {
        $pdo = Database::connection();
        $this->view('debts/form', [
            'pageTitle' => 'New debt',
            'purchaseOrders' => $pdo->query('SELECT id, po_number FROM purchase_orders ORDER BY id DESC LIMIT 200')->fetchAll(),
            'subnav'    => money_subnav('debts'),
        ]);
    }

    public function store(): void
    {
        $validator = (new Validator($_POST))
            ->required('creditor_name', 'Creditor')
            ->required('original_amount', 'Original amount')
            ->numeric('original_amount', 'Original amount')
            ->minValue('original_amount', 0.01, 'Original amount')
            ->required('debt_date', 'Debt date')
            ->date('debt_date', 'Debt date')
            ->date('due_date', 'Due date');

        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('debts/create');
        }

        $amount = (float) $this->post('original_amount');
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO debts (creditor_name, original_amount, outstanding_balance, debt_date, due_date, status, purchase_order_id, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $this->input('creditor_name'),
            $amount,
            $amount,
            $this->input('debt_date'),
            $this->input('due_date') ?: null,
            'active',
            (int) ($_POST['purchase_order_id'] ?? 0) ?: null,
            $this->input('notes') ?: null,
        ]);
        $id = (int) $pdo->lastInsertId();

        ActivityLog::record('debt_created', 'debt', $id, $this->input('creditor_name'));
        Flash::set('success', 'Debt recorded.');
        $this->redirect('debts/view', ['id' => $id]);
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM debts WHERE id = ?');
        $stmt->execute([(int) $this->query('id')]);
        $debt = $stmt->fetch();
        if (!$debt) {
            Flash::set('danger', 'Debt not found.');
            $this->redirect('debts');
        }

        $paymentsStmt = $pdo->prepare(
            'SELECT dp.*, fa.name AS account_name FROM debt_payments dp
             LEFT JOIN financial_accounts fa ON fa.id = dp.account_id
             WHERE dp.debt_id = ? ORDER BY dp.id DESC'
        );
        $paymentsStmt->execute([$debt['id']]);

        $this->view('debts/show', [
            'pageTitle' => 'Debt · ' . $debt['creditor_name'],
            'debt'      => $debt,
            'payments'  => $paymentsStmt->fetchAll(),
            'accounts'  => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'subnav'    => money_subnav('debts'),
        ]);
    }

    public function addPayment(): void
    {
        $debtId = (int) $this->post('debt_id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM debts WHERE id = ?');
        $stmt->execute([$debtId]);
        $debt = $stmt->fetch();
        if (!$debt) {
            Flash::set('danger', 'Debt not found.');
            $this->redirect('debts');
        }
        if (in_array($debt['status'], ['paid', 'cancelled'], true)) {
            Flash::set('danger', 'This debt is closed.');
            $this->redirect('debts/view', ['id' => $debtId]);
        }

        $amount = (float) ($_POST['amount'] ?? 0);
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $paidAt = $this->input('paid_at') ?: today();

        if ($amount <= 0) {
            Flash::set('danger', 'Enter a payment amount greater than zero.');
            $this->redirect('debts/view', ['id' => $debtId]);
        }
        if ($amount > (float) $debt['outstanding_balance'] + 0.005) {
            Flash::set('danger', 'Payment cannot exceed the outstanding balance.');
            $this->redirect('debts/view', ['id' => $debtId]);
        }
        if ($accountId <= 0) {
            Flash::set('danger', 'Choose the account the payment came from.');
            $this->redirect('debts/view', ['id' => $debtId]);
        }

        Database::transaction(function () use ($debt, $amount, $accountId, $paidAt) {
            $pdo = Database::connection();
            $pdo->prepare(
                'INSERT INTO debt_payments (debt_id, amount, account_id, paid_at, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$debt['id'], $amount, $accountId, $paidAt, $this->input('notes') ?: null, Auth::id()]);
            $paymentId = (int) $pdo->lastInsertId();

            $txId = FinanceService::record(
                $accountId, 'debt_payment', $amount, $paidAt,
                'debt_payment', $paymentId, 'Debt payment to ' . $debt['creditor_name'], Auth::id()
            );
            $pdo->prepare('UPDATE debt_payments SET financial_transaction_id = ? WHERE id = ?')->execute([$txId, $paymentId]);

            $newBalance = round((float) $debt['outstanding_balance'] - $amount, 2);
            $status = $newBalance <= 0 ? 'paid' : $debt['status'];
            $pdo->prepare('UPDATE debts SET outstanding_balance = ?, status = ? WHERE id = ?')
                ->execute([$newBalance, $status, $debt['id']]);
        });

        ActivityLog::record('debt_payment', 'debt', $debtId, money($amount));
        Flash::set('success', 'Debt payment recorded as an expense.');
        $this->redirect('debts/view', ['id' => $debtId]);
    }

    public function cancel(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM debts WHERE id = ?');
        $stmt->execute([$id]);
        $debt = $stmt->fetch();
        if ($debt && $debt['status'] !== 'cancelled') {
            $pdo->prepare("UPDATE debts SET status = 'cancelled' WHERE id = ?")->execute([$id]);
            ActivityLog::record('debt_cancelled', 'debt', $id);
            Flash::set('success', 'Debt cancelled. Records are kept for history.');
        }
        $this->redirect('debts');
    }
}

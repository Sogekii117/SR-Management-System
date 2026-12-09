<?php

namespace Modules\Debts\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Services\DebtService;

class DebtController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();
        $debts = $pdo->query(
            "SELECT d.*,
                    (SELECT COUNT(*) FROM debt_payments dp
                      LEFT JOIN financial_transactions ft ON ft.id = dp.financial_transaction_id
                      WHERE dp.debt_id = d.id AND COALESCE(ft.is_void, 0) = 0) AS payment_count,
                    (SELECT COALESCE(SUM(dp.amount),0) FROM debt_payments dp
                      LEFT JOIN financial_transactions ft ON ft.id = dp.financial_transaction_id
                      WHERE dp.debt_id = d.id AND COALESCE(ft.is_void, 0) = 0) AS paid_total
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
        try {
            $id = DebtService::create($_POST);
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('debts/create');
        }

        ActivityLog::record('debt_created', 'debt', $id, $this->input('creditor_name'));
        Flash::set('success', 'Debt recorded.');
        $this->redirect('debts/view', ['id' => $id]);
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT d.*, po.po_number FROM debts d
             LEFT JOIN purchase_orders po ON po.id = d.purchase_order_id
             WHERE d.id = ?'
        );
        $stmt->execute([(int) $this->query('id')]);
        $debt = $stmt->fetch();
        if (!$debt) {
            Flash::set('danger', 'Debt not found.');
            $this->redirect('debts');
        }

        $paymentsStmt = $pdo->prepare(
            'SELECT dp.*, fa.name AS account_name, ft.is_void AS tx_void, ft.void_reason, ft.voided_at,
                    vu.name AS voided_by_name
             FROM debt_payments dp
             LEFT JOIN financial_accounts fa ON fa.id = dp.account_id
             LEFT JOIN financial_transactions ft ON ft.id = dp.financial_transaction_id
             LEFT JOIN users vu ON vu.id = ft.voided_by
             WHERE dp.debt_id = ? ORDER BY dp.id DESC'
        );
        $paymentsStmt->execute([$debt['id']]);

        $this->view('debts/show', [
            'pageTitle' => 'Debt · ' . $debt['creditor_name'],
            'debt'      => $debt,
            'payments'  => $paymentsStmt->fetchAll(),
            'accounts'  => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'canVoid'   => Auth::can('debts/payment-void'),
            'subnav'    => money_subnav('debts'),
        ]);
    }

    public function addPayment(): void
    {
        $debtId = (int) $this->post('debt_id');
        $amount = (float) ($_POST['amount'] ?? 0);
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $paidAt = $this->input('paid_at') ?: today();
        $notes = $this->input('notes') ?: null;
        $token = trim((string) $this->post('submission_token', '')) ?: null;

        try {
            DebtService::addPayment($debtId, $amount, $accountId, $paidAt, $notes, Auth::id(), $token);
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('debts/view', ['id' => $debtId]);
        } catch (\PDOException $e) {
            if ($this->duplicateSubmission($e)) {
                Flash::set('warning', 'This payment was already submitted. Nothing was recorded twice.');
                $this->redirect('debts/view', ['id' => $debtId]);
            }
            throw $e;
        }

        ActivityLog::record('debt_payment', 'debt', $debtId, money($amount));
        Flash::set('success', 'Debt payment recorded as an expense.');
        $this->redirect('debts/view', ['id' => $debtId]);
    }

    public function voidPayment(): void
    {
        $paymentId = (int) $this->post('id');
        try {
            $debtId = DebtService::voidPayment($paymentId, $this->input('void_reason'), Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('debts');
        }

        ActivityLog::record('debt_payment_void', 'debt', $debtId, 'Payment #' . $paymentId);
        Flash::set('success', 'Payment voided. The ledger entry was kept and the debt balance was restored.');
        $this->redirect('debts/view', ['id' => $debtId]);
    }

    public function cancel(): void
    {
        $id = (int) $this->post('id');
        if (DebtService::cancel($id)) {
            ActivityLog::record('debt_cancelled', 'debt', $id);
            Flash::set('success', 'Debt cancelled. Records are kept for history.');
        }
        $this->redirect('debts');
    }

    private function duplicateSubmission(\PDOException $e): bool
    {
        return $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}

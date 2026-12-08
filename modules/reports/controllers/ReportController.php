<?php

namespace Modules\Reports\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\FinanceService;
use App\Services\StockService;

class ReportController extends Controller
{
    public function index(): void
    {
        $this->view('reports/index', ['pageTitle' => 'Reports']);
    }

    public function sales(): void
    {
        [$from, $to] = $this->range();
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT o.*, c.name AS customer_name FROM orders o
             LEFT JOIN customers c ON c.id = o.customer_id
             WHERE o.order_date BETWEEN ? AND ? AND o.status <> "cancelled"
             ORDER BY o.order_date DESC, o.id DESC'
        );
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        $total = array_sum(array_map(fn ($r) => (float) $r['total_amount'], $rows));
        $collected = array_sum(array_map(fn ($r) => (float) $r['amount_paid'], $rows));

        $this->view('reports/table', [
            'pageTitle'   => 'Sales summary',
            'heading'     => 'Sales summary',
            'showRange'   => true,
            'from'        => $from,
            'to'          => $to,
            'summaryCards'=> [
                ['label' => 'Sales (orders)', 'value' => money($total)],
                ['label' => 'Collected', 'value' => money($collected)],
                ['label' => 'Outstanding', 'value' => money($total - $collected)],
                ['label' => 'Orders', 'value' => (string) count($rows)],
            ],
            'columns'     => [
                ['label' => 'Order', 'key' => 'order_number'],
                ['label' => 'Date', 'key' => 'order_date', 'type' => 'date'],
                ['label' => 'Customer', 'key' => 'customer_name'],
                ['label' => 'Total', 'key' => 'total_amount', 'type' => 'money', 'align' => 'end'],
                ['label' => 'Paid', 'key' => 'amount_paid', 'type' => 'money', 'align' => 'end'],
                ['label' => 'Status', 'key' => 'status', 'type' => 'badge'],
            ],
            'rows'        => $rows,
        ]);
    }

    public function orders(): void
    {
        [$from, $to] = $this->range();
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT o.*, c.name AS customer_name, s.name AS channel_name FROM orders o
             LEFT JOIN customers c ON c.id = o.customer_id
             LEFT JOIN sales_channels s ON s.id = o.sales_channel_id
             WHERE o.order_date BETWEEN ? AND ? ORDER BY o.order_date DESC'
        );
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
        }
        $cards = [['label' => 'Total orders', 'value' => (string) count($rows)]];
        foreach ($counts as $status => $count) {
            $cards[] = ['label' => status_label($status), 'value' => (string) $count];
        }

        $this->view('reports/table', [
            'pageTitle' => 'Order summary', 'heading' => 'Order summary',
            'showRange' => true, 'from' => $from, 'to' => $to,
            'summaryCards' => $cards,
            'columns' => [
                ['label' => 'Order', 'key' => 'order_number'],
                ['label' => 'Date', 'key' => 'order_date', 'type' => 'date'],
                ['label' => 'Customer', 'key' => 'customer_name'],
                ['label' => 'Channel', 'key' => 'channel_name'],
                ['label' => 'Total', 'key' => 'total_amount', 'type' => 'money', 'align' => 'end'],
                ['label' => 'Status', 'key' => 'status', 'type' => 'badge'],
            ],
            'rows' => $rows,
        ]);
    }

    public function production(): void
    {
        [$from, $to] = $this->range();
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT pj.*, oi.product_name, o.order_number FROM production_jobs pj
             JOIN order_items oi ON oi.id = pj.order_item_id
             JOIN orders o ON o.id = oi.order_id
             WHERE DATE(pj.created_at) BETWEEN ? AND ? ORDER BY pj.id DESC'
        );
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
        }
        $cards = [['label' => 'Jobs', 'value' => (string) count($rows)]];
        foreach ($counts as $status => $count) {
            $cards[] = ['label' => status_label($status), 'value' => (string) $count];
        }

        $this->view('reports/table', [
            'pageTitle' => 'Production summary', 'heading' => 'Production summary',
            'showRange' => true, 'from' => $from, 'to' => $to,
            'summaryCards' => $cards,
            'columns' => [
                ['label' => 'Job', 'key' => 'job_reference'],
                ['label' => 'Order', 'key' => 'order_number'],
                ['label' => 'Product', 'key' => 'product_name'],
                ['label' => 'Qty', 'key' => 'quantity', 'type' => 'qty', 'align' => 'end'],
                ['label' => 'Status', 'key' => 'status', 'type' => 'badge'],
                ['label' => 'Started', 'key' => 'start_date', 'type' => 'date'],
                ['label' => 'Completed', 'key' => 'completion_date', 'type' => 'date'],
            ],
            'rows' => $rows,
        ]);
    }

    public function stock(): void
    {
        $pdo = Database::connection();
        $rows = $pdo->query(
            'SELECT m.id, m.name, m.min_stock, m.cost_per_unit, c.name AS category_name, u.abbreviation AS unit_abbr
             FROM materials m
             LEFT JOIN material_categories c ON c.id = m.category_id
             LEFT JOIN units u ON u.id = m.unit_id
             WHERE m.is_active = 1 ORDER BY m.name'
        )->fetchAll();

        $stockMap = StockService::stockMap();
        $low = 0;
        foreach ($rows as &$row) {
            $row['on_hand'] = $stockMap[(int) $row['id']] ?? 0.0;
            $row['reserved'] = StockService::reserved((int) $row['id']);
            $row['available'] = $row['on_hand'] - $row['reserved'];
            $row['stock_state'] = $row['on_hand'] < (float) $row['min_stock'] ? 'low' : 'ok';
            if ($row['stock_state'] === 'low') { $low++; }
        }
        unset($row);

        $this->view('reports/table', [
            'pageTitle' => 'Material stock summary', 'heading' => 'Material stock summary',
            'showRange' => false,
            'summaryCards' => [
                ['label' => 'Materials', 'value' => (string) count($rows)],
                ['label' => 'Low stock', 'value' => (string) $low],
            ],
            'columns' => [
                ['label' => 'Material', 'key' => 'name'],
                ['label' => 'Category', 'key' => 'category_name'],
                ['label' => 'Unit', 'key' => 'unit_abbr'],
                ['label' => 'On hand', 'key' => 'on_hand', 'type' => 'qty', 'align' => 'end'],
                ['label' => 'Reserved', 'key' => 'reserved', 'type' => 'qty', 'align' => 'end'],
                ['label' => 'Available', 'key' => 'available', 'type' => 'qty', 'align' => 'end'],
                ['label' => 'Minimum', 'key' => 'min_stock', 'type' => 'qty', 'align' => 'end'],
                ['label' => 'State', 'key' => 'stock_state', 'type' => 'badge'],
            ],
            'rows' => $rows,
        ]);
    }

    public function incomeExpenses(): void
    {
        [$from, $to] = $this->range();
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT t.*, a.name AS account_name FROM financial_transactions t
             JOIN financial_accounts a ON a.id = t.account_id
             WHERE t.is_void = 0 AND t.transaction_date BETWEEN ? AND ?
               AND t.transaction_type NOT IN ('transfer_in','transfer_out')
             ORDER BY t.transaction_date DESC, t.id DESC"
        );
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        $moneyIn = 0.0;
        $moneyOut = 0.0;
        foreach ($rows as $row) {
            if (in_array($row['transaction_type'], FinanceService::INFLOW_TYPES, true)) {
                $moneyIn += (float) $row['amount'];
            } else {
                $moneyOut += (float) $row['amount'];
            }
        }

        $this->view('reports/table', [
            'pageTitle' => 'Income and expenses', 'heading' => 'Income and expenses',
            'showRange' => true, 'from' => $from, 'to' => $to,
            'summaryCards' => [
                ['label' => 'Money in', 'value' => money($moneyIn)],
                ['label' => 'Money out', 'value' => money($moneyOut)],
                ['label' => 'Net', 'value' => money($moneyIn - $moneyOut)],
            ],
            'columns' => [
                ['label' => 'Date', 'key' => 'transaction_date', 'type' => 'date'],
                ['label' => 'Type', 'key' => 'transaction_type', 'type' => 'label'],
                ['label' => 'Account', 'key' => 'account_name'],
                ['label' => 'Description', 'key' => 'description'],
                ['label' => 'Amount', 'key' => 'amount', 'type' => 'money', 'align' => 'end'],
            ],
            'rows' => $rows,
        ]);
    }

    public function debts(): void
    {
        $pdo = Database::connection();
        $rows = $pdo->query(
            "SELECT d.*, (d.outstanding_balance > 0 AND d.due_date IS NOT NULL AND d.due_date < CURDATE()) AS is_overdue
             FROM debts d WHERE d.status IN ('active','overdue') ORDER BY d.due_date IS NULL, d.due_date"
        )->fetchAll();

        $outstanding = array_sum(array_map(fn ($r) => (float) $r['outstanding_balance'], $rows));
        $overdue = array_sum(array_map(fn ($r) => $r['is_overdue'] ? (float) $r['outstanding_balance'] : 0, $rows));

        $this->view('reports/table', [
            'pageTitle' => 'Outstanding debts', 'heading' => 'Outstanding debts',
            'showRange' => false,
            'summaryCards' => [
                ['label' => 'Outstanding', 'value' => money($outstanding)],
                ['label' => 'Overdue', 'value' => money($overdue)],
                ['label' => 'Open debts', 'value' => (string) count($rows)],
            ],
            'columns' => [
                ['label' => 'Creditor', 'key' => 'creditor_name'],
                ['label' => 'Debt date', 'key' => 'debt_date', 'type' => 'date'],
                ['label' => 'Due date', 'key' => 'due_date', 'type' => 'date'],
                ['label' => 'Original', 'key' => 'original_amount', 'type' => 'money', 'align' => 'end'],
                ['label' => 'Outstanding', 'key' => 'outstanding_balance', 'type' => 'money', 'align' => 'end'],
                ['label' => 'Status', 'key' => 'status', 'type' => 'badge'],
            ],
            'rows' => $rows,
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function range(): array
    {
        $from = (string) $this->query('from', date('Y-m-01'));
        $to = (string) $this->query('to', today());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $to = today(); }
        return [$from, $to];
    }
}

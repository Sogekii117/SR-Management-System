<?php

namespace Modules\Dashboard\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\StockService;

class DashboardController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();

        $activeOrders = (int) $pdo->query(
            "SELECT COUNT(*) FROM orders WHERE status IN ('pending','confirmed')"
        )->fetchColumn();

        $awaitingProduction = (int) $pdo->query(
            "SELECT COUNT(*) FROM production_jobs WHERE status = 'not_started'"
        )->fetchColumn();

        $inProduction = (int) $pdo->query(
            "SELECT COUNT(*) FROM production_jobs WHERE status = 'in_progress'"
        )->fetchColumn();

        $unpaid = $pdo->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount - amount_paid), 0) AS amount
             FROM orders WHERE status <> 'cancelled' AND amount_paid = 0 AND total_amount > 0"
        )->fetch();

        $partial = $pdo->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount - amount_paid), 0) AS amount
             FROM orders WHERE status <> 'cancelled' AND amount_paid > 0 AND amount_paid < total_amount"
        )->fetch();

        $stockMap = StockService::stockMap();
        $materials = $pdo->query(
            "SELECT id, name, min_stock FROM materials WHERE is_active = 1 ORDER BY name"
        )->fetchAll();
        $lowStock = [];
        foreach ($materials as $material) {
            $onHand = $stockMap[(int) $material['id']] ?? 0.0;
            if ($onHand < (float) $material['min_stock']) {
                $lowStock[] = $material + ['on_hand' => $onHand];
            }
        }

        $recentOrders = $pdo->query(
            "SELECT o.*, c.name AS customer_name
             FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
             ORDER BY o.id DESC LIMIT 6"
        )->fetchAll();

        $recentTransactions = $pdo->query(
            "SELECT t.*, a.name AS account_name
             FROM financial_transactions t JOIN financial_accounts a ON a.id = t.account_id
             WHERE t.is_void = 0 ORDER BY t.id DESC LIMIT 6"
        )->fetchAll();

        $this->view('dashboard/index', [
            'pageTitle' => 'Overview',
            'activeOrders' => $activeOrders,
            'awaitingProduction' => $awaitingProduction,
            'inProduction' => $inProduction,
            'unpaid' => $unpaid,
            'partial' => $partial,
            'lowStock' => $lowStock,
            'recentOrders' => $recentOrders,
            'recentTransactions' => $recentTransactions,
        ]);
    }
}

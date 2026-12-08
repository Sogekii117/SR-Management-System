<?php

namespace Modules\Purchasing\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Services\NumberGenerator;
use App\Services\PurchaseReceiptService;
use App\Services\PurchaseService;
use App\Services\StockService;
use App\Services\SupplierPaymentService;
use App\Services\UnitConverter;

class PurchasingController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();
        $status = (string) $this->query('status', '');
        $search = trim((string) $this->query('q', ''));

        $counts = ['draft' => 0, 'ordered' => 0, 'partial' => 0, 'received' => 0, 'cancelled' => 0];
        foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM purchase_orders GROUP BY status')->fetchAll() as $row) {
            $counts[$row['status']] = (int) $row['c'];
        }

        $sql = 'SELECT po.*, s.name AS supplier_name,
                    (SELECT COUNT(*) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS item_count,
                    (SELECT COALESCE(SUM(quantity_ordered), 0) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS ordered_qty,
                    (SELECT COALESCE(SUM(quantity_received), 0) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS received_qty
                FROM purchase_orders po
                LEFT JOIN suppliers s ON s.id = po.supplier_id
                WHERE 1 = 1';
        $params = [];
        if (in_array($status, array_keys($counts), true)) {
            $sql .= ' AND po.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $sql .= ' AND (po.po_number LIKE ? OR s.name LIKE ? OR EXISTS (
                        SELECT 1 FROM purchase_order_items i JOIN materials m ON m.id = i.material_id
                        WHERE i.purchase_order_id = po.id AND m.name LIKE ?))';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }
        $sql .= " ORDER BY FIELD(po.status, 'ordered', 'partial', 'draft', 'received', 'cancelled'),
                  (po.expected_date IS NULL), po.expected_date, po.id DESC LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll();

        $today = today();
        foreach ($orders as &$order) {
            $order['progress'] = (float) $order['ordered_qty'] > 0
                ? min(100, round((float) $order['received_qty'] / (float) $order['ordered_qty'] * 100)) : 0;
            $order['is_overdue'] = !empty($order['expected_date'])
                && $order['expected_date'] < $today
                && in_array($order['status'], ['ordered', 'partial'], true);
        }
        unset($order);

        $this->view('purchasing/index', [
            'pageTitle' => 'Purchase orders',
            'orders'    => $orders,
            'counts'    => $counts,
            'status'    => $status,
            'search'    => $search,
            'subnav'    => $this->subnav('purchasing'),
        ]);
    }

    public function create(): void
    {
        $pdo = Database::connection();
        $prefillIds = array_values(array_filter(array_map('intval', explode(',', (string) $this->query('prefill', '')))));
        $prefillItems = [];
        foreach ($prefillIds as $materialId) {
            $stmt = $pdo->prepare('SELECT m.*, u.abbreviation AS unit_abbr FROM materials m LEFT JOIN units u ON u.id = m.unit_id WHERE m.id = ? AND m.is_active = 1');
            $stmt->execute([$materialId]);
            $material = $stmt->fetch();
            if (!$material) {
                continue;
            }
            $summary = StockService::summary($materialId);
            $suggestedPrice = $pdo->prepare(
                'SELECT sm.last_price FROM supplier_materials sm WHERE sm.material_id = ? AND sm.last_price IS NOT NULL ORDER BY sm.updated_at DESC LIMIT 1'
            );
            $suggestedPrice->execute([$materialId]);
            $lastPrice = $suggestedPrice->fetchColumn();
            $prefillItems[] = [
                'material_id' => $materialId,
                'material_name' => $material['name'],
                'unit_id' => (int) $material['unit_id'],
                'unit_abbr' => $material['unit_abbr'] ?? '',
                'quantity' => $summary['shortage'] > 0 ? $summary['shortage'] : max(0, $summary['min_stock'] - $summary['physical']),
                'unit_cost' => $lastPrice !== false ? (float) $lastPrice : (float) $material['cost_per_unit'],
            ];
        }

        $this->view('purchasing/create', [
            'pageTitle' => 'New purchase order',
            'suppliers' => $this->suppliers(),
            'materials' => $this->materials(),
            'units'     => $pdo->query('SELECT * FROM units ORDER BY name')->fetchAll(),
            'materialMeta' => $this->materialMeta(),
            'prefillItems' => $prefillItems,
            'subnav'    => $this->subnav('purchasing'),
        ]);
    }

    public function store(): void
    {
        $validator = (new Validator($_POST))
            ->required('order_date', 'Order date')
            ->date('order_date', 'Order date')
            ->date('expected_date', 'Expected date')
            ->numeric('shipping_cost', 'Shipping / other charges')
            ->numeric('discount_amount', 'Discount')
            ->minValue('shipping_cost', 0, 'Shipping / other charges')
            ->minValue('discount_amount', 0, 'Discount');
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('purchasing/create');
        }

        $action = (string) $this->post('action', 'draft');
        $materialIds = is_array($_POST['material_id'] ?? null) ? $_POST['material_id'] : [];
        $unitIds = is_array($_POST['unit_id'] ?? null) ? $_POST['unit_id'] : [];
        $quantities = is_array($_POST['quantity'] ?? null) ? $_POST['quantity'] : [];
        $prices = is_array($_POST['unit_cost'] ?? null) ? $_POST['unit_cost'] : [];
        $lines = [];
        foreach ($materialIds as $index => $materialId) {
            $materialId = (int) $materialId;
            $quantity = (float) ($quantities[$index] ?? 0);
            if ($materialId <= 0 || $quantity <= 0) {
                continue;
            }
            $lines[] = [
                'material_id' => $materialId,
                'unit_id' => (int) ($unitIds[$index] ?? 0),
                'quantity' => $quantity,
                'unit_cost' => (float) ($prices[$index] ?? 0),
            ];
        }
        if ($action === 'place' && empty($lines)) {
            Flash::set('danger', 'Add at least one material before placing the order.');
            $this->redirect('purchasing/create');
        }

        try {
            $poId = Database::transaction(function () use ($lines, $action) {
                $pdo = Database::connection();
                $number = NumberGenerator::next('PO', 'purchase_orders', 'po_number');
                $pdo->prepare(
                    'INSERT INTO purchase_orders (po_number, supplier_id, order_date, expected_date, status, notes,
                        shipping_cost, discount_amount, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $number,
                    (int) ($_POST['supplier_id'] ?? 0) ?: null,
                    $this->input('order_date'),
                    $this->input('expected_date') ?: null,
                    'draft',
                    $this->input('notes') ?: null,
                    max(0, (float) $this->post('shipping_cost', 0)),
                    max(0, (float) $this->post('discount_amount', 0)),
                    Auth::id(),
                ]);
                $id = (int) $pdo->lastInsertId();
                foreach ($lines as $line) {
                    PurchaseService::addItem($id, $line['material_id'], $line['unit_id'], $line['quantity'], $line['unit_cost'], Auth::id());
                }
                if ($action === 'place') {
                    PurchaseService::place($id);
                }
                return $id;
            });
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('purchasing/create');
        }

        ActivityLog::record('purchase_order_created', 'purchase_order', $poId);
        Flash::set('success', $action === 'place' ? 'Purchase order placed.' : 'Draft purchase order saved.');
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $order = $this->findPo((int) $this->query('id'));
        if (!$order) {
            Flash::set('danger', 'Purchase order not found.');
            $this->redirect('purchasing');
        }

        $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = ?');
        $stmt->execute([(int) $order['supplier_id']]);
        $supplier = $stmt->fetch() ?: null;

        $itemsStmt = $pdo->prepare(
            'SELECT poi.*, m.name AS material_name, m.unit_id AS material_unit_id,
                    mu.abbreviation AS material_unit_abbr, ou.abbreviation AS order_unit_abbr
             FROM purchase_order_items poi
             JOIN materials m ON m.id = poi.material_id
             LEFT JOIN units mu ON mu.id = m.unit_id
             LEFT JOIN units ou ON ou.id = poi.unit_id
             WHERE poi.purchase_order_id = ? ORDER BY poi.id'
        );
        $itemsStmt->execute([$order['id']]);
        $items = $itemsStmt->fetchAll();
        $orderedQty = 0.0;
        $receivedQty = 0.0;
        foreach ($items as &$item) {
            $item['remaining'] = max(0, (float) $item['quantity_ordered'] - (float) $item['quantity_received']);
            $orderedQty += (float) $item['quantity_ordered'];
            $receivedQty += (float) $item['quantity_received'];
            $factor = $item['unit_factor'] !== null
                ? (float) $item['unit_factor']
                : UnitConverter::factor((int) $item['material_id'], (int) ($item['unit_id'] ?: $item['material_unit_id']), (int) $item['material_unit_id']);
            $item['conversion_ok'] = $factor !== null;
            $item['stock_remaining'] = $factor !== null ? $item['remaining'] * $factor : null;
        }
        unset($item);

        $receiptsStmt = $pdo->prepare(
            'SELECT pr.*, u.name AS user_name FROM purchase_receipts pr
             LEFT JOIN users u ON u.id = pr.created_by
             WHERE pr.purchase_order_id = ? ORDER BY pr.id DESC'
        );
        $receiptsStmt->execute([$order['id']]);
        $receipts = $receiptsStmt->fetchAll();
        $receiptItemsStmt = $pdo->prepare(
            'SELECT pri.*, m.name AS material_name, u.abbreviation AS unit_abbr, su.abbreviation AS stock_unit_abbr
             FROM purchase_receipt_items pri
             JOIN materials m ON m.id = pri.material_id
             LEFT JOIN units u ON u.id = pri.unit_id
             LEFT JOIN units su ON su.id = m.unit_id
             WHERE pri.purchase_receipt_id = ? ORDER BY pri.id'
        );
        foreach ($receipts as &$receipt) {
            $receiptItemsStmt->execute([$receipt['id']]);
            $receipt['items'] = $receiptItemsStmt->fetchAll();
        }
        unset($receipt);

        $paymentsStmt = $pdo->prepare(
            'SELECT sp.*, fa.name AS account_name, u.name AS user_name, vu.name AS voided_by_name
             FROM supplier_payments sp
             LEFT JOIN financial_accounts fa ON fa.id = sp.account_id
             LEFT JOIN users u ON u.id = sp.created_by
             LEFT JOIN users vu ON vu.id = sp.voided_by
             WHERE sp.purchase_order_id = ? ORDER BY sp.id DESC'
        );
        $paymentsStmt->execute([$order['id']]);
        $payments = $paymentsStmt->fetchAll();
        $paid = 0.0;
        foreach ($payments as $payment) {
            if ((int) $payment['is_void'] === 0) {
                $paid += (float) $payment['amount'];
            }
        }
        $outstanding = round((float) $order['total_amount'] - $paid, 2);

        $this->view('purchasing/show', [
            'pageTitle' => 'PO ' . $order['po_number'],
            'order'     => $order,
            'supplier'  => $supplier,
            'items'     => $items,
            'orderedQty'=> $orderedQty,
            'receivedQty' => $receivedQty,
            'receipts'  => $receipts,
            'payments'  => $payments,
            'paid'      => $paid,
            'outstanding' => $outstanding,
            'materials' => $this->materials(),
            'units'     => $pdo->query('SELECT * FROM units ORDER BY name')->fetchAll(),
            'suppliers' => $this->suppliers(),
            'materialMeta' => $this->materialMeta(),
            'accounts'  => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'receiptToken' => bin2hex(random_bytes(16)),
            'paymentToken' => bin2hex(random_bytes(16)),
            'subnav'    => $this->subnav('purchasing'),
        ]);
    }

    public function updateHeader(): void
    {
        $poId = (int) $this->post('id');
        $validator = (new Validator($_POST))
            ->required('order_date', 'Order date')
            ->date('order_date', 'Order date')
            ->date('expected_date', 'Expected date')
            ->numeric('shipping_cost', 'Shipping / other charges')
            ->numeric('discount_amount', 'Discount')
            ->minValue('shipping_cost', 0, 'Shipping / other charges')
            ->minValue('discount_amount', 0, 'Discount');
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('purchasing/view', ['id' => $poId]);
        }
        try {
            PurchaseService::updateHeader($poId, [
                'supplier_id' => (int) ($_POST['supplier_id'] ?? 0),
                'order_date' => $this->input('order_date'),
                'expected_date' => $this->input('expected_date'),
                'notes' => $this->input('notes'),
                'shipping_cost' => (float) $this->post('shipping_cost', 0),
                'discount_amount' => (float) $this->post('discount_amount', 0),
            ]);
            ActivityLog::record('purchase_order_updated', 'purchase_order', $poId);
            Flash::set('success', 'Purchase order updated.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function addItem(): void
    {
        $poId = (int) $this->post('purchase_order_id');
        try {
            PurchaseService::addItem(
                $poId,
                (int) $this->post('material_id'),
                (int) ($this->post('unit_id') ?: 0),
                (float) ($_POST['quantity'] ?? 0),
                (float) ($_POST['unit_cost'] ?? 0),
                Auth::id()
            );
            ActivityLog::record('purchase_item_added', 'purchase_order', $poId);
            Flash::set('success', 'Item added to the purchase order.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function updateItem(): void
    {
        $itemId = (int) $this->post('id');
        $poId = (int) $this->post('purchase_order_id');
        try {
            PurchaseService::updateItem($itemId, (float) ($_POST['quantity'] ?? 0), (float) ($_POST['unit_cost'] ?? 0));
            ActivityLog::record('purchase_item_updated', 'purchase_order', $poId);
            Flash::set('success', 'Purchase order line updated.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function deleteItem(): void
    {
        $itemId = (int) $this->post('id');
        try {
            $poId = PurchaseService::removeItem($itemId);
            ActivityLog::record('purchase_item_deleted', 'purchase_order', $poId);
            Flash::set('success', 'Item removed.');
            $this->redirect('purchasing/view', ['id' => $poId]);
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('purchasing/view', ['id' => (int) $this->post('purchase_order_id')]);
        }
    }

    public function place(): void
    {
        $poId = (int) $this->post('id');
        try {
            PurchaseService::place($poId);
            ActivityLog::record('purchase_order_placed', 'purchase_order', $poId);
            Flash::set('success', 'Purchase order marked as ordered.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function cancel(): void
    {
        $poId = (int) $this->post('id');
        try {
            PurchaseService::cancel($poId, $this->input('reason'));
            ActivityLog::record('purchase_order_cancelled', 'purchase_order', $poId, $this->input('reason'));
            Flash::set('success', 'Purchase order cancelled. Received materials and history are kept.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function receive(): void
    {
        $this->redirect('purchasing/view', ['id' => (int) $this->query('id')]);
    }

    public function receiveStore(): void
    {
        $poId = (int) $this->post('purchase_order_id');
        $order = $this->findPo($poId);
        if (!$order) {
            Flash::set('danger', 'Purchase order not found.');
            $this->redirect('purchasing');
        }
        $receivedInput = is_array($_POST['received'] ?? null) ? $_POST['received'] : [];

        try {
            $receiptId = PurchaseReceiptService::receive(
                $poId,
                $receivedInput,
                $this->input('received_date') ?: today(),
                $this->input('notes') ?: null,
                (string) $this->input('submission_token'),
                Auth::id()
            );
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('purchasing/view', ['id' => $poId]);
        }

        ActivityLog::record('purchase_received', 'purchase_order', $poId, 'Receipt #' . $receiptId);
        Flash::set('success', 'Stock received and inventory movements recorded (converted to each material\'s stock unit).');
        $this->redirect('purchasing/view', ['id' => $poId]);
    }

    public function paymentStore(): void
    {
        $poId = (int) $this->post('purchase_order_id');
        $supplierId = (int) $this->post('supplier_id');
        $po = $poId > 0 ? $this->findPo($poId) : null;
        if ($po) {
            $supplierId = (int) $po['supplier_id'];
        }
        if ($supplierId <= 0) {
            Flash::set('danger', 'Choose a supplier before recording a payment.');
            $this->redirect($poId > 0 ? 'purchasing/view' : 'suppliers', $poId > 0 ? ['id' => $poId] : []);
        }
        try {
            $paymentId = SupplierPaymentService::record(
                $supplierId,
                $poId ?: null,
                (int) $this->post('account_id'),
                (float) ($_POST['amount'] ?? 0),
                $this->input('payment_date') ?: today(),
                $this->input('payment_method') ?: null,
                $this->input('reference') ?: null,
                $this->input('notes') ?: null,
                (string) $this->input('submission_token'),
                Auth::id()
            );
            ActivityLog::record('supplier_payment', 'supplier_payment', $paymentId, money((float) ($_POST['amount'] ?? 0)));
            Flash::set('success', 'Supplier payment recorded once as a money movement.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $this->redirect($poId > 0 ? 'purchasing/view' : 'suppliers/view', $poId > 0 ? ['id' => $poId] : ['id' => $supplierId]);
    }

    public function paymentVoid(): void
    {
        $paymentId = (int) $this->post('id');
        $poId = (int) $this->post('purchase_order_id');
        $supplierId = (int) $this->post('supplier_id');
        try {
            SupplierPaymentService::void($paymentId, $this->input('reason'), Auth::id());
            ActivityLog::record('supplier_payment_void', 'supplier_payment', $paymentId, $this->input('reason'));
            Flash::set('success', 'Supplier payment voided. The money ledger keeps its history.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        if ($poId > 0) {
            $this->redirect('purchasing/view', ['id' => $poId]);
        }
        $this->redirect('suppliers/view', ['id' => $supplierId]);
    }

    public function history(): void
    {
        $pdo = Database::connection();
        $materialId = (int) $this->query('material_id', 0);

        $sql = 'SELECT poi.*, po.po_number, po.order_date, po.status AS po_status, po.expected_date,
                       s.name AS supplier_name, m.name AS current_material_name, m.unit_id AS material_unit_id,
                       mu.abbreviation AS material_unit_abbr, ou.abbreviation AS order_unit_abbr
                FROM purchase_order_items poi
                JOIN purchase_orders po ON po.id = poi.purchase_order_id
                JOIN materials m ON m.id = poi.material_id
                LEFT JOIN suppliers s ON s.id = po.supplier_id
                LEFT JOIN units mu ON mu.id = m.unit_id
                LEFT JOIN units ou ON ou.id = poi.unit_id
                WHERE po.status IN (\'ordered\', \'partial\', \'received\')';
        $params = [];
        if ($materialId > 0) {
            $sql .= ' AND poi.material_id = ?';
            $params[] = $materialId;
        }
        $sql .= ' ORDER BY po.order_date DESC, poi.id DESC LIMIT 1000';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $stats = [];
        foreach ($rows as &$row) {
            $factor = $row['unit_factor'] !== null
                ? (float) $row['unit_factor']
                : UnitConverter::factor((int) $row['material_id'], (int) ($row['unit_id'] ?: $row['material_unit_id']), (int) $row['material_unit_id']);
            $row['normalized_price'] = $factor !== null && $factor > 0 ? (float) $row['unit_cost'] / $factor : null;
            $row['material_name'] = $row['material_name_snapshot'] ?: $row['current_material_name'];

            if ($row['normalized_price'] !== null) {
                $key = (int) $row['material_id'];
                $stats[$key] ??= ['material_name' => $row['material_name'], 'prices' => [], 'stock_unit_abbr' => $row['material_unit_abbr'] ?? ''];
                $stats[$key]['prices'][] = $row['normalized_price'];
            }
        }
        unset($row);
        foreach ($stats as &$stat) {
            $prices = $stat['prices'];
            $stat['last'] = $prices[0] ?? null;
            $stat['previous'] = $prices[1] ?? null;
            $stat['lowest'] = $prices ? min($prices) : null;
            $stat['highest'] = $prices ? max($prices) : null;
            $stat['count'] = count($prices);
        }
        unset($stat);

        $this->view('purchasing/history', [
            'pageTitle' => 'Purchase history',
            'rows'      => $rows,
            'stats'     => $stats,
            'materials' => $this->materials(false),
            'materialId'=> $materialId,
            'subnav'    => $this->subnav('history'),
        ]);
    }

    public function replenishment(): void
    {
        $pdo = Database::connection();
        $materials = $pdo->query(
            'SELECT m.*, u.abbreviation AS unit_abbr FROM materials m
             LEFT JOIN units u ON u.id = m.unit_id WHERE m.is_active = 1 ORDER BY m.name'
        )->fetchAll();
        foreach ($materials as &$material) {
            $summary = StockService::summary((int) $material['id']);
            $material = array_merge($material, $summary);
            $material['needs'] = $summary['is_low'] || $summary['is_short'] || $summary['available'] < $summary['min_stock'];
            $material['suggested_qty'] = max($summary['shortage'], max(0, $summary['min_stock'] - $summary['physical']));
        }
        unset($material);
        usort($materials, static fn (array $a, array $b): int => [$b['needs'], $b['is_short'], $a['name']] <=> [$a['needs'], $a['is_short'], $b['name']]);

        $this->view('purchasing/replenishment', [
            'pageTitle' => 'Replenishment',
            'materials' => $materials,
            'subnav'    => $this->subnav('replenishment'),
        ]);
    }

    public function replenish(): void
    {
        $ids = array_values(array_filter(array_map('intval', is_array($_POST['material_ids'] ?? null) ? $_POST['material_ids'] : [])));
        if (empty($ids)) {
            Flash::set('warning', 'Select at least one material to add to a purchase order.');
            $this->redirect('purchasing/replenishment');
        }
        $this->redirect('purchasing/create', ['prefill' => implode(',', $ids)]);
    }

    private function findPo(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM purchase_orders WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    private function suppliers(): array
    {
        return Database::connection()->query(
            'SELECT id, name, shopee_url, tiktok_url, website_url FROM suppliers WHERE is_active = 1 ORDER BY name'
        )->fetchAll();
    }

    private function materials(bool $activeOnly = true): array
    {
        $sql = 'SELECT m.id, m.name, m.unit_id, m.cost_per_unit, u.abbreviation AS unit_abbr FROM materials m
                LEFT JOIN units u ON u.id = m.unit_id';
        if ($activeOnly) {
            $sql .= ' WHERE m.is_active = 1';
        }
        return Database::connection()->query($sql . ' ORDER BY m.name')->fetchAll();
    }

    /** Per-material unit info plus the suppliers that previously supplied it. */
    private function materialMeta(): array
    {
        $pdo = Database::connection();
        $meta = [];
        foreach ($pdo->query('SELECT m.id, m.unit_id, m.cost_per_unit, u.abbreviation AS unit_abbr FROM materials m LEFT JOIN units u ON u.id = m.unit_id')->fetchAll() as $row) {
            $meta[(int) $row['id']] = [
                'unit_id' => (int) $row['unit_id'],
                'unit_abbr' => $row['unit_abbr'] ?? '',
                'cost' => (float) $row['cost_per_unit'],
                'suppliers' => [],
            ];
        }
        $rows = $pdo->query(
            'SELECT sm.material_id, sm.last_price, sm.purchase_unit_id, s.id AS supplier_id, s.name AS supplier_name,
                    u.abbreviation AS unit_abbr
             FROM supplier_materials sm
             JOIN suppliers s ON s.id = sm.supplier_id
             LEFT JOIN units u ON u.id = sm.purchase_unit_id
             WHERE sm.is_active = 1 AND s.is_active = 1
             ORDER BY s.name'
        )->fetchAll();
        foreach ($rows as $row) {
            $key = (int) $row['material_id'];
            if (!isset($meta[$key])) {
                continue;
            }
            $meta[$key]['suppliers'][] = [
                'supplier_id' => (int) $row['supplier_id'],
                'supplier_name' => $row['supplier_name'],
                'last_price' => $row['last_price'] !== null ? (float) $row['last_price'] : null,
                'unit_id' => (int) $row['purchase_unit_id'],
                'unit_abbr' => $row['unit_abbr'] ?? '',
            ];
        }
        return $meta;
    }

    private function subnav(string $active): array
    {
        return [
            ['label' => 'Materials', 'route' => 'materials', 'active' => false],
            ['label' => 'Purchase orders', 'route' => 'purchasing', 'active' => $active === 'purchasing'],
            ['label' => 'Suppliers', 'route' => 'suppliers', 'active' => false],
            ['label' => 'Purchase history', 'route' => 'purchasing/history', 'active' => $active === 'history'],
            ['label' => 'Replenishment', 'route' => 'purchasing/replenishment', 'active' => $active === 'replenishment'],
        ];
    }
}

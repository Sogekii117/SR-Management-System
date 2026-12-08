<?php

namespace Modules\Purchasing\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Supplier;

class SuppliersController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();
        $search = trim((string) $this->query('q', ''));
        $status = (string) $this->query('status', 'active');

        $sql = 'SELECT s.*,
                    (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.id) AS po_count,
                    (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.id AND po.status IN (\'ordered\',\'partial\')) AS open_count
                FROM suppliers s WHERE 1 = 1';
        $params = [];
        if ($status === 'active') {
            $sql .= ' AND s.is_active = 1';
        } elseif ($status === 'archived') {
            $sql .= ' AND s.is_active = 0';
        }
        if ($search !== '') {
            $sql .= ' AND (s.name LIKE ? OR s.contact_person LIKE ? OR s.phone LIKE ? OR s.email LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY s.name';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $counts = [
            'active' => (int) $pdo->query('SELECT COUNT(*) FROM suppliers WHERE is_active = 1')->fetchColumn(),
            'archived' => (int) $pdo->query('SELECT COUNT(*) FROM suppliers WHERE is_active = 0')->fetchColumn(),
        ];

        $this->view('purchasing/suppliers', [
            'pageTitle' => 'Suppliers',
            'suppliers' => $stmt->fetchAll(),
            'search'    => $search,
            'status'    => $status,
            'counts'    => $counts,
            'subnav'    => $this->subnav('suppliers'),
        ]);
    }

    public function create(): void
    {
        $this->view('purchasing/supplier-form', [
            'pageTitle' => 'New supplier', 'supplier' => null, 'errors' => [], 'subnav' => $this->subnav('suppliers'),
        ]);
    }

    public function store(): void
    {
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('purchasing/supplier-form', [
                'pageTitle' => 'New supplier', 'supplier' => $_POST, 'errors' => $validator->errors(), 'subnav' => $this->subnav('suppliers'),
            ]);
            return;
        }
        $id = (new Supplier())->create([
            'name' => $this->input('name'),
            'contact_person' => $this->input('contact_person') ?: null,
            'phone' => $this->input('phone') ?: null,
            'email' => $this->input('email') ?: null,
            'address' => $this->input('address') ?: null,
            'shopee_url' => $this->normalizeUrl((string) $this->post('shopee_url', '')) ?: null,
            'tiktok_url' => $this->normalizeUrl((string) $this->post('tiktok_url', '')) ?: null,
            'website_url' => $this->normalizeUrl((string) $this->post('website_url', '')) ?: null,
            'notes' => $this->input('notes') ?: null,
            'is_active' => 1,
        ]);
        ActivityLog::record('supplier_created', 'supplier', $id, $this->input('name'));
        Flash::set('success', 'Supplier added.');
        $this->redirect('suppliers/view', ['id' => $id]);
    }

    public function edit(): void
    {
        $supplier = (new Supplier())->find((int) $this->query('id'));
        if (!$supplier) {
            Flash::set('danger', 'Supplier not found.');
            $this->redirect('suppliers');
        }
        $this->view('purchasing/supplier-form', [
            'pageTitle' => 'Edit supplier', 'supplier' => $supplier, 'errors' => [], 'subnav' => $this->subnav('suppliers'),
        ]);
    }

    public function update(): void
    {
        $id = (int) $this->post('id');
        $model = new Supplier();
        $supplier = $model->find($id);
        if (!$supplier) {
            Flash::set('danger', 'Supplier not found.');
            $this->redirect('suppliers');
        }
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('purchasing/supplier-form', [
                'pageTitle' => 'Edit supplier', 'supplier' => array_merge($supplier, $_POST), 'errors' => $validator->errors(), 'subnav' => $this->subnav('suppliers'),
            ]);
            return;
        }
        $model->update($id, [
            'name' => $this->input('name'),
            'contact_person' => $this->input('contact_person') ?: null,
            'phone' => $this->input('phone') ?: null,
            'email' => $this->input('email') ?: null,
            'address' => $this->input('address') ?: null,
            'shopee_url' => $this->normalizeUrl((string) $this->post('shopee_url', '')) ?: null,
            'tiktok_url' => $this->normalizeUrl((string) $this->post('tiktok_url', '')) ?: null,
            'website_url' => $this->normalizeUrl((string) $this->post('website_url', '')) ?: null,
            'notes' => $this->input('notes') ?: null,
        ]);
        ActivityLog::record('supplier_updated', 'supplier', $id);
        Flash::set('success', 'Supplier updated.');
        $this->redirect('suppliers/view', ['id' => $id]);
    }

    public function archive(): void
    {
        $id = (int) $this->post('id');
        $model = new Supplier();
        $supplier = $model->find($id);
        if ($supplier) {
            $newState = $supplier['is_active'] ? 0 : 1;
            $model->update($id, ['is_active' => $newState]);
            ActivityLog::record($newState ? 'supplier_restored' : 'supplier_archived', 'supplier', $id);
            Flash::set('success', $newState ? 'Supplier restored.' : 'Supplier archived. Its purchase history is kept.');
        }
        $this->redirect('suppliers/view', ['id' => $id]);
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $supplier = (new Supplier())->find((int) $this->query('id'));
        if (!$supplier) {
            Flash::set('danger', 'Supplier not found.');
            $this->redirect('suppliers');
        }

        $poStmt = $pdo->prepare(
            'SELECT po.*,
                (SELECT COALESCE(SUM(quantity_ordered), 0) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS ordered_qty,
                (SELECT COALESCE(SUM(quantity_received), 0) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS received_qty
             FROM purchase_orders po WHERE po.supplier_id = ? ORDER BY po.id DESC'
        );
        $poStmt->execute([$supplier['id']]);
        $orders = $poStmt->fetchAll();
        $openOrders = 0;
        foreach ($orders as $order) {
            if (in_array($order['status'], ['ordered', 'partial'], true)) {
                $openOrders++;
            }
        }

        $receivedValue = (float) $pdo->query(
            'SELECT COALESCE(SUM(COALESCE(pri.input_quantity, pri.quantity) * pri.unit_cost), 0)
             FROM purchase_receipt_items pri
             JOIN purchase_receipts pr ON pr.id = pri.purchase_receipt_id
             JOIN purchase_orders po ON po.id = pr.purchase_order_id
             WHERE po.supplier_id = ' . (int) $supplier['id']
        )->fetchColumn();

        $materialsStmt = $pdo->prepare(
            'SELECT sm.*, m.name AS material_name, m.unit_id AS material_unit_id, mu.abbreviation AS material_unit_abbr,
                    u.abbreviation AS purchase_unit_abbr
             FROM supplier_materials sm
             JOIN materials m ON m.id = sm.material_id
             LEFT JOIN units mu ON mu.id = m.unit_id
             LEFT JOIN units u ON u.id = sm.purchase_unit_id
             WHERE sm.supplier_id = ? ORDER BY m.name'
        );
        $materialsStmt->execute([$supplier['id']]);

        $recentStmt = $pdo->prepare(
            'SELECT poi.*, po.po_number, po.order_date, po.status AS po_status, m.name AS current_material_name,
                    ou.abbreviation AS order_unit_abbr
             FROM purchase_order_items poi
             JOIN purchase_orders po ON po.id = poi.purchase_order_id
             JOIN materials m ON m.id = poi.material_id
             LEFT JOIN units ou ON ou.id = poi.unit_id
             WHERE po.supplier_id = ? AND po.status <> \'draft\'
             ORDER BY po.order_date DESC, poi.id DESC LIMIT 15'
        );
        $recentStmt->execute([$supplier['id']]);

        $paymentsStmt = $pdo->prepare(
            'SELECT sp.*, fa.name AS account_name, po.po_number, u.name AS user_name, vu.name AS voided_by_name
             FROM supplier_payments sp
             LEFT JOIN financial_accounts fa ON fa.id = sp.account_id
             LEFT JOIN purchase_orders po ON po.id = sp.purchase_order_id
             LEFT JOIN users u ON u.id = sp.created_by
             LEFT JOIN users vu ON vu.id = sp.voided_by
             WHERE sp.supplier_id = ? ORDER BY sp.id DESC'
        );
        $paymentsStmt->execute([$supplier['id']]);
        $payments = $paymentsStmt->fetchAll();
        $paidTotal = 0.0;
        foreach ($payments as $payment) {
            if ((int) $payment['is_void'] === 0) {
                $paidTotal += (float) $payment['amount'];
            }
        }

        $this->view('purchasing/supplier-show', [
            'pageTitle' => 'Supplier · ' . $supplier['name'],
            'supplier' => $supplier,
            'orders' => $orders,
            'openOrders' => $openOrders,
            'receivedValue' => $receivedValue,
            'supplierMaterials' => $materialsStmt->fetchAll(),
            'recentPurchases' => $recentStmt->fetchAll(),
            'payments' => $payments,
            'paidTotal' => $paidTotal,
            'balance' => round($receivedValue - $paidTotal, 2),
            'materials' => $pdo->query('SELECT id, name, unit_id FROM materials WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'units' => $pdo->query('SELECT * FROM units ORDER BY name')->fetchAll(),
            'accounts' => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'paymentToken' => bin2hex(random_bytes(16)),
            'subnav' => $this->subnav('suppliers'),
        ]);
    }

    public function materialStore(): void
    {
        $supplierId = (int) $this->post('supplier_id');
        $materialId = (int) $this->post('material_id');
        if ($supplierId <= 0 || $materialId <= 0) {
            Flash::set('danger', 'Choose a supplier and a material.');
            $this->redirect('suppliers/view', ['id' => $supplierId]);
        }
        $unitId = (int) ($this->post('purchase_unit_id') ?: 0) ?: null;
        $lastPrice = trim((string) $this->post('last_price', ''));
        Database::connection()->prepare(
            'INSERT INTO supplier_materials (supplier_id, material_id, supplier_material_name, last_price, purchase_unit_id, notes)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE supplier_material_name = VALUES(supplier_material_name),
                 last_price = VALUES(last_price), purchase_unit_id = VALUES(purchase_unit_id), notes = VALUES(notes), is_active = 1'
        )->execute([
            $supplierId, $materialId,
            $this->input('supplier_material_name') ?: null,
            $lastPrice === '' ? null : (float) $lastPrice,
            $unitId,
            $this->input('notes') ?: null,
        ]);
        ActivityLog::record('supplier_material_saved', 'supplier', $supplierId, 'Material #' . $materialId);
        Flash::set('success', 'Material linked to this supplier.');
        $this->redirect('suppliers/view', ['id' => $supplierId]);
    }

    public function materialDelete(): void
    {
        $id = (int) $this->post('id');
        $supplierId = (int) $this->post('supplier_id');
        Database::connection()->prepare('DELETE FROM supplier_materials WHERE id = ?')->execute([$id]);
        ActivityLog::record('supplier_material_deleted', 'supplier', $supplierId);
        Flash::set('success', 'Supplier material link removed.');
        $this->redirect('suppliers/view', ['id' => $supplierId]);
    }

    private function validate(array $data): Validator
    {
        $validator = (new Validator($data))
            ->required('name', 'Supplier name')
            ->max('name', 150, 'Supplier name')
            ->email('email', 'Email');

        foreach (['shopee_url' => 'Shopee link', 'tiktok_url' => 'TikTok link', 'website_url' => 'Website'] as $field => $label) {
            $raw = trim((string) ($data[$field] ?? ''));
            if ($raw === '') {
                continue;
            }
            $normalized = $this->normalizeUrl($raw);
            if (!filter_var($normalized, FILTER_VALIDATE_URL) || mb_strlen($normalized) > 255) {
                $validator->add($field, $label . ' must be a valid URL.');
            }
        }
        return $validator;
    }

    private function normalizeUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $value)) {
            $value = 'https://' . $value;
        }
        return $value;
    }

    private function subnav(string $active): array
    {
        return [
            ['label' => 'Materials', 'route' => 'materials', 'active' => false],
            ['label' => 'Purchase orders', 'route' => 'purchasing', 'active' => false],
            ['label' => 'Suppliers', 'route' => 'suppliers', 'active' => $active === 'suppliers'],
            ['label' => 'Purchase history', 'route' => 'purchasing/history', 'active' => false],
            ['label' => 'Replenishment', 'route' => 'purchasing/replenishment', 'active' => false],
        ];
    }
}

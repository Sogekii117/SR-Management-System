<?php

namespace Modules\Customers\Controllers;

use App\Core\ActivityLog;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Customer;

class CustomerController extends Controller
{
    public function index(): void
    {
        $search = trim((string) $this->query('q', ''));
        $status = (string) $this->query('status', '');
        $pdo = Database::connection();

        $sql = "SELECT c.*,
                    COALESCE(agg.order_count, 0) AS order_count,
                    COALESCE(agg.total_purchase, 0) AS total_purchase,
                    COALESCE(agg.outstanding, 0) AS outstanding
                FROM customers c
                LEFT JOIN (
                    SELECT customer_id,
                           COUNT(*) AS order_count,
                           SUM(CASE WHEN status <> 'cancelled' THEN total_amount ELSE 0 END) AS total_purchase,
                           SUM(CASE WHEN status <> 'cancelled' THEN total_amount - amount_paid ELSE 0 END) AS outstanding
                    FROM orders
                    WHERE customer_id IS NOT NULL
                    GROUP BY customer_id
                ) agg ON agg.customer_id = c.id";
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(c.name LIKE ? OR c.contact_number LIKE ? OR c.email LIKE ? OR c.address LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($status === 'active') {
            $where[] = 'c.is_active = 1';
        } elseif ($status === 'archived') {
            $where[] = 'c.is_active = 0';
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY c.is_active DESC, c.name LIMIT 500';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $this->view('customers/index', [
            'pageTitle' => 'Customers',
            'customers' => $stmt->fetchAll(),
            'search'    => $search,
            'status'    => $status,
            'subnav'    => $this->subnav('customers'),
        ]);
    }

    public function create(): void
    {
        $this->view('customers/form', [
            'pageTitle' => 'New customer',
            'customer'  => null,
            'errors'    => [],
            'subnav'    => $this->subnav('customers'),
        ]);
    }

    public function store(): void
    {
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('customers/form', [
                'pageTitle' => 'New customer',
                'customer'  => $_POST,
                'errors'    => $validator->errors(),
                'subnav'    => $this->subnav('customers'),
            ]);
            return;
        }

        $id = (new Customer())->create([
            'name'           => $this->input('name'),
            'contact_number' => $this->input('contact_number') ?: null,
            'email'          => $this->input('email') ?: null,
            'address'        => $this->input('address') ?: null,
            'notes'          => $this->input('notes') ?: null,
            'is_active'      => 1,
        ]);

        ActivityLog::record('customer_created', 'customer', $id, $this->input('name'));
        Flash::set('success', 'Customer added.');
        $this->redirect('customers');
    }

    public function edit(): void
    {
        $customer = (new Customer())->find((int) $this->query('id'));
        if (!$customer) {
            Flash::set('danger', 'Customer not found.');
            $this->redirect('customers');
        }
        $this->view('customers/form', [
            'pageTitle' => 'Edit customer',
            'customer'  => $customer,
            'errors'    => [],
            'subnav'    => $this->subnav('customers'),
        ]);
    }

    public function update(): void
    {
        $id = (int) $this->post('id');
        $customerModel = new Customer();
        $customer = $customerModel->find($id);
        if (!$customer) {
            Flash::set('danger', 'Customer not found.');
            $this->redirect('customers');
        }

        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('customers/form', [
                'pageTitle' => 'Edit customer',
                'customer'  => array_merge($customer, $_POST),
                'errors'    => $validator->errors(),
                'subnav'    => $this->subnav('customers'),
            ]);
            return;
        }

        $customerModel->update($id, [
            'name'           => $this->input('name'),
            'contact_number' => $this->input('contact_number') ?: null,
            'email'          => $this->input('email') ?: null,
            'address'        => $this->input('address') ?: null,
            'notes'          => $this->input('notes') ?: null,
        ]);

        ActivityLog::record('customer_updated', 'customer', $id, $this->input('name'));
        Flash::set('success', 'Customer updated.');
        $this->redirect('customers');
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $customer = (new Customer())->find((int) $this->query('id'));
        if (!$customer) {
            Flash::set('danger', 'Customer not found.');
            $this->redirect('customers');
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 100'
        );
        $stmt->execute([$customer['id']]);

        $statsStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS order_count,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount ELSE 0 END), 0) AS total_purchase,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount - amount_paid ELSE 0 END), 0) AS outstanding,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_count
             FROM orders WHERE customer_id = ?"
        );
        $statsStmt->execute([$customer['id']]);

        $this->view('customers/show', [
            'pageTitle' => $customer['name'],
            'customer'  => $customer,
            'orders'    => $stmt->fetchAll(),
            'stats'     => $statsStmt->fetch(),
            'subnav'    => $this->subnav('customers'),
        ]);
    }

    public function archive(): void
    {
        $id = (int) $this->post('id');
        $model = new Customer();
        $customer = $model->find($id);
        if ($customer) {
            $model->update($id, ['is_active' => $customer['is_active'] ? 0 : 1]);
            ActivityLog::record('customer_toggled', 'customer', $id);
            Flash::set('success', $customer['is_active'] ? 'Customer archived.' : 'Customer restored.');
        }
        $this->redirect('customers');
    }

    private function validate(array $data): Validator
    {
        return (new Validator($data))
            ->required('name', 'Name')
            ->max('name', 150, 'Name')
            ->max('contact_number', 40, 'Contact number')
            ->max('address', 255, 'Address')
            ->email('email', 'Email');
    }

    private function subnav(string $active): array
    {
        return [
            ['label' => 'Orders', 'route' => 'orders', 'active' => $active === 'orders'],
            ['label' => 'Customers', 'route' => 'customers', 'active' => $active === 'customers'],
            ['label' => 'Products', 'route' => 'products', 'active' => $active === 'products'],
        ];
    }
}

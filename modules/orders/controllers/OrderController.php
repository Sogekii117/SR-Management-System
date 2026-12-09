<?php

namespace Modules\Orders\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Services\MaterialRequirementService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\ProductionService;
use App\Services\ReservationService;
use App\Services\StockService;

class OrderController extends Controller
{
    private const STATUSES = ['pending', 'confirmed', 'completed', 'cancelled'];
    private const METHODS = OrderService::PAYMENT_METHODS;

    public function index(): void
    {
        $pdo = Database::connection();
        $status = (string) $this->query('status', '');
        $payment = (string) $this->query('payment', '');
        $search = trim((string) $this->query('q', ''));
        $due = (string) $this->query('due', '');
        $sort = (string) $this->query('sort', 'newest');
        $view = (string) $this->query('view', 'active');

        $where = [];
        $params = [];
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'o.status = ?';
            $params[] = $status;
        } elseif ($view === 'active') {
            $where[] = "o.status IN ('pending','confirmed')";
        }
        if ($payment === 'unpaid') {
            $where[] = 'o.amount_paid = 0 AND o.total_amount > 0';
        } elseif ($payment === 'partial') {
            $where[] = 'o.amount_paid > 0 AND o.amount_paid < o.total_amount';
        } elseif ($payment === 'paid') {
            $where[] = 'o.amount_paid >= o.total_amount';
        }
        if ($due === 'overdue') {
            $where[] = "o.due_date IS NOT NULL AND o.due_date < CURDATE()
                        AND o.amount_paid < o.total_amount AND o.status NOT IN ('cancelled','completed')";
        } elseif ($due === 'week') {
            $where[] = "o.due_date IS NOT NULL AND o.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                        AND o.amount_paid < o.total_amount AND o.status NOT IN ('cancelled','completed')";
        } elseif ($due === 'no_due') {
            $where[] = 'o.due_date IS NULL';
        }
        if ($search !== '') {
            $where[] = '(o.order_number LIKE ? OR o.order_name LIKE ? OR c.name LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $sql = 'SELECT o.*, c.name AS customer_name, s.name AS channel_name
                FROM orders o
                LEFT JOIN customers c ON c.id = o.customer_id
                LEFT JOIN sales_channels s ON s.id = o.sales_channel_id';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= $sort === 'due'
            ? ' ORDER BY o.due_date IS NULL, o.due_date ASC, o.id DESC LIMIT 500'
            : ' ORDER BY o.id DESC LIMIT 500';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $summary = $pdo->query(
            "SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status IN ('pending','confirmed') THEN 1 ELSE 0 END), 0) AS active_orders,
                COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURDATE()
                    AND amount_paid < total_amount AND status NOT IN ('cancelled','completed') THEN 1 ELSE 0 END), 0) AS overdue_orders,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount - amount_paid ELSE 0 END), 0) AS receivable
             FROM orders"
        )->fetch();

        $this->view('orders/index', [
            'pageTitle' => 'Orders',
            'orders'    => $stmt->fetchAll(),
            'summary'   => $summary,
            'status'    => $status,
            'payment'   => $payment,
            'search'    => $search,
            'due'       => $due,
            'sort'      => $sort,
            'view'      => $view,
            'statuses'  => self::STATUSES,
            'subnav'    => $this->subnav('orders'),
        ]);
    }

    public function create(): void
    {
        $customerId = (int) $this->query('customer_id', 0);
        $this->view('orders/create', $this->formData([
            'order' => [
                'order_date' => today(),
                'status' => 'pending',
                'discount' => '0.00',
                'customer_id' => $customerId ?: '',
            ],
            'items' => [['product_id' => '', 'quantity' => '1', 'unit_price' => '', 'line_discount' => '0']],
            'errors' => [],
        ]));
    }

    public function store(): void
    {
        $userId = Auth::id();
        $itemsInput = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
        $errors = [];

        $validator = (new Validator($_POST))
            ->required('order_date', 'Order date')
            ->date('order_date', 'Order date')
            ->date('due_date', 'Due date')
            ->numeric('discount', 'Discount')
            ->minValue('discount', 0, 'Discount')
            ->max('order_name', 150, 'Order name')
            ->in('status', ['pending', 'confirmed'], 'Order status');

        // Optional inline customer registration, created in the same transaction as the order.
        $newCustomer = null;
        $newName = $this->input('new_customer_name');
        $newContact = $this->input('new_customer_contact');
        $newEmail = $this->input('new_customer_email');
        $newAddress = $this->input('new_customer_address');
        $hasNewCustomer = $newName !== '' || $newContact !== '' || $newEmail !== '' || $newAddress !== '';
        if ($hasNewCustomer) {
            if ($newName === '') {
                $errors['new_customer_name'] = "Enter the new customer's name.";
            } else {
                $customerValidator = (new Validator([
                    'new_customer_name' => $newName,
                    'new_customer_contact' => $newContact,
                    'new_customer_email' => $newEmail,
                    'new_customer_address' => $newAddress,
                ]))
                    ->max('new_customer_name', 150, 'Customer name')
                    ->max('new_customer_contact', 40, 'Contact number')
                    ->max('new_customer_address', 255, 'Address')
                    ->email('new_customer_email', 'Email');
                $errors = array_merge($errors, $customerValidator->errors());
                $newCustomer = [
                    'name' => $newName,
                    'contact_number' => $newContact ?: null,
                    'email' => $newEmail ?: null,
                    'address' => $newAddress ?: null,
                ];
            }
        }

        $products = $this->productMap();
        $variantsByProduct = $this->variantsByProduct();
        $allVariants = [];
        foreach ($variantsByProduct as $variantList) {
            foreach ($variantList as $variant) {
                $allVariants[(int) $variant['id']] = $variant;
            }
        }
        $preparedItems = [];
        foreach ($itemsInput as $row) {
            [$prepared, $error] = $this->prepareItem($row, $products, $allVariants);
            if ($error !== null) {
                $errors['items'] = $error;
                continue;
            }
            if ($prepared !== null) {
                $preparedItems[] = $prepared;
            }
        }

        $subtotal = 0.0;
        foreach ($preparedItems as $item) {
            $subtotal += max(0, $item['quantity'] * $item['final_unit_price'] - $item['line_discount']);
        }
        $discount = max(0, (float) ($_POST['discount'] ?? 0));
        $total = max(0, $subtotal - $discount);
        $initialPayment = (float) ($_POST['initial_payment'] ?? 0);
        $accountId = (int) ($_POST['account_id'] ?? 0);

        if (empty($preparedItems)) {
            $errors['items'] = $errors['items'] ?? 'Add at least one product.';
        }
        if ($initialPayment > 0 && !Auth::can('orders/payment-store')) {
            $errors['initial_payment'] = 'You are not allowed to record payments.';
        } elseif ($initialPayment < 0) {
            $errors['initial_payment'] = 'Initial payment cannot be negative.';
        } elseif ($initialPayment > $total) {
            $errors['initial_payment'] = 'Initial payment cannot exceed the order total.';
        } elseif ($initialPayment > 0 && $accountId <= 0) {
            $errors['initial_payment'] = 'Choose an account for the initial payment.';
        }

        $allErrors = array_merge($validator->errors(), $errors);
        if (!empty($allErrors)) {
            $this->view('orders/create', $this->formData([
                'order'  => $_POST,
                'items'  => $itemsInput,
                'errors' => $allErrors,
            ]));
            return;
        }

        $orderId = OrderService::create(
            [
                'customer_id'     => (int) ($_POST['customer_id'] ?? 0) ?: null,
                'sales_channel_id'=> (int) ($_POST['sales_channel_id'] ?? 0) ?: null,
                'order_name'      => $this->input('order_name') ?: null,
                'order_date'      => $this->input('order_date'),
                'due_date'        => $this->input('due_date') ?: null,
                'status'          => $this->input('status', 'pending'),
                'notes'           => $this->input('notes') ?: null,
                'discount'        => $discount,
            ],
            $preparedItems,
            $initialPayment,
            $accountId ?: null,
            $userId,
            $this->input('payment_method', 'cash'),
            $hasNewCustomer ? $newCustomer : null
        );

        ActivityLog::record('order_created', 'order', $orderId, 'Order with ' . count($preparedItems) . ' item(s)');
        Flash::set('success', 'Order created. Production jobs were generated for each item.');
        $this->redirect('orders/view', ['id' => $orderId]);
    }

    /**
     * Validate one posted order item and turn it into a prepared row.
     * @return array{0: ?array, 1: ?string} [prepared item, error message]
     */
    private function prepareItem(array $row, array $products, array $allVariants): array
    {
        $productId = (int) ($row['product_id'] ?? 0);
        $quantity = (float) ($row['quantity'] ?? 0);
        $unitPrice = (float) ($row['unit_price'] ?? 0);
        $lineDiscount = (float) ($row['line_discount'] ?? 0);

        if ($productId <= 0 && $quantity <= 0) {
            return [null, null];
        }
        if ($productId <= 0 || !isset($products[$productId])) {
            return [null, 'Choose a valid product for every line.'];
        }
        if ($quantity <= 0) {
            return [null, 'Each item needs a quantity greater than zero.'];
        }
        if ($unitPrice < 0 || $lineDiscount < 0) {
            return [null, 'Prices and discounts cannot be negative.'];
        }

        $product = $products[$productId];
        $variantId = (int) ($row['product_variant_id'] ?? 0) ?: null;
        $variant = null;
        if ($variantId !== null) {
            if (!isset($allVariants[$variantId]) || (int) $allVariants[$variantId]['product_id'] !== $productId) {
                return [null, 'The selected size does not belong to the chosen product.'];
            }
            $variant = $allVariants[$variantId];
        }

        $quote = PricingService::quote($product, $variant);

        return [[
            'product_id'            => $productId,
            'product_variant_id'    => $variantId,
            'product_name'          => $product['name'],
            'variant_name'          => $variant['name'] ?? null,
            'pricing_method'        => $product['pricing_method'],
            'quantity'              => $quantity,
            'calculated_unit_price' => $quote['calculated_price'],
            'final_unit_price'      => $unitPrice,
            'estimated_unit_cost'   => $quote['cost'],
            'line_discount'         => $lineDiscount,
            'line_total'            => max(0.0, round($quantity * $unitPrice - $lineDiscount, 2)),
            'price_adjustment_reason' => trim((string) ($row['price_adjustment_reason'] ?? '')) ?: null,
            'notes'                 => trim((string) ($row['notes'] ?? '')) ?: null,
        ], null];
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $order = $this->findOrder((int) $this->query('id'));
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }

        $itemsStmt = $pdo->prepare(
            'SELECT oi.*, pj.job_reference, pj.status AS production_status, pj.id AS production_id
             FROM order_items oi
             LEFT JOIN production_jobs pj ON pj.order_item_id = oi.id
             WHERE oi.order_id = ? ORDER BY oi.id'
        );
        $itemsStmt->execute([$order['id']]);

        $paymentsStmt = $pdo->prepare(
            'SELECT p.*, a.name AS account_name, u.name AS voided_by_name
             FROM payments p
             LEFT JOIN financial_accounts a ON a.id = p.account_id
             LEFT JOIN users u ON u.id = p.voided_by
             WHERE p.order_id = ? ORDER BY p.id'
        );
        $paymentsStmt->execute([$order['id']]);

        $historyStmt = $pdo->prepare(
            "SELECT al.*, u.name AS user_name
             FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id
             WHERE al.entity_type = 'order' AND al.entity_id = ?
             ORDER BY al.id DESC LIMIT 100"
        );
        $historyStmt->execute([$order['id']]);

        $requirements = MaterialRequirementService::forOrder((int) $order['id']);
        $stockMap = StockService::stockMap();
        foreach ($requirements as &$req) {
            $materialId = (int) $req['material_id'];
            $onHand = $stockMap[$materialId] ?? 0.0;
            $req['on_hand'] = $onHand;
            $req['available'] = max(0.0, $onHand - StockService::reserved($materialId));
            $req['outstanding'] = max(0.0, (float) $req['required_quantity'] - (float) $req['reserved_quantity'] - (float) $req['issued_quantity']);
        }
        unset($req);

        $reservedStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations WHERE order_id = ? AND status = 'reserved'"
        );
        $reservedStmt->execute([$order['id']]);
        $reservedTotal = (float) $reservedStmt->fetchColumn();
        $requiredTotal = 0.0;
        foreach ($requirements as $req) {
            $requiredTotal += (float) $req['required_quantity'];
        }

        $this->view('orders/show', [
            'pageTitle' => 'Order ' . $order['order_number'] . (!empty($order['order_name']) ? ' · ' . $order['order_name'] : ''),
            'order'     => $order,
            'items'     => $itemsStmt->fetchAll(),
            'payments'  => $paymentsStmt->fetchAll(),
            'history'   => $historyStmt->fetchAll(),
            'requirements' => $requirements,
            'productionSummary' => ProductionService::orderSummary((int) $order['id']),
            'reservedTotal' => $reservedTotal,
            'requiredTotal' => $requiredTotal,
            'accounts'  => $this->accounts(),
            'methods'   => self::METHODS,
            'transitions' => OrderService::TRANSITIONS[$order['status']] ?? [],
            'paymentToken' => bin2hex(random_bytes(16)),
            'subnav'    => $this->subnav('orders'),
        ]);
    }

    public function edit(): void
    {
        $order = $this->findOrder((int) $this->query('id'));
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }
        $this->renderEdit($order, []);
    }

    private function renderEdit(array $order, array $errors): void
    {
        $itemsStmt = Database::connection()->prepare(
            'SELECT oi.*, pj.job_reference, pj.status AS production_status
             FROM order_items oi
             LEFT JOIN production_jobs pj ON pj.order_item_id = oi.id
             WHERE oi.order_id = ? ORDER BY oi.id'
        );
        $itemsStmt->execute([$order['id']]);
        [$products, $variantsByProduct] = $this->pricedCatalog();

        $this->view('orders/edit', [
            'pageTitle' => 'Edit order ' . $order['order_number'],
            'order'     => $order,
            'items'     => $itemsStmt->fetchAll(),
            'errors'    => $errors,
            'customers' => $this->customers(),
            'channels'  => $this->channels(),
            'products'  => $products,
            'variantsByProduct' => $variantsByProduct,
            'subnav'    => $this->subnav('orders'),
        ]);
    }

    public function update(): void
    {
        $id = (int) $this->post('id');
        $order = $this->findOrder($id);
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }

        $validator = (new Validator($_POST))
            ->required('order_date', 'Order date')
            ->date('order_date', 'Order date')
            ->date('due_date', 'Due date')
            ->numeric('discount', 'Discount')
            ->minValue('discount', 0, 'Discount')
            ->max('order_name', 150, 'Order name');

        $discount = max(0, (float) ($_POST['discount'] ?? 0));
        $errors = $validator->errors();
        if ($discount > (float) $order['subtotal']) {
            $errors['discount'] = 'Discount cannot exceed the order subtotal.';
        }

        if ($errors) {
            $this->renderEdit(array_merge($order, $_POST), $errors);
            return;
        }

        try {
            OrderService::updateDetails($id, [
                'customer_id' => $this->post('customer_id'),
                'sales_channel_id' => $this->post('sales_channel_id'),
                'order_name' => $this->input('order_name'),
                'order_date' => $this->input('order_date'),
                'due_date' => $this->input('due_date'),
                'notes' => $this->input('notes'),
                'discount' => $discount,
            ]);
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/edit', ['id' => $id]);
        }

        ActivityLog::record('order_updated', 'order', $id);
        Flash::set('success', 'Order updated.');
        $this->redirect('orders/view', ['id' => $id]);
    }

    public function cancel(): void
    {
        $order = $this->findOrder((int) $this->post('id'));
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }
        $this->transitionOrder($order, 'cancelled', $this->input('cancel_reason'));
    }

    /** Explicit status action with validated transitions. */
    public function status(): void
    {
        $order = $this->findOrder((int) $this->post('id'));
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }
        $target = (string) $this->post('status', '');
        if (!in_array($target, self::STATUSES, true)) {
            Flash::set('danger', 'Invalid order status.');
            $this->redirect('orders/view', ['id' => (int) $order['id']]);
        }
        $this->transitionOrder($order, $target, $this->input('reason'));
    }

    private function transitionOrder(array $order, string $target, ?string $reason): void
    {
        $id = (int) $order['id'];
        try {
            $result = OrderService::changeStatus($id, $target, $reason, Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/view', ['id' => $id]);
        }

        $action = $target === 'cancelled' ? 'order_cancelled' : ($result['reopened'] ? 'order_reopened' : 'order_status');
        $reasonText = trim((string) $reason);
        ActivityLog::record($action, 'order', $id, $result['from'] . ' -> ' . $target . ($reasonText !== '' ? ': ' . $reasonText : ''));

        $message = 'Order status changed from ' . status_label($result['from']) . ' to ' . status_label($target) . '.';
        if ($result['released'] > 0) {
            $message .= " {$result['released']} material reservation(s) released.";
        }
        if (!empty($result['reservation']['reserved'])) {
            $message .= ' ' . qty($result['reservation']['reserved']) . ' material quantity reserved.';
        }
        if (!empty($result['reservation']['shortages'])) {
            $message .= ' Some materials could not be reserved (insufficient stock).';
        }
        if ($target === 'cancelled' && (float) $order['amount_paid'] > 0) {
            $message .= ' Payments were kept for history; void or refund them from the payments table if money was returned.';
            Flash::set('warning', $message);
        } elseif ($target === 'completed' && balance_of($order) > 0.004) {
            $message .= ' The order still has an unpaid balance.';
            Flash::set('warning', $message);
        } else {
            Flash::set('success', $message);
        }
        $this->redirect('orders/view', ['id' => $id]);
    }

    public function addPayment(): void
    {
        $id = (int) $this->post('order_id');
        if (!$this->findOrder($id)) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }

        try {
            OrderService::addPayment(
                $id,
                (float) ($_POST['amount'] ?? 0),
                (int) ($_POST['account_id'] ?? 0),
                $this->input('method', 'cash'),
                $this->input('paid_at') ?: today(),
                $this->input('reference_number') ?: null,
                $this->input('notes') ?: null,
                $this->input('submission_token'),
                Auth::id()
            );
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/view', ['id' => $id]);
        }

        ActivityLog::record('order_payment', 'order', $id, money((float) ($_POST['amount'] ?? 0)) . ($this->input('reference_number') ? ' ref ' . $this->input('reference_number') : ''));
        Flash::set('success', 'Payment recorded.');
        $this->redirect('orders/view', ['id' => $id]);
    }

    /** Void/refund a payment, preserving the original payment and ledger row. */
    public function voidPayment(): void
    {
        $paymentId = (int) $this->post('id');
        $lookup = Database::connection()->prepare('SELECT order_id FROM payments WHERE id = ?');
        $lookup->execute([$paymentId]);
        $orderId = (int) $lookup->fetchColumn();

        try {
            $orderId = OrderService::voidPayment($paymentId, $this->input('void_reason'), Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $orderId > 0 ? $this->redirect('orders/view', ['id' => $orderId]) : $this->redirect('orders');
        }

        ActivityLog::record('order_payment_void', 'order', $orderId, 'Payment #' . $paymentId . ': ' . $this->input('void_reason'));
        Flash::set('success', 'Payment voided. The order balance was updated and the history is preserved.');
        $this->redirect('orders/view', ['id' => $orderId]);
    }

    public function reserve(): void
    {
        $id = (int) $this->post('id');
        $order = $this->findOrder($id);
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }

        try {
            $result = ReservationService::syncForOrder($id, Auth::id(), 'Manual reservation sync');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/view', ['id' => $id]);
        }

        $message = 'Reserved ' . qty($result['reserved']) . ' unit(s) of materials.';
        if ($result['released'] > 0) {
            $message .= ' Released ' . qty($result['released']) . ' unit(s) no longer required.';
        }
        if ($result['shortages']) {
            $parts = array_map(fn ($s) => $s['material'] . ' short by ' . qty($s['shortage']), $result['shortages']);
            $message .= ' Shortages: ' . implode(', ', $parts) . '.';
        }
        if ($result['skipped']) {
            $message .= ' Skipped: ' . implode(', ', $result['skipped']) . '.';
        }
        ActivityLog::record('order_reserved', 'order', $id, $message);
        Flash::set($result['shortages'] || $result['skipped'] ? 'warning' : 'success', $message);
        $this->redirect('orders/view', ['id' => $id]);
    }

    public function releaseReservations(): void
    {
        $id = (int) $this->post('id');
        $reason = $this->input('reason') ?: 'Released by user';
        $released = ReservationService::releaseForOrder($id, $reason);
        ActivityLog::record('order_reservations_released', 'order', $id, $released . ' released: ' . $reason);
        Flash::set('success', $released . ' material reservation(s) released. You can edit the order, then reserve again.');
        $this->redirect('orders/view', ['id' => $id]);
    }

    public function itemEdit(): void
    {
        $itemId = (int) $this->query('id');
        $stmt = Database::connection()->prepare(
            'SELECT oi.*, o.order_number, o.status AS order_status,
                    pj.status AS production_status, pj.job_reference
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             LEFT JOIN production_jobs pj ON pj.order_item_id = oi.id
             WHERE oi.id = ?'
        );
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();
        if (!$item) {
            Flash::set('danger', 'Order item not found.');
            $this->redirect('orders');
        }

        $this->view('orders/item-edit', [
            'pageTitle' => 'Edit item · ' . $item['product_name'],
            'item'      => $item,
            'errors'    => [],
            'subnav'    => $this->subnav('orders'),
        ]);
    }

    public function itemUpdate(): void
    {
        $itemId = (int) $this->post('id');
        $orderId = (int) $this->post('order_id');
        $quantity = (float) ($_POST['quantity'] ?? 0);
        $unitPrice = (float) ($_POST['unit_price'] ?? 0);
        $lineDiscount = (float) ($_POST['line_discount'] ?? 0);
        $specifications = $this->input('notes') ?: null;
        $adjustmentReason = $this->input('price_adjustment_reason') ?: null;

        try {
            $reservation = OrderService::updateItem($orderId, $itemId, $quantity, $unitPrice, $lineDiscount, $specifications, $adjustmentReason, Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/item-edit', ['id' => $itemId]);
        }

        ActivityLog::record('order_item_updated', 'order', $orderId, 'Item #' . $itemId);
        if (!empty($reservation['shortages'])) {
            Flash::set('warning', 'Order item updated, but some materials could not be re-reserved due to insufficient stock.');
        } else {
            Flash::set('success', 'Order item updated and totals recalculated.');
        }
        $this->redirect('orders/edit', ['id' => $orderId]);
    }

    public function itemAdd(): void
    {
        $orderId = (int) $this->post('order_id');
        $order = $this->findOrder($orderId);
        if (!$order) {
            Flash::set('danger', 'Order not found.');
            $this->redirect('orders');
        }

        $products = $this->productMap();
        $allVariants = [];
        foreach ($this->variantsByProduct() as $variantList) {
            foreach ($variantList as $variant) {
                $allVariants[(int) $variant['id']] = $variant;
            }
        }
        [$prepared, $error] = $this->prepareItem($_POST, $products, $allVariants);
        if ($error !== null || $prepared === null) {
            Flash::set('danger', $error ?? 'Choose a product to add.');
            $this->redirect('orders/edit', ['id' => $orderId]);
        }

        try {
            $itemId = OrderService::addItem($orderId, $prepared, Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/edit', ['id' => $orderId]);
        }

        ActivityLog::record('order_item_added', 'order', $orderId, 'Item #' . $itemId . ' ' . $prepared['product_name']);
        Flash::set('success', 'Item added, production job created and material requirements snapshotted.');
        $this->redirect('orders/edit', ['id' => $orderId]);
    }

    public function itemRemove(): void
    {
        $itemId = (int) $this->post('id');
        $orderId = (int) $this->post('order_id');
        try {
            OrderService::removeItem($orderId, $itemId, Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('orders/edit', ['id' => $orderId]);
        }
        ActivityLog::record('order_item_removed', 'order', $orderId, 'Item #' . $itemId);
        Flash::set('success', 'Item removed and totals recalculated.');
        $this->redirect('orders/edit', ['id' => $orderId]);
    }

    private function findOrder(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT o.*, c.name AS customer_name, c.contact_number AS customer_contact,
                    c.email AS customer_email, c.address AS customer_address,
                    s.name AS channel_name
             FROM orders o
             LEFT JOIN customers c ON c.id = o.customer_id
             LEFT JOIN sales_channels s ON s.id = o.sales_channel_id
             WHERE o.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<int, array> */
    private function productMap(): array
    {
        $rows = Database::connection()
            ->query('SELECT * FROM products WHERE is_active = 1 ORDER BY name')
            ->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = $row;
        }
        return $map;
    }

    private function customers(): array
    {
        return Database::connection()
            ->query('SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name')
            ->fetchAll();
    }

    private function channels(): array
    {
        return Database::connection()
            ->query('SELECT id, name FROM sales_channels WHERE is_active = 1 ORDER BY name')
            ->fetchAll();
    }

    private function accounts(): array
    {
        return Database::connection()
            ->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')
            ->fetchAll();
    }

    private function formData(array $extra): array
    {
        [$products, $variantsByProduct] = $this->pricedCatalog();

        return array_merge([
            'pageTitle' => 'New order',
            'customers' => $this->customers(),
            'channels'  => $this->channels(),
            'products'  => $products,
            'variantsByProduct' => $variantsByProduct,
            'accounts'  => $this->accounts(),
            'methods'   => self::METHODS,
            'subnav'    => $this->subnav('orders'),
        ], $extra);
    }

    /** Products and variants with their pricing quotes attached. */
    private function pricedCatalog(): array
    {
        $products = $this->productMap();
        $variantsByProduct = $this->variantsByProduct();
        foreach ($products as &$product) {
            $product['quote'] = PricingService::quote($product);
        }
        unset($product);
        foreach ($variantsByProduct as $productId => &$variantList) {
            $product = $products[$productId] ?? null;
            foreach ($variantList as &$variant) {
                $variant['quote'] = $product ? PricingService::quote($product, $variant) : null;
            }
        }
        unset($variantList, $variant);
        return [array_values($products), $variantsByProduct];
    }

    /** @return array<int, array> product_id => variants */
    private function variantsByProduct(): array
    {
        $rows = Database::connection()
            ->query('SELECT * FROM product_variants WHERE is_active = 1 ORDER BY name')
            ->fetchAll();
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['product_id']][] = $row;
        }
        return $grouped;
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

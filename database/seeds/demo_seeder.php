<?php
/**
 * Demo data seeder for testing the SR Prints web app.
 *
 * Usage (from the project root):
 *   php database/seeds/demo_seeder.php            # seeds only when the DB is empty
 *   php database/seeds/demo_seeder.php --reset     # wipes business data, then seeds
 *
 * It writes through the application services (OrderService, FinanceService,
 * StockService) so orders, production jobs, stock movements and money ledger
 * rows stay consistent with each other.
 *
 * Demo logins created:  maria / OwnerPass123   and   jose / OwnerPass456
 * FOR TESTING ONLY - never run this against real business data.
 */
declare(strict_types=1);

use App\Core\Database;
use App\Services\FinanceService;
use App\Services\NumberGenerator;
use App\Services\OrderService;
use App\Services\StockService;

require dirname(__DIR__, 2) . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('The seeder can only be run from the command line.');
}

$reset = in_array('--reset', $argv ?? [], true);
$pdo = Database::connection();

$existing = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()
    + (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();

if ($existing > 0 && !$reset) {
    fwrite(STDOUT, "The database already contains data.\n" .
        "Re-run with --reset to wipe business data and reseed:  php database/seeds/demo_seeder.php --reset\n");
    exit(1);
}

if ($reset) {
    $tables = [
        'activity_logs', 'payments', 'production_jobs', 'stock_reservations',
        'purchase_receipt_items', 'purchase_receipts', 'purchase_order_items', 'purchase_orders',
        'debt_payments', 'debts',
        'capital_contributions', 'owner_withdrawals', 'profit_distributions', 'ownership_shares', 'owners',
        'allocation_records', 'financial_transactions', 'account_transfers',
        'order_items', 'orders', 'customers', 'products', 'material_stock_movements', 'materials',
        'suppliers', 'users',
    ];
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $table) {
        $pdo->exec("TRUNCATE TABLE `{$table}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    fwrite(STDOUT, "Cleared existing business data.\n");
}

// ---------------------------------------------------------------- helpers
function refId(PDO $pdo, string $table, string $name): int
{
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE name = ? LIMIT 1");
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        $pdo->prepare("INSERT INTO {$table} (name) VALUES (?)")->execute([$name]);
        return (int) $pdo->lastInsertId();
    }
    return (int) $id;
}

function unitId(PDO $pdo, string $name, string $abbr): int
{
    $stmt = $pdo->prepare('SELECT id FROM units WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        $pdo->prepare('INSERT INTO units (name, abbreviation) VALUES (?, ?)')->execute([$name, $abbr]);
        return (int) $pdo->lastInsertId();
    }
    return (int) $id;
}

function accountId(PDO $pdo, string $name, string $type = 'cash'): int
{
    $stmt = $pdo->prepare('SELECT id FROM financial_accounts WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        $pdo->prepare('INSERT INTO financial_accounts (name, type, opening_balance) VALUES (?, ?, 0)')->execute([$name, $type]);
        return (int) $pdo->lastInsertId();
    }
    return (int) $id;
}

function daysAgo(int $days): string
{
    return date('Y-m-d', strtotime("-{$days} days"));
}

// ---------------------------------------------------------------- reference data
$channelWalkIn = refId($pdo, 'sales_channels', 'Walk-in');
$channelFb = refId($pdo, 'sales_channels', 'Facebook/Messenger');
$channelOther = refId($pdo, 'sales_channels', 'Other');

$catPrinting = refId($pdo, 'product_categories', 'Printing');
$catPhotocopy = refId($pdo, 'product_categories', 'Photocopy');
$catLamination = refId($pdo, 'product_categories', 'Lamination');
$catTarpaulin = refId($pdo, 'product_categories', 'Tarpaulin');

$matPaper = refId($pdo, 'material_categories', 'Paper');
$matInk = refId($pdo, 'material_categories', 'Ink');
$matVinyl = refId($pdo, 'material_categories', 'Vinyl');
$matLaminate = refId($pdo, 'material_categories', 'Laminate');

$unitSheet = unitId($pdo, 'Sheet', 'sht');
$unitMl = unitId($pdo, 'Milliliter', 'ml');
$unitRoll = unitId($pdo, 'Roll', 'roll');

$accountCash = accountId($pdo, 'Cash on Hand', 'cash');
$accountGcash = accountId($pdo, 'GCash', 'gcash');
$accountBank = accountId($pdo, 'Bank Account', 'bank');

$allocInventory = refId($pdo, 'allocation_categories', 'Inventory');
$allocExpenses = refId($pdo, 'allocation_categories', 'Operating Expenses');
$allocSavings = refId($pdo, 'allocation_categories', 'Savings');

// ---------------------------------------------------------------- users & owners
function makeUser(PDO $pdo, string $name, string $username, string $email, string $password): int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $pdo->prepare('INSERT INTO users (name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)')
        ->execute([$name, $username, $email, password_hash($password, PASSWORD_DEFAULT), 'owner']);
    return (int) $pdo->lastInsertId();
}

$mariaId = makeUser($pdo, 'Maria Santos', 'maria', 'maria@srprints.local', 'OwnerPass123');
$joseId = makeUser($pdo, 'Jose Santos', 'jose', 'jose@srprints.local', 'OwnerPass456');

$ownerIds = [];
foreach ([[$mariaId, 'Maria Santos'], [$joseId, 'Jose Santos']] as [$userId, $name]) {
    $stmt = $pdo->prepare('SELECT id FROM owners WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $ownerId = $stmt->fetchColumn();
    if ($ownerId === false) {
        $pdo->prepare('INSERT INTO owners (user_id, name) VALUES (?, ?)')->execute([$userId, $name]);
        $ownerId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO ownership_shares (owner_id, share_percent, effective_date, notes) VALUES (?, 50, ?, ?)')
            ->execute([$ownerId, daysAgo(120), 'Initial ownership arrangement']);
    }
    $ownerIds[] = (int) $ownerId;
}
[$mariaOwner, $joseOwner] = $ownerIds;

// ---------------------------------------------------------------- customers
$customerNames = [
    ['Acme Printing Client', '09171234567', 'acme@example.com', 'Makati City'],
    ['Bayanihan Bakery', '09182223333', null, 'Quezon City'],
    ['J. Dela Cruz', '09995556666', 'jdc@example.com', 'Pasig City'],
    ['Sunrise Events Co.', '09207778888', null, 'Taguig City'],
];
$customerIds = [];
foreach ($customerNames as [$name, $phone, $email, $address]) {
    $stmt = $pdo->prepare('SELECT id FROM customers WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        $pdo->prepare('INSERT INTO customers (name, contact_number, email, address) VALUES (?, ?, ?, ?)')
            ->execute([$name, $phone, $email, $address]);
        $id = $pdo->lastInsertId();
    }
    $customerIds[] = (int) $id;
}

// ---------------------------------------------------------------- products
$productDefs = [
    ['Business Card (100 pcs)', $catPrinting, 'fixed', 250.00],
    ['A4 Photocopy', $catPhotocopy, 'per_sheet', 3.00],
    ['Tarpaulin 3x5 ft', $catTarpaulin, 'dimension', 450.00],
    ['ID Lamination', $catLamination, 'per_piece', 40.00],
    ['Sticker Sheet A4', $catPrinting, 'per_sheet', 60.00],
    ['Custom Invitation', $catPrinting, 'custom', 300.00],
];
$products = [];
foreach ($productDefs as [$name, $categoryId, $method, $price]) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $row = $stmt->fetch();
    if ($row === false) {
        $pdo->prepare('INSERT INTO products (category_id, name, pricing_method, base_price) VALUES (?, ?, ?, ?)')
            ->execute([$categoryId, $name, $method, $price]);
        $stmt->execute([$name]);
        $row = $stmt->fetch();
    }
    $products[] = $row;
}

// ---------------------------------------------------------------- materials
$materialDefs = [
    ['A4 Bond Paper', $matPaper, $unitSheet, 100, 3.50, 600],
    ['A4 Photo Paper', $matPaper, $unitSheet, 50, 8.00, 150],
    ['Black Ink', $matInk, $unitMl, 200, 1.20, 800],
    ['Color Ink', $matInk, $unitMl, 200, 1.50, 500],
    ['Tarpaulin Roll', $matVinyl, $unitRoll, 2, 1200.00, 6],
    ['Laminating Film', $matLaminate, $unitSheet, 60, 6.00, 200],
];
$materials = [];
foreach ($materialDefs as [$name, $categoryId, $unitId, $minStock, $cost, $opening]) {
    $stmt = $pdo->prepare('SELECT * FROM materials WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $row = $stmt->fetch();
    if ($row === false) {
        $pdo->prepare('INSERT INTO materials (category_id, unit_id, name, min_stock, cost_per_unit) VALUES (?, ?, ?, ?, ?)')
            ->execute([$categoryId, $unitId, $name, $minStock, $cost]);
        $id = (int) $pdo->lastInsertId();
        StockService::record($id, 'initial', 'in', (float) $opening, (float) $cost, 'seed', null, 'Opening stock (demo)', $mariaId);
        $stmt->execute([$name]);
        $row = $stmt->fetch();
    }
    $materials[] = $row;
}

// ---------------------------------------------------------------- suppliers
$supplierDefs = [
    ['Paper Supply Co', 'Ana Reyes', '09981112222'],
    ['Ink World', 'Ben Lim', '09983334444'],
    ['Print Depot', 'Cara Cruz', '09985556666'],
];
$supplierIds = [];
foreach ($supplierDefs as [$name, $contact, $phone]) {
    $stmt = $pdo->prepare('SELECT id FROM suppliers WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        $pdo->prepare('INSERT INTO suppliers (name, contact_person, phone) VALUES (?, ?, ?)')->execute([$name, $contact, $phone]);
        $id = $pdo->lastInsertId();
    }
    $supplierIds[] = (int) $id;
}

// ---------------------------------------------------------------- orders
$orderPlans = [
    ['customer' => 0, 'channel' => $channelWalkIn, 'days' => 28, 'items' => [[0, 2, 0]], 'discount' => 20, 'pay' => 1.0, 'status' => 'completed', 'prod' => 'completed'],
    ['customer' => 1, 'channel' => $channelFb, 'days' => 22, 'items' => [[1, 50, 0], [3, 2, 0]], 'discount' => 0, 'pay' => 0.5, 'status' => 'confirmed', 'prod' => 'in_progress'],
    ['customer' => 2, 'channel' => $channelWalkIn, 'days' => 18, 'items' => [[2, 1, 0]], 'discount' => 50, 'pay' => 0.0, 'status' => 'pending', 'prod' => 'not_started'],
    ['customer' => 0, 'channel' => $channelFb, 'days' => 14, 'items' => [[4, 10, 0], [3, 1, 0]], 'discount' => 0, 'pay' => 0.4, 'status' => 'confirmed', 'prod' => 'in_progress'],
    ['customer' => 3, 'channel' => $channelOther, 'days' => 10, 'items' => [[5, 3, 0]], 'discount' => 0, 'pay' => 1.0, 'status' => 'completed', 'prod' => 'completed'],
    ['customer' => 1, 'channel' => $channelWalkIn, 'days' => 7, 'items' => [[1, 100, 0]], 'discount' => 10, 'pay' => 0.5, 'status' => 'confirmed', 'prod' => 'on_hold'],
    ['customer' => 2, 'channel' => $channelFb, 'days' => 3, 'items' => [[0, 5, 0], [4, 5, 0]], 'discount' => 0, 'pay' => 0.0, 'status' => 'pending', 'prod' => 'not_started'],
    ['customer' => 3, 'channel' => $channelWalkIn, 'days' => 1, 'items' => [[2, 2, 0]], 'discount' => 0, 'pay' => 1.0, 'status' => 'completed', 'prod' => 'completed'],
];

$createdOrders = [];
foreach ($orderPlans as $plan) {
    $items = [];
    $subtotal = 0.0;
    foreach ($plan['items'] as [$productIndex, $quantity, $lineDiscount]) {
        $product = $products[$productIndex];
        $unitPrice = (float) $product['base_price'];
        $lineTotal = max(0, $quantity * $unitPrice - $lineDiscount);
        $subtotal += $lineTotal;
        $items[] = [
            'product_id'            => (int) $product['id'],
            'product_name'          => $product['name'],
            'pricing_method'        => $product['pricing_method'],
            'quantity'              => (float) $quantity,
            'calculated_unit_price' => $unitPrice,
            'final_unit_price'      => $unitPrice,
            'line_discount'         => (float) $lineDiscount,
            'notes'                 => null,
        ];
    }
    $total = max(0, $subtotal - $plan['discount']);
    $initial = round($total * $plan['pay'], 2);

    $orderId = OrderService::create(
        [
            'customer_id'      => $customerIds[$plan['customer']],
            'sales_channel_id' => $plan['channel'],
            'order_date'       => daysAgo($plan['days']),
            'due_date'         => daysAgo($plan['days'] - 5),
            'status'           => $plan['status'],
            'notes'            => 'Demo order',
            'discount'         => $plan['discount'],
        ],
        $items,
        $initial,
        $initial > 0 ? $accountCash : null,
        $mariaId,
        'cash'
    );

    $start = $plan['prod'] === 'not_started' ? null : daysAgo($plan['days'] - 1);
    $complete = $plan['prod'] === 'completed' ? daysAgo(max(0, $plan['days'] - 3)) : null;
    $pdo->prepare(
        'UPDATE production_jobs SET status = ?, start_date = ?, completion_date = ?
         WHERE order_item_id IN (SELECT id FROM order_items WHERE order_id = ?)'
    )->execute([$plan['prod'], $start, $complete, $orderId]);

    $createdOrders[] = ['id' => $orderId, 'total' => $total, 'paid' => $initial];
}

// One follow-up payment, to exercise the "partial" path.
$followUp = $createdOrders[3];
$followAmount = round(($followUp['total'] - $followUp['paid']) / 2, 2);
if ($followAmount > 0) {
    $pdo->prepare('INSERT INTO payments (order_id, amount, method, account_id, paid_at, created_by) VALUES (?, ?, ?, ?, NOW(), ?)')
        ->execute([$followUp['id'], $followAmount, 'gcash', $accountGcash, $mariaId]);
    $paymentId = (int) $pdo->lastInsertId();
    $txId = FinanceService::record($accountGcash, 'customer_payment', $followAmount, daysAgo(2), 'payment', $paymentId, 'Follow-up payment (demo)', $mariaId);
    $pdo->prepare('UPDATE payments SET financial_transaction_id = ? WHERE id = ?')->execute([$txId, $paymentId]);
    OrderService::refreshPaid($followUp['id']);
}

// ---------------------------------------------------------------- purchase orders
/**
 * Receive part/all of a purchase order, mirroring the controller's receipt logic.
 */
function receivePurchaseOrder(PDO $pdo, int $poId, int $userId, float $ratio): void
{
    $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ?');
    $stmt->execute([$poId]);
    $po = $stmt->fetch();
    if (!$po) {
        return;
    }
    $pdo->prepare('INSERT INTO purchase_receipts (purchase_order_id, supplier_id, received_date, notes, created_by) VALUES (?, ?, ?, ?, ?)')
        ->execute([$poId, $po['supplier_id'], date('Y-m-d'), 'Demo delivery', $userId]);
    $receiptId = (int) $pdo->lastInsertId();

    $items = $pdo->prepare('SELECT * FROM purchase_order_items WHERE purchase_order_id = ?');
    $items->execute([$poId]);
    foreach ($items->fetchAll() as $item) {
        $remaining = (float) $item['quantity_ordered'] - (float) $item['quantity_received'];
        $qty = min(round($remaining * $ratio, 3), $remaining);
        if ($qty <= 0) {
            continue;
        }
        $movementId = StockService::record(
            (int) $item['material_id'], 'purchase_receipt', 'in', $qty, (float) $item['unit_cost'],
            'purchase_receipt', $receiptId, 'Received on ' . $po['po_number'], $userId
        );
        $pdo->prepare('INSERT INTO purchase_receipt_items (purchase_receipt_id, purchase_order_item_id, material_id, quantity, unit_cost, stock_movement_id) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$receiptId, $item['id'], $item['material_id'], $qty, $item['unit_cost'], $movementId]);
        $pdo->prepare('UPDATE purchase_order_items SET quantity_received = quantity_received + ? WHERE id = ?')
            ->execute([$qty, $item['id']]);
    }

    $totals = $pdo->prepare('SELECT SUM(quantity_ordered) AS o, SUM(quantity_received) AS r FROM purchase_order_items WHERE purchase_order_id = ?');
    $totals->execute([$poId]);
    $t = $totals->fetch();
    $status = ((float) $t['r'] >= (float) $t['o']) ? 'received' : 'partial';
    $pdo->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?')->execute([$status, $poId]);
}

$poPlans = [
    ['supplier' => 0, 'items' => [[0, 100, 3.50], [1, 50, 8.00]], 'receive' => 1.0],
    ['supplier' => 1, 'items' => [[2, 400, 1.20], [3, 300, 1.50]], 'receive' => 0.5],
    ['supplier' => 2, 'items' => [[5, 100, 6.00]], 'receive' => 0.0],
];
foreach ($poPlans as $plan) {
    $number = NumberGenerator::next('PO', 'purchase_orders', 'po_number');
    $pdo->prepare('INSERT INTO purchase_orders (po_number, supplier_id, order_date, status, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$number, $supplierIds[$plan['supplier']], daysAgo(12), 'ordered', 'Demo purchase', $mariaId]);
    $poId = (int) $pdo->lastInsertId();
    foreach ($plan['items'] as [$materialIndex, $quantity, $cost]) {
        $pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id, material_id, quantity_ordered, unit_cost, line_total) VALUES (?, ?, ?, ?, ?)')
            ->execute([$poId, $materials[$materialIndex]['id'], $quantity, $cost, $quantity * $cost]);
    }
    $pdo->prepare('UPDATE purchase_orders o SET o.total_amount = (SELECT COALESCE(SUM(line_total),0) FROM purchase_order_items WHERE purchase_order_id = o.id) WHERE o.id = ?')
        ->execute([$poId]);
    if ($plan['receive'] > 0) {
        receivePurchaseOrder($pdo, $poId, $mariaId, $plan['receive']);
    }
}

// ---------------------------------------------------------------- money
FinanceService::record($accountCash, 'income', 1500.00, daysAgo(6), 'manual', null, 'Walk-in bulk sale (demo)', $mariaId);
FinanceService::record($accountCash, 'expense', 320.00, daysAgo(5), 'manual', null, 'Electricity (demo)', $mariaId);
FinanceService::record($accountBank, 'income', 800.00, daysAgo(4), 'manual', null, 'Bank deposit (demo)', $joseId);
FinanceService::transfer($accountCash, $accountGcash, 500.00, daysAgo(2), 'Move to GCash (demo)', $mariaId);

// ---------------------------------------------------------------- allocation
foreach ([[$allocInventory, 1200.00], [$allocExpenses, 600.00], [$allocSavings, 800.00]] as [$categoryId, $amount]) {
    $pdo->prepare('INSERT INTO allocation_records (allocation_category_id, amount, source_account_id, allocation_date, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$categoryId, $amount, $accountCash, daysAgo(3), 'Demo allocation', $mariaId]);
}

// ---------------------------------------------------------------- debts
$pdo->prepare('INSERT INTO debts (creditor_name, original_amount, outstanding_balance, debt_date, due_date, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute(['Equipment Loan', 10000.00, 10000.00, daysAgo(30), daysAgo(-60), 'active', 'Printer financing (demo)']);
$loanId = (int) $pdo->lastInsertId();
$paymentAmount = 2500.00;
$pdo->prepare('INSERT INTO debt_payments (debt_id, amount, account_id, paid_at, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)')
    ->execute([$loanId, $paymentAmount, $accountBank, daysAgo(5), 'First installment (demo)', $joseId]);
$debtPaymentId = (int) $pdo->lastInsertId();
$debtTx = FinanceService::record($accountBank, 'debt_payment', $paymentAmount, daysAgo(5), 'debt_payment', $debtPaymentId, 'Equipment loan payment (demo)', $joseId);
$pdo->prepare('UPDATE debt_payments SET financial_transaction_id = ? WHERE id = ?')->execute([$debtTx, $debtPaymentId]);
$pdo->prepare('UPDATE debts SET outstanding_balance = outstanding_balance - ? WHERE id = ?')->execute([$paymentAmount, $loanId]);

$pdo->prepare('INSERT INTO debts (creditor_name, original_amount, outstanding_balance, debt_date, due_date, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute(['Ink Supplier Credit', 3000.00, 3000.00, daysAgo(10), daysAgo(-20), 'active', 'Unpaid ink delivery (demo)']);

// ---------------------------------------------------------------- ownership
$pdo->prepare('INSERT INTO capital_contributions (owner_id, amount, contribution_date, account_id, notes) VALUES (?, ?, ?, ?, ?)')
    ->execute([$mariaOwner, 20000.00, daysAgo(100), $accountCash, 'Initial capital (demo)']);
$contribId = (int) $pdo->lastInsertId();
$contribTx = FinanceService::record($accountCash, 'owner_contribution', 20000.00, daysAgo(100), 'capital_contributions', $contribId, 'Maria capital contribution (demo)', $mariaId);
$pdo->prepare('UPDATE capital_contributions SET financial_transaction_id = ? WHERE id = ?')->execute([$contribTx, $contribId]);

$pdo->prepare('INSERT INTO capital_contributions (owner_id, amount, contribution_date, account_id, notes) VALUES (?, ?, ?, ?, ?)')
    ->execute([$joseOwner, 20000.00, daysAgo(100), $accountBank, 'Initial capital (demo)']);
$contribId = (int) $pdo->lastInsertId();
$contribTx = FinanceService::record($accountBank, 'owner_contribution', 20000.00, daysAgo(100), 'capital_contributions', $contribId, 'Jose capital contribution (demo)', $joseId);
$pdo->prepare('UPDATE capital_contributions SET financial_transaction_id = ? WHERE id = ?')->execute([$contribTx, $contribId]);

$pdo->prepare('INSERT INTO owner_withdrawals (owner_id, amount, withdrawal_date, account_id, notes) VALUES (?, ?, ?, ?, ?)')
    ->execute([$mariaOwner, 1500.00, daysAgo(8), $accountCash, 'Personal withdrawal (demo)']);
$withdrawId = (int) $pdo->lastInsertId();
$withdrawTx = FinanceService::record($accountCash, 'owner_withdrawal', 1500.00, daysAgo(8), 'owner_withdrawals', $withdrawId, 'Maria withdrawal (demo)', $mariaId);
$pdo->prepare('UPDATE owner_withdrawals SET financial_transaction_id = ? WHERE id = ?')->execute([$withdrawTx, $withdrawId]);

$pdo->prepare('INSERT INTO profit_distributions (owner_id, amount, period_label, distribution_date, account_id, notes) VALUES (?, ?, ?, ?, ?, ?)')
    ->execute([$joseOwner, 1000.00, 'Demo period', daysAgo(2), $accountBank, 'Profit share (demo)']);
$distId = (int) $pdo->lastInsertId();
$distTx = FinanceService::record($accountBank, 'profit_distribution', 1000.00, daysAgo(2), 'profit_distributions', $distId, 'Jose profit distribution (demo)', $joseId);
$pdo->prepare('UPDATE profit_distributions SET financial_transaction_id = ? WHERE id = ?')->execute([$distTx, $distId]);

// ---------------------------------------------------------------- summary
$counts = [];
foreach (['customers', 'products', 'materials', 'suppliers', 'orders', 'order_items', 'production_jobs',
          'purchase_orders', 'purchase_receipts', 'financial_transactions', 'allocation_records', 'debts', 'owners'] as $table) {
    $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
}

fwrite(STDOUT, "\nDemo data seeded.\n");
foreach ($counts as $table => $count) {
    fwrite(STDOUT, sprintf("  %-24s %d\n", $table, $count));
}
fwrite(STDOUT, "\nLog in at http://localhost/srprints/ with:\n");
fwrite(STDOUT, "  maria / OwnerPass123\n  jose  / OwnerPass456\n");
fwrite(STDOUT, "WARNING: demo accounts use weak, known passwords. Never use the seeder on real data.\n");

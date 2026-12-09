<?php
/**
 * Central authorization matrix test.
 *
 * Pure logic test (no database writes): verifies that every protected route is
 * covered, that the role hierarchy is enforced, and that staff cannot reach
 * money-changing, stock-adjustment, ownership or settings actions.
 *
 * Usage: C:\xampp\php\php.exe tests\authorization_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test only runs from the command line.');
}

require __DIR__ . '/../bootstrap.php';

use App\Core\Permission;

$passed = 0;
$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "  ok - {$message}\n";
};

echo "Authorization matrix test\n";

$routes = require __DIR__ . '/../app/config/routes.php';
$matrix = Permission::matrix();

$publicRoutes = ['auth/login', 'auth/authenticate', 'auth/setup', 'auth/setup-store'];
$protected = array_values(array_diff(array_keys($routes), $publicRoutes));

$missing = array_values(array_diff($protected, array_keys($matrix)));
$unknown = array_values(array_diff(array_keys($matrix), array_keys($routes)));
$check($missing === [], 'every protected route has an explicit permission entry' . ($missing ? ': ' . implode(', ', $missing) : ''));
$check($unknown === [], 'the permission matrix contains no routes that do not exist' . ($unknown ? ': ' . implode(', ', $unknown) : ''));

$validRoles = ['staff', 'admin', 'owner'];
$invalid = array_filter($matrix, static fn (string $role): bool => !in_array($role, $validRoles, true));
$check($invalid === [], 'every permission entry uses a known role');

// Staff keeps ordinary order/production work.
foreach (['dashboard', 'orders', 'orders/store', 'production', 'production/issue', 'production/reconcile',
          'purchasing', 'purchasing/place', 'materials/ledger', 'reports/sales'] as $route) {
    $check(Permission::allows('staff', $route), "staff may use ordinary route {$route}");
}

// Staff must not reach money-changing, adjustment, ownership or settings routes.
$staffDenied = [
    'materials/adjust', 'materials/reverse-reconciliation',
    'finance/void', 'finance/transaction-store', 'finance/transfer-store',
    'orders/payment-store', 'orders/payment-void',
    'purchasing/payment-store', 'purchasing/payment-void',
    'debts/payment-store', 'debts/store', 'allocation/spend-store',
    'accounts/store', 'products/store', 'suppliers/store',
    'ownership/owner-store', 'settings/users/store', 'settings/business',
];
foreach ($staffDenied as $route) {
    $check(!Permission::allows('staff', $route), "staff is denied {$route}");
}

// Admin may do financial/operational work but not owner-only records.
$check(Permission::allows('admin', 'finance/void'), 'admin may void a financial transaction');
$check(Permission::allows('admin', 'materials/adjust'), 'admin may adjust stock');
$check(Permission::allows('admin', 'purchasing/payment-store'), 'admin may record a supplier payment');
$check(Permission::allows('admin', 'orders/payment-void'), 'admin may void an order payment');
$check(!Permission::allows('admin', 'ownership'), 'admin cannot view ownership records');
$check(!Permission::allows('admin', 'ownership/owner-store'), 'admin cannot manage ownership records');
$check(!Permission::allows('admin', 'settings/users'), 'admin cannot manage users');
$check(!Permission::allows('admin', 'settings/business'), 'admin cannot change business-wide settings');

// Owner can do everything in the matrix.
$ownerDenied = array_values(array_filter(array_keys($matrix), static fn (string $route): bool => !Permission::allows('owner', $route)));
$check($ownerDenied === [], 'owner may access every protected route' . ($ownerDenied ? ': ' . implode(', ', $ownerDenied) : ''));

// No role / unknown role is always denied.
$check(!Permission::allows(null, 'dashboard'), 'an unauthenticated user is denied');
$check(!Permission::allows('', 'dashboard'), 'an empty role is denied');
$check(!Permission::allows('guest', 'dashboard'), 'an unknown role is denied');

echo "PASS: {$passed} checks\n";

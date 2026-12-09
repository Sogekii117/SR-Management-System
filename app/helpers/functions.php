<?php
/**
 * Global helper functions.
 */

use App\Core\Config;
use App\Core\Csrf;

if (!function_exists('e')) {
    /** Escape output for HTML. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('url')) {
    /** Build an application URL: url('orders/view', ['id' => 5]). */
    function url(string $route = 'dashboard', array $params = []): string
    {
        $query = array_merge(['r' => $route], $params);
        return BASE_URL . '/index.php?' . http_build_query($query);
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return BASE_URL . '/public/assets/' . ltrim($path, '/');
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('money')) {
    /** Format a number as currency using the configured symbol. */
    function money(float|int|string|null $amount, bool $withSymbol = true): string
    {
        $symbol = config('app.currency_symbol');
        if ($symbol === null) {
            $symbol = '₱';
        }
        $formatted = number_format((float) ($amount ?? 0), 2);
        return $withSymbol ? $symbol . ' ' . $formatted : $formatted;
    }
}

if (!function_exists('qty')) {
    /** Trim trailing zeros from a quantity for display. */
    function qty(float|int|string|null $value): string
    {
        $number = (float) ($value ?? 0);
        $text = rtrim(rtrim(number_format($number, 3, '.', ','), '0'), '.');
        return $text === '' ? '0' : $text;
    }
}

if (!function_exists('today')) {
    function today(): string
    {
        return date('Y-m-d');
    }
}

if (!function_exists('human_date')) {
    function human_date(?string $date): string
    {
        if (!$date) {
            return '—';
        }
        $ts = strtotime($date);
        return $ts ? date('M j, Y', $ts) : '—';
    }
}

if (!function_exists('badge_class')) {
    /** Bootstrap contextual class for a status string. */
    function badge_class(string $status): string
    {
        return match ($status) {
            'paid', 'completed', 'received', 'active' => 'success',
            'partial', 'in_progress', 'ordered', 'reserved' => 'warning',
            'overdue', 'cancelled', 'on_hold', 'void' => 'danger',
            'pending', 'draft', 'not_started' => 'secondary',
            'confirmed', 'consumed' => 'info',
            default => 'secondary',
        };
    }
}

if (!function_exists('status_label')) {
    function status_label(string $status): string
    {
        return ucwords(str_replace('_', ' ', $status));
    }
}

if (!function_exists('purchase_status_label')) {
    /** Friendly purchase order status while keeping the existing database values. */
    function purchase_status_label(string $status): string
    {
        return match ($status) {
            'draft'     => 'Draft',
            'ordered'   => 'Ordered',
            'partial'   => 'Partially received',
            'received'  => 'Fully received',
            'cancelled' => 'Cancelled',
            default     => status_label($status),
        };
    }
}

if (!function_exists('production_status_label')) {
    /** Friendly production labels while keeping the existing database values. */
    function production_status_label(string $status): string
    {
        return match ($status) {
            'not_started' => 'Pending',
            'in_progress' => 'In Progress',
            'on_hold'     => 'On Hold',
            'completed'   => 'Completed',
            default       => status_label($status),
        };
    }
}

if (!function_exists('payment_status')) {
    /** Derived payment status for an order row: unpaid | partial | paid. */
    function payment_status(array $order): string
    {
        $total = (float) ($order['total_amount'] ?? 0);
        $paid = (float) ($order['amount_paid'] ?? 0);
        if ($paid > 0 && $paid + 0.005 >= $total) {
            return 'paid';
        }
        return $paid > 0 ? 'partial' : 'unpaid';
    }
}

if (!function_exists('balance_of')) {
    function balance_of(array $order): float
    {
        return round((float) ($order['total_amount'] ?? 0) - (float) ($order['amount_paid'] ?? 0), 2);
    }
}

if (!function_exists('money_subnav')) {
    /** Shared sub-navigation for the Money section. */
    function money_subnav(string $active): array
    {
        $items = [
            ['label' => 'Overview', 'route' => 'finance', 'active' => $active === 'overview'],
            ['label' => 'Accounts', 'route' => 'accounts', 'active' => $active === 'accounts'],
            ['label' => 'Transactions', 'route' => 'finance/transactions', 'active' => $active === 'transactions'],
            ['label' => 'Transfer', 'route' => 'finance/transfer', 'active' => $active === 'transfer'],
            ['label' => 'Allocation', 'route' => 'allocation', 'active' => $active === 'allocation'],
            ['label' => 'Debts', 'route' => 'debts', 'active' => $active === 'debts'],
            ['label' => 'Ownership', 'route' => 'ownership', 'active' => $active === 'ownership'],
        ];
        return array_values(array_filter(
            $items,
            static fn (array $item): bool => \App\Core\Auth::can($item['route'])
        ));
    }
}

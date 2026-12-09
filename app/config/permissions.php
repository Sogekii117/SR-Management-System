<?php
/**
 * Route authorization matrix: route => minimum role.
 *
 * Roles are hierarchical: owner > admin > staff. Public auth entry points are
 * handled by the Router before this matrix is consulted. Every protected route
 * in app/config/routes.php is listed here so access is explicit, not implicit.
 */
return [
    // ---- Auth -------------------------------------------------------------
    'auth/logout'                       => 'staff',

    // ---- Dashboard --------------------------------------------------------
    'dashboard'                         => 'staff',

    // ---- Customers --------------------------------------------------------
    'customers'                         => 'staff',
    'customers/create'                  => 'staff',
    'customers/store'                   => 'staff',
    'customers/edit'                    => 'staff',
    'customers/update'                  => 'staff',
    'customers/view'                    => 'staff',
    'customers/archive'                 => 'admin',

    // ---- Products, variants, recipes and costing --------------------------
    'products'                          => 'staff',
    'products/view'                     => 'staff',
    'products/image'                    => 'staff',
    'products/variant-store'            => 'admin',
    'products/variant-edit'             => 'admin',
    'products/variant-update'           => 'admin',
    'products/variant-toggle'           => 'admin',
    'products/recipe'                   => 'admin',
    'products/recipe-item-store'        => 'admin',
    'products/recipe-item-edit'         => 'admin',
    'products/recipe-item-update'       => 'admin',
    'products/recipe-item-delete'       => 'admin',
    'products/cost-item-store'          => 'admin',
    'products/cost-item-toggle'         => 'admin',
    'products/cost-item-delete'         => 'admin',
    'products/create'                   => 'admin',
    'products/store'                    => 'admin',
    'products/edit'                     => 'admin',
    'products/update'                   => 'admin',
    'products/toggle'                   => 'admin',

    // ---- Orders -----------------------------------------------------------
    'orders'                            => 'staff',
    'orders/create'                     => 'staff',
    'orders/store'                      => 'staff',
    'orders/view'                       => 'staff',
    'orders/edit'                       => 'staff',
    'orders/update'                     => 'staff',
    'orders/cancel'                     => 'staff',
    'orders/status'                     => 'staff',
    'orders/payment-store'              => 'admin',
    'orders/payment-void'               => 'admin',
    'orders/item-edit'                  => 'staff',
    'orders/item-update'                => 'staff',
    'orders/item-add'                   => 'staff',
    'orders/item-remove'                => 'staff',
    'orders/reserve'                    => 'staff',
    'orders/release-reservations'       => 'staff',

    // ---- Production -------------------------------------------------------
    'production'                        => 'staff',
    'production/view'                   => 'staff',
    'production/update-status'          => 'staff',
    'production/add-note'               => 'staff',
    'production/instructions'           => 'staff',
    'production/issue'                  => 'staff',
    'production/reconcile'              => 'staff',

    // ---- Materials and stock ---------------------------------------------
    'materials'                         => 'staff',
    'materials/create'                  => 'admin',
    'materials/store'                   => 'admin',
    'materials/edit'                    => 'admin',
    'materials/update'                  => 'admin',
    'materials/toggle'                  => 'admin',
    'materials/delete'                  => 'admin',
    'materials/ledger'                  => 'staff',
    'materials/adjust'                  => 'admin',
    'materials/reverse-reconciliation'  => 'admin',

    // ---- Purchasing and suppliers ----------------------------------------
    'purchasing'                        => 'staff',
    'purchasing/create'                 => 'staff',
    'purchasing/store'                  => 'staff',
    'purchasing/view'                   => 'staff',
    'purchasing/receive'                => 'staff',
    'purchasing/receive-store'          => 'staff',
    'purchasing/item-store'             => 'staff',
    'purchasing/item-update'            => 'staff',
    'purchasing/item-delete'            => 'staff',
    'purchasing/update-header'          => 'staff',
    'purchasing/place'                  => 'staff',
    'purchasing/cancel'                 => 'staff',
    'purchasing/payment-store'          => 'admin',
    'purchasing/payment-void'           => 'admin',
    'purchasing/history'                => 'staff',
    'purchasing/replenishment'          => 'staff',
    'purchasing/replenish'              => 'staff',
    'suppliers'                         => 'staff',
    'suppliers/create'                  => 'admin',
    'suppliers/store'                   => 'admin',
    'suppliers/edit'                    => 'admin',
    'suppliers/update'                  => 'admin',
    'suppliers/view'                    => 'staff',
    'suppliers/archive'                 => 'admin',
    'suppliers/material-store'          => 'admin',
    'suppliers/material-delete'         => 'admin',

    // ---- Finance and accounts --------------------------------------------
    'finance'                           => 'staff',
    'finance/transactions'              => 'staff',
    'finance/transaction-store'         => 'admin',
    'finance/transfer'                  => 'admin',
    'finance/transfer-store'            => 'admin',
    'finance/void'                      => 'admin',
    'accounts'                          => 'staff',
    'accounts/create'                   => 'admin',
    'accounts/store'                    => 'admin',
    'accounts/edit'                     => 'admin',
    'accounts/update'                   => 'admin',

    // ---- Money allocation ------------------------------------------------
    'allocation'                        => 'staff',
    'allocation/fund'                   => 'staff',
    'allocation/transaction'            => 'staff',
    'allocation/process'                => 'admin',
    'allocation/rule-store'             => 'admin',
    'allocation/rule-toggle'            => 'admin',
    'allocation/rule-delete'            => 'admin',
    'allocation/rule-priority'          => 'admin',
    'allocation/manual-store'           => 'admin',
    'allocation/reassign-store'         => 'admin',
    'allocation/spend-store'            => 'admin',
    'allocation/reserve-store'          => 'admin',
    'allocation/create'                 => 'admin',
    'allocation/store'                  => 'admin',

    // ---- Debts ------------------------------------------------------------
    'debts'                             => 'staff',
    'debts/create'                      => 'admin',
    'debts/store'                       => 'admin',
    'debts/view'                        => 'staff',
    'debts/payment-store'               => 'admin',
    'debts/payment-void'                => 'admin',
    'debts/cancel'                      => 'admin',

    // ---- Ownership (owners only) -----------------------------------------
    'ownership'                         => 'owner',
    'ownership/owner-store'             => 'owner',
    'ownership/share-store'             => 'owner',
    'ownership/contribution-store'      => 'owner',
    'ownership/withdrawal-store'        => 'owner',
    'ownership/distribution-store'      => 'owner',

    // ---- Reports ----------------------------------------------------------
    'reports'                           => 'staff',
    'reports/sales'                     => 'staff',
    'reports/orders'                    => 'staff',
    'reports/production'                => 'staff',
    'reports/stock'                     => 'staff',
    'reports/income-expenses'           => 'staff',
    'reports/debts'                     => 'staff',

    // ---- Settings (owners only) ------------------------------------------
    'settings'                          => 'owner',
    'settings/business'                 => 'owner',
    'settings/users'                    => 'owner',
    'settings/users/store'              => 'owner',
    'settings/users/toggle'             => 'owner',
    'settings/taxonomy'                 => 'owner',
    'settings/taxonomy-store'           => 'owner',
    'settings/taxonomy-toggle'          => 'owner',
    'settings/taxonomy-delete'          => 'owner',
    'settings/activity'                 => 'owner',
    'settings/conversions'              => 'owner',
    'settings/conversions-store'        => 'owner',
    'settings/conversions-delete'       => 'owner',
];

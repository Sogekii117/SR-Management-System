# SR Prints Management System

A centralized management system for **SR Prints**, a small printing business. It tracks
customer orders, the product catalog and pricing, production jobs, raw-material inventory,
suppliers and purchasing, money (accounts, income, expenses, transfers), internal money
allocation, debts, business ownership, and reports.

This is an internal business tool — **not** an online store or public ordering site.

The repository is the working application: every module (orders, production, materials,
purchasing, money, allocation, debts, ownership, reports and settings) runs against a real
MySQL database. Access is role-based (`owner`, `admin`, `staff`) and enforced on the server
for every route.

---

## Technology stack

| Layer     | Choice |
|-----------|--------|
| Server    | PHP 8.5 (XAMPP) |
| Database  | MySQL / MariaDB 10.11 (XAMPP), InnoDB, `utf8mb4` |
| Frontend  | HTML5, CSS3, JavaScript, Bootstrap 5 (bundled locally) |
| Charts    | Chart.js (bundled locally, reserved for later phases) |
| Access    | PDO with prepared statements |
| Local dev | XAMPP |

No PHP framework, Node backend, React/Vue, PostgreSQL, Supabase, Firebase or cloud services
are used. The app runs fully offline from XAMPP.

---

## Folder structure

```text
srprints/
├── index.php                  # Front controller (entry point)
├── bootstrap.php              # Paths, autoloader, config, error handling, session
├── .htaccess                  # Blocks direct access to internal folders (Apache)
│
├── app/
│   ├── config/                # config.php, database.php, routes.php, permissions.php
│   ├── core/                  # Config, Database, Router, Controller, View, Session,
│   │                          # Auth, Permission, Csrf, Flash, Validator, ActivityLog, Uploader
│   ├── helpers/functions.php   # e(), url(), money(), qty(), sub-navigation, etc.
│   ├── models/                # BaseModel + entity models (Customer, Product, ...)
│   ├── services/              # OrderService, FinanceService, StockService, NumberGenerator
│   ├── controllers/           # (module controllers live under modules/)
│   └── middleware/            # Reserved
│
├── modules/                   # One folder per business module
│   ├── auth/         dashboard/     customers/    products/
│   ├── orders/       production/    materials/    purchasing/
│   ├── finance/      money_allocation/  debts/     ownership/
│   ├── reports/      settings/
│   │   └── <module>/controllers/*.php  and  views/*.php
│
├── database/
│   └── install.sql            # Full schema + reference-data seeds
│
├── public/assets/
│   ├── css/   (bootstrap.min.css, app.css)
│   ├── js/    (bootstrap.bundle.min.js, app.js, chart.umd.min.js)
│   └── images/
│
├── storage/
│   ├── logs/                  # php-error.log
│   └── uploads/               # secure upload target
└── README.md
```

> **Structure note:** the front controller is `srprints/index.php` at the project root
> instead of `public/index.php`. In XAMPP the web root is `htdocs`, so this keeps the app
> reachable at `http://localhost/srprints/` while still separating internals (`app/`,
> `modules/`, `database/`, `storage/`) from public assets (`public/assets/`). The `.htaccess`
> denies direct web access to the internal folders when served through Apache.

---

## Requirements

- XAMPP with **PHP 8.1+** (developed on PHP 8.5) and **MySQL/MariaDB**.
- `pdo_mysql` PHP extension (enabled by default in XAMPP).

---

## Installation

1. **Place the project** in the XAMPP web root:
   `C:\xampp\htdocs\srprints`

2. **Start Apache and MySQL** from the XAMPP Control Panel.

3. **Create the database** (schema + seed data + 33 tables):
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\install.sql
   ```
   This creates `srprints_db`, all tables, foreign keys, indexes, and seeds reference data
   (sales channels, categories, units, financial accounts, allocation categories, settings).
   It deliberately seeds **no user accounts**.

   Then apply the product catalog / materials migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\001_product_catalog_bom.sql
   ```
   It adds variants, recipes, unit conversions, requirement snapshots, reservations and
   production material issues.

   Then apply the material-specific conversion migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\002_material_unit_conversions.sql
   ```
   It ties each conversion to a material, adds order units to purchase items, and
   **deactivates any old global conversions** (they must be reassigned in Settings).

   Then apply the supplier links migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\003_supplier_online_links.sql
   ```
   It adds Shopee, TikTok and website links to suppliers.

   Then apply the money allocation engine migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\004_allocation_engine.sql
   ```
   It adds allocation rules and extends allocation records with direction, record type,
   processing status, the source financial transaction and rule used. Existing allocation
   records are preserved and treated as manual allocations.

   Then apply the Phase 1 order workflow migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\005_order_workflow.sql
   ```
   It widens order-item specifications to TEXT, adds payment reference/void/duplicate-token
   fields, indexes due dates, and removes the legacy `in_production` value from order status
   (existing rows become `confirmed`; production status stays in `production_jobs`).

   Then apply the Phase 2 product pricing migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\006_product_pricing.sql
   ```
   It adds product codes, price modes/markups/rates, variant SKUs and dimensions, the
   `product_cost_items` table, and order-item cost/price-adjustment snapshots.

   Then apply the Phase 3 production migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\007_production_management.sql
   ```
   It adds expected completion dates and assignees to production jobs, enforces one job per
   order item, backfills expected dates from order due dates, and creates the append-only
   `production_job_notes` table.

   Then apply the Phase 4 inventory migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\008_inventory_automation.sql
   ```
   It adds submission tokens for material issues and purchase receipts, reservation audit
   timestamps, a movement reversal link, and the append-only
   `production_material_reconciliations` history table.

   Then apply the Phase 5 purchasing migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\009_phase5_purchasing_suppliers.sql
   ```
   It adds charges/discount and workflow timestamps to purchase orders, immutable
   snapshots (material name, unit conversion, converted stock quantities) to purchase
   order items, the `supplier_materials` relationship table, and the `supplier_payments`
   table. Existing purchase orders, receipts, stock movements and money transactions are
   preserved.

   Then apply the Phase 6 finance reliability migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\010_phase6_finance_reliability.sql
   ```
   It adds void audit fields and duplicate-submission tokens to financial transactions,
   transfer headers and allocation records. Existing money and allocation history is
   preserved unchanged.

   Then apply the optional order name migration:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\srprints\database\migrations\011_order_name.sql
   ```
   It adds a nullable order name used for display and search. Existing orders keep their
   generated order number and continue to work without a name.

4. **Check database credentials.** Defaults in `app/config/database.php` match a stock
   XAMPP install (`root`, empty password, `127.0.0.1:3306`). Override with environment
   variables `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` rather than editing
   credentials into source control.

5. **Open the app:** `http://localhost/srprints/`

---

## Initial owner account setup

There is no public registration. On first run, the login page links to a one-time setup
screen (`index.php?r=auth/setup`):

- Create **Owner 1** (required) and optionally **Owner 2**.
- Passwords are hashed with `password_hash()`; minimum 8 characters.
- Owner profiles are created with ownership shares (50/50 when two owners are created).
- The setup screen is **automatically locked** once any user exists.
- No credentials are hardcoded anywhere in the source.

Additional users can be added later in **Settings → Users**.

---

## Demo data for testing

`database/seeds/demo_seeder.php` fills the database with a coherent demo dataset
(customers, products, materials with stock movements, suppliers, orders with production
jobs and payments, purchase orders and receipts, money transactions, allocations, debts and
ownership records). It writes through the application services so the data is internally
consistent.

```bat
:: only seeds when the database is empty; refuses otherwise
C:\xampp\php\php.exe database\seeds\demo_seeder.php

:: wipe existing business data first, then seed
C:\xampp\php\php.exe database\seeds\demo_seeder.php --reset
```

Demo logins created by the seeder:

| Username | Password |
|----------|----------|
| `maria`  | `OwnerPass123` |
| `jose`   | `OwnerPass456` |

> **Warning:** the seeder is for testing only. `--reset` permanently deletes existing
> business data and user accounts, and the demo passwords are weak and well known. Never
> run it against real data.

---

## Running

- Web app: `http://localhost/srprints/`
- Log in, then use the sidebar: **Overview, Orders, Production, Materials, Money, Reports, Settings**.
- Related pages live inside each section (e.g. Customers and Products under Orders;
  Purchase orders and Suppliers under Materials; Allocation, Debts and Ownership under Money).

For quick local testing without Apache you can also run PHP's built-in server:
```bat
C:\xampp\php\php.exe -S 127.0.0.1:8123 -t C:\xampp\htdocs\srprints
```
then open `http://127.0.0.1:8123/index.php`. (The built-in server does not process
`.htaccess`, so use Apache for the folder-protection behavior.)

---

## Roles and permissions

Authorization is enforced centrally in `App\Core\Permission` and checked by the router
before a controller runs. The UI hides links a role cannot use, but that is only a
convenience: a direct request to a forbidden route returns **403** regardless of the UI.

Roles are hierarchical: **owner > admin > staff**.

| Area | staff | admin | owner |
|------|-------|-------|-------|
| Dashboard, reports, customer/product/order/production/purchase/material views | yes | yes | yes |
| Orders: create, edit, status, cancel, items, reservations | yes | yes | yes |
| Production: status, notes, instructions, material issue/reconcile | yes | yes | yes |
| Purchasing: create, edit lines, place, receive, cancel, history, replenishment | yes | yes | yes |
| Customers archive, product catalog/pricing, material master data, supplier records | no | yes | yes |
| Money: record income/expense, transfer, void, order/supplier/debt payments | no | yes | yes |
| Stock adjustments and reconciliation reversals | no | yes | yes |
| Accounts, allocation rules and fund spending | no | yes | yes |
| Ownership records (view and write) | no | no | yes |
| Settings: business info, users, categories/units, conversions, activity log | no | no | yes |

Every route's exact minimum role is listed in `app/config/permissions.php`. The
authorization test asserts that every protected route has an entry and that staff cannot
reach money-changing, stock-adjustment, ownership or settings actions.

---

## Debug mode

`app/config/config.php` sets `debug` to **off by default**. To enable detailed errors
locally, set the environment variable before starting the server:

```bat
set APP_DEBUG=1
C:\xampp\php\php.exe -S 127.0.0.1:8123 -t C:\xampp\htdocs\srprints
```

Even when debug is on, exceptions are written to `storage/logs/php-error.log`; normal
responses never include stack traces or credentials when debug is off.

---

## Feature summary

- **Auth:** login, logout, first-run owner setup, session regeneration, protected routes,
  CSRF on every POST, activity logging.
- **Overview:** live counts (active orders, jobs awaiting/in production, unpaid balance),
  low-stock alerts, recent orders and recent money activity from real data.
- **Customers:** list/search with active/archived filter, create, edit, view with order
  history, per-customer order count, total purchases and outstanding balance, archive/restore
  (customers with history are never deleted).
- **Products & pricing:** catalog list/search with category and status filters, product code,
  create/edit/archive, image, description, pricing method, manual/base price, price mode
  (manual, cost + fixed markup, cost + percent markup), rate and billable units for per-sheet
  and dimension pricing, and a per-product/variant cost + margin preview.
- **Product catalog, variants & recipes:** product images, multiple independently configured
  variants (name, SKU, dimensions, width/height, dimension unit, price, rate, billable units),
  and per-product or per-variant material recipes with wastage allowances, editable material
  usage, notes and estimated material cost. Unit conversions are material-specific and
  configurable, and an order item snapshots its material requirements and estimated unit cost
  so later recipe or price edits never change existing orders.
- **Production costs:** optional per-product or per-variant cost components (labor,
  electricity, packaging, overhead) as fixed amounts or a percentage of material cost, with
  estimated total cost, gross profit and gross margin.
- **Unit conversion & purchasing in any unit:** each conversion belongs to one material
  (e.g. Photo Paper 1 Pack = 500 Sheets, Sticker Paper 1 Pack = 100 Sheets). Purchase items
  can be ordered in Packs and are converted into the material's stock unit when received.
- **Orders:** create with multiple products, variants, custom specifications, quantity, unit
  price, line discounts and order discount; register a new customer inline; server-computed
  totals; initial payment into an account; automatic **one production job per order item**;
  detail page with customer info, payment summary and activity history; validated status
  transitions (pending → confirmed → completed, cancel/reopen with reasons); item add/edit/
  remove with production/reservation guards and snapshot-safe recalculation; follow-up
  payments with reference numbers, duplicate-submit protection and void/refund. Order-line
  prices are **snapshots** and never change when the product price changes.
- **Production:** dashboard with friendly status counts, search and filters, overdue
  highlighting and a prioritised job list; job detail with product/order/production
  information, validated status transitions (start, hold, resume, complete, reopen),
  expected and actual dates, assignment, production instructions, append-only notes and a
  full production history. The order detail shows derived production progress without
  changing order or payment status. Material issuing to production and actual-usage
  reconciliation remain available; starting production never deducts stock.
- **Materials:** materials CRUD, a **stock-movement ledger** (initial, purchase receipt,
  production issue, adjustment, reconciliation return, damage, reversal), physical /
  reserved / available / issued-to-production / on-order display (all derived from the
  existing ledger and reservations), low-stock, out-of-stock and order-shortage indicators,
  reservation and reconciliation history, and physical-count or typed adjustments with a
  reason and author.
- **Purchasing & suppliers:** supplier CRUD, purchase orders with line items, partial
  deliveries, duplicate-protected receipts that convert purchase units into each material's
  stock unit and create inventory movements only when received, and automatic PO status.
- **Money:** accounts (cash/GCash/Maya/bank/other) with live balances, income/expense
  entry, account **transfers** (recorded as two ledger rows, never income/expense),
  transaction history and voiding with an audit trail.
- **Money allocation:** eligible incoming money (customer payments and other income) is
  automatically split into designated funds by configurable rules (percentage, fixed or
  fill-to-target, with priority, caps and active state). Funds track allocated, used and
  remaining balances; unallocated money can be designated manually, reassigned between
  funds, or spent from a fund (which records a real expense). Transfers, owner
  contributions/withdrawals and debt payments never trigger allocation. Allocation is only
  an internal designation and never changes an account balance.
- **Debts:** creditors, balances, due dates, linked purchase orders, payment history;
  payments create a single linked expense.
- **Ownership:** owners, shares, and separate capital contributions, withdrawals and
  profit distributions, each with its own ledger transaction type.
- **Reports:** sales, orders, production, material stock, income/expenses, outstanding
  debts — all from real data with date ranges where relevant.
- **Settings:** business info, user accounts, sales channels, product/material categories,
  units, allocation categories, financial accounts, activity log.

---

## Money allocation engine

Allocation is an internal designation of business money. It never creates cash and never
changes a `financial_accounts` balance; the money ledger stays the single source of truth
for actual cash.

**What triggers it:** whenever an eligible financial transaction is recorded through
`FinanceService::record()` - customer payments (order payments) and other business income.
The engine runs in the same database transaction as the receipt, so a failure rolls the
whole receipt back instead of leaving a half-allocated payment.

**What never triggers it:** account transfers (`transfer_in`/`transfer_out`), owner capital
contributions, owner withdrawals, profit distributions, debt payments, expenses,
adjustments, internal fund reassignments and reversals. A Cash-to-GCash transfer is not
revenue, and an owner contribution is not sales income.

**Allocation base:** for an eligible amount `A`,

```text
base = A - reserve
reserve = fixed reserve + A × reserve percent / 100
```

Both reserve values are configurable on the Allocation page (default 0). Rules then allocate
from that base in priority order and can never allocate more than the base. Existing
business obligations belong in the owner's rules (for example a Materials percentage, a Debt
Payments target or a Savings target); the system does not invent percentages or expense
amounts.

**Rule methods:** percentage of the base, fixed amount, or fill-to-target (allocates until the
fund reaches a target balance). Every rule also has a priority, an optional maximum per run,
and an active flag. Rules are managed from the Allocation page; funds are managed in
Settings → Categories & units → Allocation categories.

**Fund balances:** each fund shows total allocated in, total used (spending), and remaining
designation. Spending from a fund records a real expense in a chosen account and reduces the
fund's remaining balance. Reassigning moves designation between funds without touching
accounts. Every allocation record keeps its source transaction, rule, amount, date, status
(`applied`, `partial`, `skipped`, `reversed`) and notes.

**Reversals:** voiding a transaction that produced allocations keeps the original records
(marked `reversed`) and adds offsetting reversal records, so fund balances are restored and
the audit trail is preserved. A transaction is never allocated twice.

Run the allocation integration test (it cleans up after itself):

```bat
C:\xampp\php\php.exe tests\allocation_engine_test.php
```

---

## Product pricing and costing

Material cost per unit is the sum over a product's (or variant's) recipe of:

```text
(recipe quantity + wastage %) converted to the material's stock unit
× the material's recorded cost per stock unit
```

Conversions are always material-specific. If a conversion is missing, or a material has no
recorded cost, the line is flagged and the total is not silently treated as free.

Additional cost components (labor, electricity, packaging, overhead, ...) can be added per
product or variant as either a fixed amount or a percentage of material cost. Together they
give the estimated total production cost, gross profit and gross margin.

Suggested selling price precedence:

1. per-sheet / dimension formulas when a rate is configured (`rate × billable units` or
   `rate × width × height`);
2. cost-plus markup when the product's price mode is `markup_fixed` or `markup_percent`;
3. the manual price (variant selling price, else product base price).

Suggestions are never written back automatically. Changing material costs or recipes shows a
new suggestion, but the owner keeps the final selling price. When a product is added to an
order, the calculated price, the agreed price, the estimated unit cost, the adjustment reason
and the material requirement snapshot are all stored on the order item.

---

## Order workflow

Order status is separate from production status (`production_jobs`) and payment status
(derived from non-void payments).

Allowed order status transitions:

| From        | To                     |
|-------------|------------------------|
| `pending`   | `confirmed`, `cancelled` |
| `confirmed` | `completed`, `cancelled` |
| `completed` | `confirmed` (reopen)   |
| `cancelled` | `pending` (reopen)     |

Cancelling and reopening require a reason. Cancelling releases active material
reservations but never deletes payments; payments must be voided/refunded explicitly.
Payments are recorded from the order page with an account, method, reference and notes;
each payment creates exactly one financial transaction inside a database transaction and
is protected against duplicate submission. Voiding a payment keeps the payment and ledger
rows (marked void) and reverses any money allocations. Order totals, balances and payment
status are always recalculated on the server.

Order items can be added, edited or removed only while the order is pending/confirmed and
production has not started, with no reserved or issued materials. Quantity edits scale the
existing material requirement snapshot rather than re-reading the current recipe.

---

## Inventory workflow

The authoritative balances are derived, not stored as editable columns:

- **Physical stock** = sum of `material_stock_movements` (in − out).
- **Reserved** = active `stock_reservations` (never changes physical stock).
- **Available** = physical − reserved.
- **Issued to production** = issue lines minus applied reconciliations.
- **On order** = outstanding open purchase-order lines converted to the stock unit.

Confirming an order runs an idempotent reservation sync from the order item's saved
requirement snapshot. Revisiting never duplicates reservations, multiple items using the
same material combine correctly, and partial reservations report the shortage instead of
pretending stock exists. Cancelling releases only active reservations, never issued material.

Issuing materials is explicit (per material or all remaining) and caps at the job's own
reservation plus unreserved physical stock, so one order cannot consume another's
reservation. Every issue line has its own stock movement and unique submission token.
Reconciliation requires `consumed + returned + wasted = outstanding issued`: returned
material goes back to stock, while consumed and wasted are not deducted a second time.
Corrections reverse the reconciliation with a traceable adjustment instead of overwriting it.

Purchase receiving converts the ordered unit into the material's stock unit, increases
stock only on receipt, supports partial deliveries and rejects duplicate submissions.
Inventory adjustments record the difference between a physical count and the system
quantity (or a typed movement) with a reason, author and ledger entry.

---

## Purchasing, suppliers and supplier payments

Purchasing lives under **Materials → Purchase orders / Suppliers / Purchase history /
Replenishment**.

- **Suppliers:** create, edit, view, archive/restore, search and filter active vs archived.
  A supplier may supply many materials and a material may have many suppliers
  (`supplier_materials`, with the supplier's own material name, last known price, purchase
  unit and notes). The supplier detail page shows linked materials, purchase order counts,
  outstanding orders, received purchase value (from actual receipt snapshots), recent
  purchases and payment history.
- **Purchase orders:** create with a supplier, dates, materials, quantities, purchase unit,
  unit price, shipping/other charges and discount; save as draft or place the order. Every
  line snapshots the material name, the material-specific unit conversion used, the
  converted stock quantity and the normalized per-stock-unit cost, so later material,
  price or conversion edits never rewrite history. Editing an outstanding line can never
  drop below what was already received, and received lines cannot be removed.
- **Status workflow:** `draft → ordered → partial → received`, with `cancelled` reachable
  from draft/ordered/partial. Fully received orders are terminal. Cancelling keeps receipts,
  received quantities and stock exactly as they were; it never reverses received material.
- **Receiving:** reuses the Phase 4 receipt service (material-specific conversion, partial
  deliveries, duplicate-submission tokens). Only an ordered or partially received order can
  be received, and inventory increases exactly once per successful receipt. Creating or
  editing a purchase order never moves stock.
- **Purchase history:** per material, purchase date, supplier, PO number, quantity, unit,
  unit price, total, received quantity and status. Prices are also shown per stock unit so
  a price per pack and a price per sheet are never compared directly. Last, previous,
  lowest and highest recorded prices are summarized per material.
- **Replenishment:** low, short or below-minimum materials are listed with physical,
  reserved, available, minimum, shortage and outstanding purchase quantities. Selected
  materials are carried into a new purchase order, but the supplier, quantity, unit and
  price are still chosen by the user. Nothing is ordered automatically.
- **Supplier payments:** an optional supplier/purchase-order payable separate from
  purchasing. Each payment creates exactly one `supplier_payment` money-ledger row (with
  account, date, method and reference), supports partial payments, is duplicate-protected,
  and is voided (never deleted) together with its ledger row. A payment linked to a
  purchase order is validated on the server against that order's remaining payable
  (received value from receipt snapshots minus non-void payments), so it cannot overpay the
  order. General supplier payments remain supported; if they exceed the received value the
  supplier balance is shown as a **credit**. Receiving stock never creates money and
  supplier payments never trigger money allocation.

---

## Production workflow

Each order item has exactly one production job (enforced by a unique index). Production
status is separate from order status and payment status.

Friendly labels map to the existing database values:

| Shown       | Database value |
|-------------|----------------|
| Pending     | `not_started`  |
| In Progress | `in_progress`  |
| On Hold     | `on_hold`      |
| Completed   | `completed`    |

Allowed transitions:

| From        | To                        |
|-------------|---------------------------|
| Pending     | In Progress, On Hold      |
| In Progress | On Hold, Completed        |
| On Hold     | In Progress               |
| Completed   | In Progress (reopen)      |

Starting a job records its start date; completing records the completion date. Expected
completion defaults from the order due date and can be edited. Assignment is optional.

Order production progress is derived (`completed jobs / total jobs`). It never changes the
order status or payment status automatically - releasing or completing the order remains a
separate action.

Production notes are append-only (`production_job_notes`, with author and timestamp).
Status changes, notes, instruction edits, material issues and reconciliations are kept in
the activity history. Editing or cancelling an order does not delete production history.

Production never deducts stock by itself. Stock only moves through the existing explicit
material issue and reconciliation actions; full inventory automation is deferred.

---

## Key design decisions

- **Query-string routing** (`index.php?r=module/action`) so the app works from any
  subfolder without rewrite rules.
- **Stock is a ledger, not a column.** On-hand quantity is always `SUM(in) − SUM(out)` of
  `material_stock_movements`; `stock_reservations` is prepared for later phases.
- **Money is a ledger.** Every cash movement is a `financial_transactions` row. Account
  balance = opening balance + signed ledger sum (voids excluded). Transfers are two rows
  sharing a `transfer_group_id`. Allocation is a separate, non-balance-affecting table.
- **Historical accuracy:** order items store product name, pricing method and both the
  calculated (list) price and the final manual price at the time of sale.
- **No hard deletes of financial/inventory history:** records are cancelled, voided or
  archived with an audit trail.
- **Server-side trust boundary:** prices, totals, balances and permissions are always
  recalculated or validated on the server; posted totals are ignored.
- **Transactions:** order creation, payments, transfers, receipts, debt payments and owner
  movements run inside `Database::transaction()`. Nested calls use savepoints, so composed
  services (for example payment + allocation + status change) stay atomic and can roll back
  independently.

---

## Security

- PDO prepared statements everywhere.
- `password_hash()` / `password_verify()`.
- Hardened session cookies (HttpOnly, SameSite=Lax), regenerate on login/logout.
- CSRF token required for all POST requests (central check in the router).
- Output escaped through `e()`; input validated server-side.
- All routes except the auth entry points require a logged-in user.
- Credentials come from config/environment, never hardcoded.
- `storage/uploads` is only written through `Uploader` (extension + real-MIME + size checks).
- Errors are logged to `storage/logs/php-error.log`; debug detail is off by default in
  `app/config/config.php` and can be enabled locally with `APP_DEBUG=1`. Detailed errors
  are always written to the log, never exposed in normal responses.
- Role-based authorization is enforced server-side for every route (`App\Core\Permission`);
  see the permission matrix above.

---

## Verification performed

- `php -l` on all PHP files: clean.
- Full HTTP smoke test of all module pages and detail/edit pages (HTTP 200, no errors).
- End-to-end functional tests via HTTP, checking the database:
  customer/product/material creation, material opening stock, order totals computed
  server-side, one production job per item, initial + follow-up payments refreshing the
  order balance, production status updates, purchase receipt adding stock and closing the
  PO, manual income, transfers creating two non-income rows, allocation, debt payment
  reducing the balance and creating one linked expense, owner contribution with ledger
  entry, settings taxonomy add, **order price snapshot unchanged after a product price
  edit**, and **a forged posted total being ignored**.
- Security checks: unauthenticated access redirects to login; POST without CSRF returns 419;
  logout clears the session.
- Money allocation engine: `tests/allocation_engine_test.php` verifies automatic allocation on
  customer payments and income, rule application (percentage, fixed, target), fund balance
  updates, unchanged account balances, no allocation for contributions/transfers/debt
  payments, no double allocation, no over-allocation, manual allocation limits, fund spending,
  reassignment and reversal. 20 checks pass.
- Phase 1 order/customer workflow: `tests/order_workflow_test.php` verifies customer add/edit/
  search, multi-product orders with variants and specifications, server-side totals and
  discounts, one production job per item, material requirement snapshots from the recipe,
  account/allocation effects of payments, partial and final payments, payment status,
  duplicate-submission and overpayment rejection, item quantity edits (totals, snapshot
  scaling, production job quantity, payments intact), item add/remove, different variants,
  inline customer creation, cancellation with reason and preserved history, invalid-transition
  rejection, reopen, payment void with ledger/allocation reversal, and customer totals.
  38 checks pass. The test runs in a transaction that is rolled back.
- Phase 2 product pricing: `tests/product_pricing_test.php` verifies product/variant/recipe
  creation, separate A4/A3 recipes, multiple materials, material-specific pack-to-sheet
  conversion (and no reuse across materials), material and total production cost, gross
  profit/margin, fixed, cost-plus, per-sheet and dimension pricing, order integration with
  the correct variant and recipe snapshot, calculated vs agreed price retention, unchanged
  historical orders after product/recipe edits, and missing material-cost flagging.
  21 checks pass. The test runs in a transaction that is rolled back.
- Phase 3 production workflow: `tests/production_workflow_test.php` verifies one job per order
  item, expected dates from the order, starting one job without affecting others, hold/resume,
  partial completion, all-jobs completion, separate order/payment status, multiple notes,
  preserved history, rejected invalid transitions, reopen with history, no duplicate jobs,
  cancellation keeping production history, and no stock deduction from production start.
  30 checks pass. The test runs in a transaction that is rolled back.
- Phase 4 inventory automation: `tests/inventory_automation_test.php` verifies automatic
  reservation on order confirmation (without changing physical stock), idempotent re-sync,
  combined reservations, partial reservation on shortage, release on cancellation, partial
  and full issuing with reservation reduction, duplicate issue tokens, over-issue rejection,
  reconciliation with returned stock and no double deduction, repeat-reconciliation
  rejection, correction reversal preserving history, partial reconciliation across materials,
  purchase receiving (no stock before receipt, material-specific pack conversions, partial
  receiving, duplicate receipt rejection), physical-count adjustments, chronological history,
  movement traceability, unique issue movements, reservation history, and no money
  allocation from stock movements. 42 checks pass. The test runs in a transaction that is
  rolled back.
- Phase 5 purchasing and suppliers: `tests/phase5_purchasing_test.php` verifies supplier and
  material links (many-to-many), line snapshots and material-specific conversion, order
  totals with shipping/discount, no stock or expense from creating an order, draft
  receiving rejection, placement, partial and full receiving, duplicate receipt rejection,
  quantity edits that cannot drop below received, removing received lines rejection,
  cancellation that keeps received stock and receipts, cancelled-order receiving rejection,
  exactly one ledger row per supplier payment, no allocation from supplier payments,
  duplicate payment rejection, linked-purchase-order overpayment rejection, payment
  voiding, general supplier payments (including overpayment shown as a credit), draft and
  cancelled-draft lines not changing the supplier last price, and received value from
  receipt snapshots. 48 checks pass. The test runs in a transaction that is rolled back.
- Authorization: `tests/authorization_test.php` verifies that every protected route has an
  explicit permission entry, that staff keeps ordinary order/production/purchasing work but
  cannot reach money-changing, stock-adjustment, ownership or settings actions, that admin
  is denied owner-only records, that owner may access every route, and that missing or
  unknown roles are denied. 43 checks pass and no database writes are made.

---

## Deferred to later phases (current limitations)

- Online-store / Shopee integration and any external APIs.
- Advanced pricing rules beyond rate × sheets / rate × dimensions (e.g. tiered volume
  pricing); the fields and calculator exist and prices remain owner-controlled.
- Inventory forecasting and automatic purchase suggestions (warnings exist; POs are never
  created automatically).
- Advanced production scheduling and configurable production steps.

- Full accounting and bank reconciliations.
- Advanced analytics/charts (Chart.js is bundled and ready).
- Notifications and external integrations.
- Final polished dashboard design, animations, AI features.
- File upload UI (the secure `Uploader` foundation exists but no module uses it yet).
- Order items can only be added/edited/removed while the order is pending or confirmed
  **and** production has not started, and no materials are reserved or issued. To swap a
  product, remove the old item and add the new one. Once production starts, cancel/recreate
  or reconcile through the Production module instead.
- Voiding a transaction created by another record (payment, debt, owner) must be done from
  that record; the Money screen blocks it to avoid inconsistent history.

---

## Troubleshooting

- **"could not find driver" / DB error:** ensure MySQL is running and `pdo_mysql` is enabled
  in `php.ini`; confirm the database name and credentials.
- **Page appears unstyled:** confirm `public/assets` was copied intact.
- **Setup link missing:** setup locks itself after the first user is created. Manage users in
  **Settings → Users**.
- **Cannot access `app/` or `database/` in the browser:** that is expected (`.htaccess`).

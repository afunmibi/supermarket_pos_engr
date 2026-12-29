# Engineering & Technical Documentation

**System:** Supermarket / Beverage Multi-Branch POS & Inventory Management System (`supermarket_pos_engr`)  
**Stack:** Laravel 13 (PHP 8.3+) · React 19 (Vite 8) · Tailwind CSS v4 · MySQL · Laravel Sanctum · Spatie Permission · DomPDF  
**Last Updated:** 2026-11-29

---

## 1. System Architecture Overview

The application is a **multi-branch Point of Sale (POS), inventory, purchasing, accounting, and reporting platform** structured as a **decoupled Single-Page Application (SPA)** backed by a **RESTful JSON API** within a single Laravel monolith.

- **Head Office (Main Store):** The branch marked `is_default = true`. Holds global oversight (for `super_admin` / `admin`), dispatches stock transfers to branch outlets, supports part-payment/credit sales, and prints permanently on **80mm** thermal paper.
- **Branch Outlets:** Independent branches (`is_default = false`) with isolated stock, isolated customer lists, branch-scoped sales/reports/audit logs, optional carton/pack/wholesale pricing, full-payment-only checkout, and permanent **58mm XPrinter** receipts.

```mermaid
flowchart LR
    subgraph Client ["Browser / POS Terminal (React 19 SPA)"]
        UI["React Pages & POS Till"]
        AuthCtx["AuthContext (Sanctum Token + RBAC)"]
        API["Axios Client (api.js)"]
        Print["Thermal Print Portal (58mm / 80mm)"]
    end

    subgraph Server ["Laravel 13 Backend (PHP 8.3+)"]
        MW["Middleware: auth:sanctum, EnsureUserIsActive, permission:*"]
        Ctrl["API Controllers (24 Modules)"]
        PDF["DomPDF Receipt & Report Exporter"]
        Models["Eloquent Models (33 Entities)"]
    end

    subgraph Data ["Persistence"]
        DB[("MySQL Database")]
        FS["Local Storage (uploads / logos)"]
    end

    UI --> AuthCtx --> API
    UI --> Print
    API -- "HTTPS JSON + Bearer Token" --> MW --> Ctrl
    Ctrl --> Models --> DB
    Ctrl --> PDF
    Ctrl --> FS
```

### 1.1 Technology Stack

| Layer | Technology | Version | Purpose |
| :--- | :--- | :--- | :--- |
| **Runtime** | PHP | `^8.3` | Backend execution |
| **Backend Framework** | Laravel Framework | `^13.17` | Routing, ORM, validation, queues, notifications |
| **Authentication** | Laravel Sanctum | `^4.3` | Bearer API token auth (`personal_access_tokens`) |
| **Authorization** | Spatie Laravel Permission | `^8.3` | Role & permission RBAC (`roles`, `permissions`) |
| **PDF Generation** | Barryvdh Laravel DomPDF | `^3.1` | Thermal receipt PDFs & report exports |
| **Barcodes** | Picqer PHP Barcode Generator | `^3.3` | Barcode rendering support |
| **Frontend Library** | React / React DOM | `^19.2.8` | SPA UI & state management |
| **Routing** | React Router DOM | `^7.18.3` | Lazy-loaded client routing with permission guards |
| **Bundler** | Vite + Laravel Vite Plugin | `^8.0` / `^3.1` | Production asset bundling (`public/build/`) |
| **Styling** | Tailwind CSS | `^4.0.0` | Utility-first responsive & dark-mode styling |
| **HTTP Client** | Axios | `^1.20.0` | Token injection, 401 logout, blob downloads |
| **Charts & Icons** | Recharts / Lucide React | `^3.10` / `^1.39` | Analytics charts and UI iconography |
| **Testing** | PHPUnit | `^12.5` | Feature & unit test suite |

---

## 2. Security Architecture

Security is enforced in depth across authentication, authorization, tenant/branch isolation, concurrency control, and auditing.

### 2.1 Authentication & Session Lifecycle
1. **Credential Verification:** Passwords are hashed using Bcrypt (`BCRYPT_ROUNDS=12`). Login validates email/password against `users` and rejects inactive accounts (`is_active === false`) with HTTP `403`.
2. **Brute-Force Protection:** `POST /api/auth/login` is rate-limited via `throttle:5,1` (maximum 5 attempts per minute per client/IP).
3. **Token Issuance & Transport:** Successful login issues a Sanctum personal access token (`$user->createToken('auth-token')->plainTextToken`). The React Axios client (`resources/js/services/api.js`) attaches `Authorization: Bearer <token>` on every authenticated request.
4. **Immediate Deactivation Enforcement (`EnsureUserIsActive`):**
   - Located in `app/Http/Middleware/EnsureUserIsActive.php`.
   - Runs on **every** authenticated API route (`['auth:sanctum', EnsureUserIsActive::class]`).
   - Because Sanctum tokens do not auto-expire by default, if a staff member is deactivated (`is_active = false`), their next API request immediately revokes **all** of their tokens (`$user->tokens()->delete()`) and returns HTTP `401`.
   - The frontend Axios response interceptor catches `401` (unless `skipAuth: true`), clears `localStorage`, and redirects immediately to `/login`.
5. **JSON-Only API Error Handling:** Configured in `bootstrap/app.php` so all `/api/*` routes return JSON errors (`401`/`403`/`404`/`422`/`500`) instead of HTML redirects. An API fallback route returns JSON `404` for unknown endpoints.

### 2.2 Role-Based Access Control (RBAC)
Permissions are enforced identically on the **server** (`permission:...` middleware in `routes/api.php`) and in the **client** (`<RequirePermission>` in `resources/js/routes/routes.jsx` and sidebar visibility).

| Role | Scope | Key Capabilities |
| :--- | :--- | :--- |
| `super_admin` / `admin` | **All Branches** (`canViewAllBranches() = true`) | Full access to all 60+ permissions, branch management, cross-branch pricing (`/branch-prices`), stock transfer dispatch, to-dos, users/roles, audit trail, settings |
| `manager` | **Own Branch Only** | POS, sales (create/void/return), products (create/edit including optional carton/wholesale pricing), inventory adjustments, purchases, suppliers, customers, expenses, cash management, branch reports, transfer receiving, chat |
| `cashier` | **Own Branch Only** | POS access, process sales (in any priced unit configured for the branch), view sales/products, manage customers & debt collection, cash sessions, cashier report, transfer receiving, chat |
| `storekeeper` | **Own Branch Only** | Products, categories, brands, inventory adjustments & history, purchases, suppliers, transfer receiving, chat |
| `accountant` | **Own Branch Only** | View sales, manage expenses/salaries, cash management, financial/profit/inventory/purchase/customer/supplier reports, supplier payments, debt collection, chat |

### 2.3 Multi-Tenant & Multi-Branch Isolation
Every core query is scoped by `business_id` and—for non-admin users—by `branch_id`:
- **Products & Stock:** `ProductController::scopeToBranch()` restricts non-admin staff to their own `branch_id`. `SaleController::findForeignBranchProduct()` blocks any sale attempt containing a product belonging to another branch (`422`).
- **Customers:** `SaleController::findCustomerForSale()` ensures a branch can never bill another branch's or head office's customer.
- **Stock Transfers:** `StockTransferApprovalController::confirm()` strictly requires `$transfer->receiving_branch_id === $user->branch_id`—even an admin at the *sending* branch cannot confirm receipt on behalf of the receiving branch.
- **Audit Logs & Sales:** `AuditTrailController` and `SaleController::salesQueryFor()` restrict non-admin users to records belonging to their own branch.
- **Part Payment / Credit Guard:** `SaleController::guardPartPayment()` restricts partial/credit sales exclusively to the Main Store (`$user->isMainStore()`), requiring debtor name, phone, reason, and promised payment date. Branch outlets must settle every sale in full.

### 2.4 Concurrency & Data Integrity
- **Pessimistic Row Locking:** All stock-mutating operations (`SaleController::store`, `void`, `createReturn`, `StockTransferController::store`, `StockTransferApprovalController::confirm`, `cancel`) execute inside `DB::transaction()` using `lockForUpdate()` on `products` and `stock_transfers` to prevent race conditions and double-deduction/double-receiving.
- **Idempotent Transfer Actions:** Repeat clicks on transfer `confirm` or `cancel` detect the already-completed/cancelled status under lock and return safely without duplicating stock movements.
- **Immutable Financial Snapshots:** Every `sale_items` row snapshots `selling_price`, `cost_price`, `unit_cost_price`, `sell_unit`, `pieces_per_unit`, and `stock_quantity`. Every `stock_transfer_items` row snapshots `pieces_per_carton`, `carton_cost_price`, `selling_price`, `three_piece_price`, `six_piece_price`, and `carton_price`. Subsequent product edits never corrupt historical profit or transfer records.
- **Complete Inventory Ledger:** Every stock change (opening, sale, sale_void, return, purchase, transfer_out, transfer_in, adjustment/found/lost/damaged/correction) writes an `inventory_movements` record with `previous_stock`, `new_stock`, `user_id`, `reference_type`, `reference_id`, and `reason`.

### 2.5 Production Security Hardening Checklist
> **Critical items to verify on production servers:**
> 1. **`APP_DEBUG=false`** in `.env` (never leave `APP_DEBUG=true` in production; stack traces leak environment details).
> 2. **`LOG_LEVEL=error`** (or `warning`) in production `.env`.
> 3. **Delete `deploy_helper.php`** immediately after deployment using its built-in **Self Destruct** button. It contains a hardcoded PIN and runs Artisan commands over HTTP.
> 4. **Unique `APP_KEY` & Strong DB Credentials:** Never reuse example keys from `.env.production.example`.
> 5. **HTTPS Everywhere:** Keep `SESSION_SECURE_COOKIE=true` and enforce HTTPS at the web server / cPanel level so Sanctum Bearer tokens are never transmitted in plaintext.
> 6. **Protect `.env` and `storage/`:** Point the web server document root to `public/` (never the repository root).

---

## 3. Core Business Logic & Workflows

### 3.1 Multi-Unit & Carton/Pack Pricing Engine
Products operate in one of two modes, both storing stock in **pieces (`pcs`)** when carton/pack pricing is active:

1. **Carton / Pack Priced Products (`Product::hasCartonPricing()` / `units.js::isCartonProduct()`):**
   - Active whenever `pieces_per_carton >= 1` **and** at least one of `carton_price > 0`, `three_piece_price > 0`, or `six_piece_price > 0` is set.
   - Four possible selling units:
     - `piece` (`1 pc`) — Retail
     - `three_piece` (`3 pcs`) — Semi-wholesale
     - `six_piece` (`6 pcs`) — Semi-wholesale
     - `carton` (`pieces_per_carton` pcs) — Wholesale
   - **Cost Derivation:** `cost_price = round(carton_cost_price / pieces_per_carton, 2)`. Unit costs for 3-piece and 6-piece packs are derived as `3 × piece_cost` and `6 × piece_cost`.
   - **Head Office vs. Branch Product Entry:**
     - **Head Office (`isMainStore = true`):** Requires `pieces_per_carton`, `carton_cost_price`, and all four selling tiers (`selling_price`, `three_piece_price`, `six_piece_price`, `carton_price`).
     - **Branch Manager (`isMainStore = false`):** Wholesale, carton, 6-piece, and 3-piece prices are **all optional**. The manager fills only the units available for sale at that branch and skips the rest. If `carton_cost_price` is omitted, it defaults to `cost_price × pieces_per_carton`.
2. **Standard (Non-Carton) Products:**
   - Have a mandatory retail `selling_price` and an optional `wholesale_price`.
   - If `wholesale_price > 0`, the POS till offers a **Retail / Wholesale** picker so both managers and cashiers can sell at either tier. If blank, clicking the item adds it directly at retail.

### 3.2 POS Checkout & Stock Deduction Flow

```mermaid
flowchart TD
    A["Cashier / Manager clicks or scans product"] --> B{"Stock > 0?"}
    B -- No --> C["Show 'Out of stock' toast"]
    B -- Yes --> D{"Carton/Pack product?"}
    D -- Yes --> E["Open 4-Unit Picker (1 pc / 3 pcs / 6 pcs / Carton)"]
    E --> F["Enable only units with price > 0 AND stock >= pieces_per_unit"]
    F --> G["Add line to cart (mixed units allowed)"]
    D -- No --> H{"wholesale_price > 0?"}
    H -- Yes --> I["Open Retail / Wholesale Picker"]
    I --> G
    H -- No --> J["Add 1 unit at Retail price directly"]
    J --> G
    G --> K["Review Modal -> POST /api/sales"]
    K --> L["Server: lockForUpdate(), validate branch, unit price > 0, stock >= qty * pieces_per_unit"]
    L --> M["Deduct stock in pieces, create Sale + SaleItems + Payments + InventoryMovements"]
    M --> N["Notify Admin & Branch Manager -> Open ReceiptModal"]
```

- **Sale Type Resolution (`SaleController::resolveSaleType`):** Automatically classifies each sale as `retail`, `semi_wholesale`, `wholesale`, or `mixed` based on the units/tiers in the cart.
- **Unit Availability Guard:** `SaleController::store()` and `hold()` reject any carton/pack unit whose price is `<= 0` on the branch's product (`422`), ensuring cashiers can only sell units that are priced/available or filled in by the branch manager.
- **Voids & Returns:** Voiding a sale restores `stock_quantity` (total pieces, not carton count) and logs a `sale_void` movement. Returns restore `returned_qty × pieces_per_unit` pieces.

### 3.3 Stock Transfer Workflow
1. **Dispatch (`POST /api/stock-transfers`):** Sender (typically Head Office) reserves stock immediately (`transfer_out` movement) and creates a transfer in `pending_receiver` status with a full snapshot of `pieces_per_carton` and all carton/pack prices.
2. **Confirmation (`POST /api/stock-transfers/{id}/confirm`):** Only staff at the `receiving_branch_id` can confirm. Under `lockForUpdate()`, the receiving branch's product is created or updated with the transfer's carton rules, stock is incremented (`transfer_in`), and status becomes `completed`.
3. **Cancellation (`POST /api/stock-transfers/{id}/cancel`):** Only the creator (or admin) can cancel while `pending_receiver`, returning reserved stock to the sending branch.

### 3.4 Thermal Receipt & PDF Printing Architecture
Hardware roll widths are **permanently locked by location** across the API (`AuthController`, `BranchController`, `SaleController::receiptPdf`) and frontend (`ReceiptModal.jsx`):
- **Main Office (`is_default = true`):** Permanently **80mm** roll (`72mm` printable width, `226.77pt` PDF width).
- **Branch Outlets (`is_default = false`):** Permanently **58mm XPrinter** roll (`48mm` printable width, `164.4pt` PDF width).
- **Vector Naira (`₦`) Glyph:** Thermal printer device fonts often lack the Unicode `₦` glyph and print `?`. Both `ReceiptModal.jsx` and `resources/views/receipts/sale.blade.php` render `₦` as an inline SVG path (`M18.5 0 V100 M67.5 0 V100 M18.5 0 L67.5 100 M0 32 H86 M0 68 H86`).
- **Exact Continuous-Roll Height:**
  - **Browser Print:** Renders into `#thermal-print-root`, measures exact DOM pixel height offscreen, converts to `mm` (`px / 96 * 25.4 + 1mm`), and injects `@page { size: <roll>mm <height>mm; margin: 0mm; }`.
  - **Server PDF (`SaleController::renderReceiptPdfToContentHeight`):** Uses binary search over DomPDF page counts to find the exact minimum height (plus `2pt` tolerance) that fits on a single continuous thermal page.

---

## 4. Database Schema & Entity Model

The database consists of **33 Eloquent models** spanning multi-tenancy, inventory, POS sales, procurement, finance, and collaboration.

```mermaid
erDiagram
    BUSINESS ||--o{ BRANCH : has
    BUSINESS ||--o{ USER : employs
    BRANCH ||--o{ USER : assigns
    BRANCH ||--o{ PRODUCT : stocks
    CATEGORY ||--o{ PRODUCT : classifies
    BRAND ||--o{ PRODUCT : labels
    SUPPLIER ||--o{ PURCHASE : supplies
    BRANCH ||--o{ PURCHASE : receives
    PURCHASE ||--o{ PURCHASE_ITEM : contains
    BRANCH ||--o{ SALE : records
    CUSTOMER ||--o{ SALE : places
    USER ||--o{ SALE : processes
    SALE ||--o{ SALE_ITEM : contains
    SALE ||--o{ SALE_PAYMENT : paid_by
    SALE ||--o{ SALES_RETURN : reversed_by
    PRODUCT ||--o{ INVENTORY_MOVEMENT : tracks
    BRANCH ||--o{ STOCK_TRANSFER : sends_or_receives
    STOCK_TRANSFER ||--o{ STOCK_TRANSFER_ITEM : contains
    BRANCH ||--o{ EXPENSE : incurs
    BRANCH ||--o{ BANK_ACCOUNT : holds
    BUSINESS ||--o{ AUDIT_LOG : audits
```

### 4.1 Model Inventory

| Domain | Models |
| :--- | :--- |
| **Organization & Auth** | `Business`, `Branch`, `User`, `Setting`, `AuditLog` |
| **Catalogue & Stock** | `Product`, `ProductVariation`, `ProductSerialNumber`, `Category`, `Brand`, `InventoryMovement`, `StockAdjustment`, `Warranty` |
| **Transfers** | `StockTransfer`, `StockTransferItem` |
| **Sales & POS** | `Sale`, `SaleItem`, `SalePayment`, `SalesReturn`, `SalesReturnItem` |
| **Customers & Suppliers** | `Customer`, `CustomerPayment`, `Supplier`, `SupplierPayment` |
| **Procurement** | `Purchase`, `PurchaseItem` |
| **Finance & Cash** | `Expense`, `ExpenseCategory`, `CashSession`, `CashTransaction`, `BankAccount` |
| **Collaboration** | `BranchMessage`, `Todo` (+ Laravel `notifications` table) |

---

## 5. API Reference Summary

All endpoints are prefixed with `/api`. Except `/auth/login` and `/settings/public/business`, every route requires `auth:sanctum` and `EnsureUserIsActive`.

| Module | Base Endpoints | Required Permission(s) |
| :--- | :--- | :--- |
| **Auth** | `POST /auth/login` *(throttled 5/min)*, `GET /auth/user`, `POST /auth/logout`, `PUT /auth/profile`, `PUT /auth/password` | Public (`login`) / Authenticated |
| **Dashboard** | `GET /dashboard` | `dashboard.view` |
| **Branches** | `GET/POST/PUT/DELETE /branches`, `GET /branches/options`, `POST /branches/{id}/staff` | `branches.view`, `branches.manage`, `users.create` |
| **Products** | `GET/POST/PUT/DELETE /products`, `/export`, `/search`, `/barcode/{code}`, `/low-stock`, `/out-of-stock`, `/{id}/branch-prices`, `/{id}/stock`, `/{id}/stock-history` | `products.view/create/edit/delete`, `inventory.adjust`, `inventory.view_history` |
| **Categories & Brands** | `GET/POST/PUT/DELETE /categories`, `/brands` (+ `/export`) | `categories.view/manage`, `brands.view/manage` |
| **Sales & POS** | `GET/POST /sales`, `/export`, `/today-summary`, `/{id}`, `/{id}/receipt-pdf`, `/{id}/returns`, `/hold`, `/{id}/restore`, `/{id}/void`, `/{id}/return` | `sales.view/create/void/return` |
| **Inventory** | `GET /inventory/movements`, `/adjustments`, `/damage-report`, `/transfers`, `/valuation` (+ `/export`), `POST /inventory/adjust`, `/transfer` | `inventory.view_history`, `inventory.adjust` |
| **Stock Transfers** | `GET /stock-transfers`, `POST /stock-transfers`, `POST /{id}/confirm`, `POST /{id}/cancel` | `transfers.receive`, `inventory.adjust` |
| **Purchases** | `GET/POST/PUT/DELETE /purchases`, `/summary`, `/{id}/items` | `purchases.view/create/edit` |
| **Customers & Suppliers** | `GET/POST/PUT/DELETE /customers`, `/suppliers`, `POST /customers/{id}/pay`, `POST /suppliers/{id}/pay` | `customers.*`, `suppliers.*` |
| **Expenses & Salaries** | `GET/POST/PUT/DELETE /expenses`, `/salaries` (+ `/categories`, `/summary`, `/export`) | `expenses.view/create/edit/delete` |
| **Bank Accounts** | `GET/POST/PUT/DELETE /bank-accounts`, `POST /bank-accounts/ensure` | `branches.view/manage`, `expenses.create` |
| **Reports** | `GET /reports/sales`, `/profit`, `/profit-loss`, `/inventory`, `/purchases`, `/customers`, `/suppliers`, `/expenses`, `/cash`, `/cashier`, `/comparison`, `/product-monthly` | `reports.*`, `pos.access` |
| **Chat & Notifications** | `GET /chat/conversations`, `/messages`, `/unread-count`, `POST /chat/messages`, `/read`; `GET/POST/DELETE /notifications/*` | `chat.view/send`, `notifications.view` |
| **To-Dos, Users, Settings, Audit** | `/todos/*`, `/users/*`, `/settings/*`, `/audit-trail` | `todos.manage`, `users.*`, `settings.view/edit` |

---

## 6. Frontend Architecture (`resources/js/`)

- **Entry & Routing:** `app.jsx` wraps the app in `AuthProvider`, `SettingsProvider`, `ToastProvider`, and `BrowserRouter`. All 28 page modules in `routes/routes.jsx` are code-split via `React.lazy()`.
- **Permission Guards:** `<RequirePermission permission="...">` prevents unauthorized navigation and mirrors the backend middleware.
- **State & Live Dashboard Sync:** `services/api.js` dispatches a browser `stats-updated` `CustomEvent` (and updates `localStorage.pos_stats_updated_at`) after any mutating `POST`/`PUT`/`PATCH`/`DELETE` request on sales, expenses, products, inventory, purchases, transfers, customers, suppliers, or cash—allowing dashboards and open tabs to refresh automatically.
- **Shared Utilities:**
  - `utils/units.js`: Carton/pack detection (`isCartonProduct`), piece calculation (`piecesInSellUnit`), and receipt line formatting (`sellUnitDescription`).
  - `utils/helpers.js`: Currency formatting, date formatting, Naira detection, and `amountInWords`.

---

## 7. Testing Suite

Automated tests live in `tests/Feature/` (36+ feature test suites) using PHPUnit 12, `RefreshDatabase`, and `Tests\Concerns\SeedsRolePermissions`.

Key test suites:
- **Pricing & Sales:** `CartonPricingSaleTest`, `HeadOfficeSaleModeTest`, `HeadOfficeWholesalePricingTest`, `OutletPricingTest`, `MainStorePartPaymentTest`
- **Security & Isolation:** `BranchIsolationTest`, `PermissionEnforcementTest`, `StaffLifecycleTest`, `LoginThrottleTest`, `AuthPayloadTest`, `AuditTrailTest`, `TodoAdminOnlyTest`
- **Inventory & Transfers:** `StockTransferTest`, `StockTransferDeliveryTest`, `StockAdjustmentTest`, `PurchaseReceivingTest`
- **Printing & Exports:** `BranchPrinterPaperTest`, `ReceiptPdfTest`, `ReportExportTest`, `ReportComparisonTest`

Run the suite locally:
```bash
php artisan test
```

---

## 8. Build, Deployment & Operations

### 8.1 Local Development Setup
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run dev
php artisan serve
```

### 8.2 Production Build & Shared Hosting (cPanel) Deployment
1. **Build Frontend Locally:**
   ```bash
   npm run build
   ```
   This compiles hashed JS/CSS bundles and `manifest.json` into `public/build/`.
2. **Upload Artifacts:**
   - Upload modified PHP files (`app/`, `routes/`, `resources/views/`, `database/migrations/`).
   - Replace `public/build/` with the newly built `public/build/` directory.
3. **Run Server Maintenance:**
   - With SSH:
     ```bash
     php artisan migrate --force
     php artisan optimize:clear
     php artisan config:cache
     php artisan route:cache
     php artisan view:cache
     ```
   - Without SSH (cPanel): Temporarily upload `deploy_helper.php`, authenticate with the configured PIN, run **Migrate** (if new migrations exist) and **Optimize Clear / Cache**, then click **Self Destruct** to permanently delete `deploy_helper.php` from the server.
4. **Browser Verification:** Hard-refresh (`Ctrl + F5`) on POS terminals so browsers pick up the new `public/build/manifest.json` bundle.


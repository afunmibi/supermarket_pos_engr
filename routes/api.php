<?php

use App\Http\Controllers\Api\AuditTrailController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\BankAccountController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\CashierReportController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SalaryController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\StockTransferApprovalController;
use App\Http\Controllers\Api\StockTransferController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\TodoController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
|
| The SPA signs in through /auth/login and loads the business branding before
| a session exists, so those two reads stay outside the auth guard.
|
*/

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/settings/public/business', [SettingController::class, 'publicBusiness']);

/*
|--------------------------------------------------------------------------
| Authenticated routes
|--------------------------------------------------------------------------
|
| Every endpoint is guarded by the same permission the sidebar uses, so a
| hidden menu item and a blocked API call always agree.
|
*/

// A deactivated (fired) account must lose access immediately. Sanctum tokens
// never expire here, so the active flag is re-checked after authentication on
// every request and any stale token is revoked.
Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function (): void {
    // Session
    Route::get('/auth/user', [AuthController::class, 'user']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::put('/auth/password', [AuthController::class, 'changePassword']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view');

    // Branches
    Route::get('/branches', [BranchController::class, 'index'])
        ->middleware('permission:branches.view');
    // A transfer moves stock to another outlet, so the branch names are readable
    // by whoever may dispatch one — the head office included.
    Route::get('/branches/options', [BranchController::class, 'options'])
        ->middleware('permission:inventory.adjust|users.view|users.create|users.edit|branches.view');
    Route::get('/branches/{id}', [BranchController::class, 'show'])
        ->middleware('permission:branches.view');
    Route::post('/branches', [BranchController::class, 'store'])
        ->middleware('permission:branches.manage');
    Route::put('/branches/{id}', [BranchController::class, 'update'])
        ->middleware('permission:branches.manage');
    Route::delete('/branches/{id}', [BranchController::class, 'destroy'])
        ->middleware('permission:branches.manage');
    Route::post('/branches/{id}/staff', [BranchController::class, 'storeStaff'])
        ->middleware('permission:users.create');

    // Products — fixed paths must be declared before the {id} placeholder.
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view');
    Route::get('/products/export', [ProductController::class, 'export'])
        ->middleware('permission:products.view');
    Route::get('/products/search', [ProductController::class, 'search'])
        ->middleware('permission:products.view');
    Route::get('/products/barcode/{barcode}', [ProductController::class, 'barcode'])
        ->middleware('permission:products.view');
    Route::get('/products/low-stock', [ProductController::class, 'lowStock'])
        ->middleware('permission:products.view');
    Route::get('/products/out-of-stock', [ProductController::class, 'outOfStock'])
        ->middleware('permission:products.view');
    Route::get('/products/{id}', [ProductController::class, 'show'])
        ->middleware('permission:products.view');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create');
    Route::put('/products/{id}', [ProductController::class, 'update'])
        ->middleware('permission:products.edit');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.delete');
    Route::get('/products/{id}/branch-prices', [ProductController::class, 'branchPrices'])
        ->middleware('permission:products.view');
    Route::put('/products/{id}/branch-prices', [ProductController::class, 'updateBranchPrices'])
        ->middleware('permission:products.edit');
    Route::post('/products/{id}/stock', [ProductController::class, 'updateStock'])
        ->middleware('permission:inventory.adjust');
    Route::get('/products/{id}/stock-history', [ProductController::class, 'stockHistory'])
        ->middleware('permission:inventory.view_history');

    // Categories
    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:categories.view');
    Route::get('/categories/export', [CategoryController::class, 'export'])
        ->middleware('permission:categories.view');
    Route::get('/categories/{id}', [CategoryController::class, 'show'])
        ->middleware('permission:categories.view');
    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware('permission:categories.manage');
    Route::put('/categories/{id}', [CategoryController::class, 'update'])
        ->middleware('permission:categories.manage');
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])
        ->middleware('permission:categories.manage');

    // Brands
    Route::get('/brands', [BrandController::class, 'index'])
        ->middleware('permission:brands.view');
    Route::get('/brands/export', [BrandController::class, 'export'])
        ->middleware('permission:brands.view');
    Route::get('/brands/{id}', [BrandController::class, 'show'])
        ->middleware('permission:brands.view');
    Route::post('/brands', [BrandController::class, 'store'])
        ->middleware('permission:brands.manage');
    Route::put('/brands/{id}', [BrandController::class, 'update'])
        ->middleware('permission:brands.manage');
    Route::delete('/brands/{id}', [BrandController::class, 'destroy'])
        ->middleware('permission:brands.manage');

    // Customers
    Route::get('/customers', [CustomerController::class, 'index'])
        ->middleware('permission:customers.view');
    Route::get('/customers/export', [CustomerController::class, 'export'])
        ->middleware('permission:customers.view');
    Route::get('/customers/{id}', [CustomerController::class, 'show'])
        ->middleware('permission:customers.view');
    Route::get('/customers/{id}/payments', [CustomerController::class, 'payments'])
        ->middleware('permission:customers.view');
    Route::get('/customers/{id}/sales', [CustomerController::class, 'salesHistory'])
        ->middleware('permission:customers.view');
    Route::post('/customers', [CustomerController::class, 'store'])
        ->middleware('permission:customers.create');
    Route::put('/customers/{id}', [CustomerController::class, 'update'])
        ->middleware('permission:customers.edit');
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy'])
        ->middleware('permission:customers.delete');
    Route::post('/customers/{id}/pay', [CustomerController::class, 'pay'])
        ->middleware('permission:customers.collect_debt');

    // Suppliers
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:suppliers.view');
    Route::get('/suppliers/export', [SupplierController::class, 'export'])
        ->middleware('permission:suppliers.view');
    Route::get('/suppliers/{id}', [SupplierController::class, 'show'])
        ->middleware('permission:suppliers.view');
    Route::get('/suppliers/{id}/payments', [SupplierController::class, 'payments'])
        ->middleware('permission:suppliers.view');
    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:suppliers.create');
    Route::put('/suppliers/{id}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.edit');
    Route::delete('/suppliers/{id}', [SupplierController::class, 'destroy'])
        ->middleware('permission:suppliers.delete');
    Route::post('/suppliers/{id}/pay', [SupplierController::class, 'pay'])
        ->middleware('permission:suppliers.pay');

    // Purchases
    Route::get('/purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.view');
    Route::get('/purchases/export', [PurchaseController::class, 'export'])
        ->middleware('permission:purchases.view');
    Route::get('/purchases/summary', [PurchaseController::class, 'summary'])
        ->middleware('permission:purchases.view');
    Route::get('/purchases/{id}', [PurchaseController::class, 'show'])
        ->middleware('permission:purchases.view');
    Route::post('/purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.create');
    Route::put('/purchases/{id}', [PurchaseController::class, 'update'])
        ->middleware('permission:purchases.edit');
    Route::delete('/purchases/{id}', [PurchaseController::class, 'destroy'])
        ->middleware('permission:purchases.edit');
    Route::post('/purchases/{id}/items', [PurchaseController::class, 'addItems'])
        ->middleware('permission:purchases.edit');

    // Sales
    Route::get('/sales', [SaleController::class, 'index'])
        ->middleware('permission:sales.view');
    Route::get('/sales/export', [SaleController::class, 'export'])
        ->middleware('permission:sales.view');
    Route::get('/sales/today-summary', [SaleController::class, 'todaySummary'])
        ->middleware('permission:sales.view');
    Route::get('/sales/{id}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view');
    Route::get('/sales/{id}/receipt-pdf', [SaleController::class, 'receiptPdf'])
        ->middleware('permission:sales.view');
    Route::get('/sales/{id}/returns', [SaleController::class, 'returns'])
        ->middleware('permission:sales.view');
    Route::post('/sales', [SaleController::class, 'store'])
        ->middleware('permission:sales.create');
    Route::post('/sales/hold', [SaleController::class, 'hold'])
        ->middleware('permission:sales.create');
    Route::post('/sales/{id}/restore', [SaleController::class, 'restoreHeld'])
        ->middleware('permission:sales.create');
    Route::post('/sales/{id}/void', [SaleController::class, 'void'])
        ->middleware('permission:sales.void');
    Route::post('/sales/{id}/return', [SaleController::class, 'createReturn'])
        ->middleware('permission:sales.return');

    // Inventory
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/movements/export', [InventoryController::class, 'exportMovements'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/adjustments', [InventoryController::class, 'stockAdjustments'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/adjustments/export', [InventoryController::class, 'exportAdjustments'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/damage-report', [InventoryController::class, 'damageReport'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/damage-report/export', [InventoryController::class, 'exportDamageReport'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/transfers', [InventoryController::class, 'transfers'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/valuation', [InventoryController::class, 'stockValuation'])
        ->middleware('permission:inventory.view_history');
    Route::get('/inventory/valuation/export', [InventoryController::class, 'exportValuation'])
        ->middleware('permission:inventory.view_history');
    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])
        ->middleware('permission:inventory.adjust|products.edit');
    Route::post('/inventory/transfer', [InventoryController::class, 'transfer'])
        ->middleware('permission:inventory.adjust');

    // Stock Transfers
    Route::get('/stock-transfers', [StockTransferController::class, 'index'])
        ->middleware('permission:transfers.receive');
    Route::get('/stock-transfers/export', [StockTransferController::class, 'export'])
        ->middleware('permission:transfers.receive');
    Route::get('/stock-transfers/{id}', [StockTransferController::class, 'show'])
        ->middleware('permission:transfers.receive');
    Route::post('/stock-transfers', [StockTransferController::class, 'store'])
        ->middleware('permission:inventory.adjust');
    Route::post('/stock-transfers/{id}/confirm', [StockTransferApprovalController::class, 'confirm'])
        ->middleware('permission:transfers.receive');
    Route::post('/stock-transfers/{id}/cancel', [StockTransferApprovalController::class, 'cancel'])
        ->middleware('permission:inventory.adjust');

    // Expenses
    Route::get('/expenses', [ExpenseController::class, 'index'])
        ->middleware('permission:expenses.view');
    Route::get('/expenses/export', [ExpenseController::class, 'export'])
        ->middleware('permission:expenses.view');
    Route::get('/expenses/categories', [ExpenseController::class, 'categories'])
        ->middleware('permission:expenses.view');
    Route::get('/expenses/summary', [ExpenseController::class, 'summary'])
        ->middleware('permission:expenses.view');
    Route::get('/expenses/{id}', [ExpenseController::class, 'show'])
        ->middleware('permission:expenses.view');
    Route::post('/expenses', [ExpenseController::class, 'store'])
        ->middleware('permission:expenses.create');
    Route::put('/expenses/{id}', [ExpenseController::class, 'update'])
        ->middleware('permission:expenses.edit');
    Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])
        ->middleware('permission:expenses.delete');

    // Salaries
    Route::get('/salaries', [SalaryController::class, 'index'])
        ->middleware('permission:expenses.view');
    Route::get('/salaries/categories', [SalaryController::class, 'categories'])
        ->middleware('permission:expenses.view');
    Route::get('/salaries/{id}', [SalaryController::class, 'show'])
        ->middleware('permission:expenses.view');
    Route::post('/salaries', [SalaryController::class, 'store'])
        ->middleware('permission:expenses.create');
    Route::put('/salaries/{id}', [SalaryController::class, 'update'])
        ->middleware('permission:expenses.edit');
    Route::delete('/salaries/{id}', [SalaryController::class, 'destroy'])
        ->middleware('permission:expenses.delete');

    // Bank accounts — managers and the finance roles maintain their outlet's
    // accounts; the controller confines each one to its own branch.
    Route::get('/bank-accounts', [BankAccountController::class, 'index'])
        ->middleware('permission:branches.manage|branches.view');
    Route::post('/bank-accounts/ensure', [BankAccountController::class, 'ensure'])
        ->middleware('permission:branches.manage|expenses.create');
    Route::post('/bank-accounts', [BankAccountController::class, 'store'])
        ->middleware('permission:branches.manage|expenses.create');
    Route::put('/bank-accounts/{id}', [BankAccountController::class, 'update'])
        ->middleware('permission:branches.manage|expenses.create');
    Route::delete('/bank-accounts/{id}', [BankAccountController::class, 'destroy'])
        ->middleware('permission:branches.manage|expenses.create');

    // Chat
    Route::get('/chat/conversations', [ChatController::class, 'conversations'])
        ->middleware('permission:chat.view');
    Route::get('/chat/messages', [ChatController::class, 'messages'])
        ->middleware('permission:chat.view');
    Route::get('/chat/unread', [ChatController::class, 'unreadCount'])
        ->middleware('permission:chat.view');
    Route::get('/chat/unread-count', [ChatController::class, 'unreadCount'])
        ->middleware('permission:chat.view');
    Route::post('/chat/messages', [ChatController::class, 'send'])
        ->middleware('permission:chat.send');
    Route::post('/chat/read', [ChatController::class, 'markRead'])
        ->middleware('permission:chat.view');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware('permission:notifications.view');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('permission:notifications.view');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->middleware('permission:notifications.view');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])
        ->middleware('permission:notifications.view');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])
        ->middleware('permission:notifications.view');

    // Settings — every signed-in user may read the business profile so the
    // shell can render the name and logo.
    Route::get('/settings/business', [SettingController::class, 'business']);
    Route::put('/settings/business', [SettingController::class, 'businessUpdate'])
        ->middleware('permission:settings.edit');
    Route::get('/settings/database-backup', [SettingController::class, 'downloadDatabaseBackup'])
        ->middleware('permission:settings.edit');
    Route::get('/settings', [SettingController::class, 'index'])
        ->middleware('permission:settings.view');
    Route::get('/settings/{key}', [SettingController::class, 'get'])
        ->middleware('permission:settings.view');
    Route::put('/settings', [SettingController::class, 'update'])
        ->middleware('permission:settings.edit');

    // To-dos
    Route::get('/todos', [TodoController::class, 'index'])
        ->middleware('permission:todos.manage');
    Route::post('/todos', [TodoController::class, 'store'])
        ->middleware('permission:todos.manage');
    Route::put('/todos/{id}', [TodoController::class, 'update'])
        ->middleware('permission:todos.manage');
    Route::post('/todos/{id}/toggle', [TodoController::class, 'toggle'])
        ->middleware('permission:todos.manage');
    Route::delete('/todos/{id}', [TodoController::class, 'destroy'])
        ->middleware('permission:todos.manage');

    // Reports
    Route::get('/reports/sales', [ReportController::class, 'salesReport'])
        ->middleware('permission:reports.sales');
    Route::get('/reports/profit', [ReportController::class, 'profitReport'])
        ->middleware('permission:reports.profit');
    Route::get('/reports/profit-loss', [ReportController::class, 'profitAndLoss'])
        ->middleware('permission:reports.profit');
    Route::get('/reports/inventory', [ReportController::class, 'inventoryReport'])
        ->middleware('permission:reports.inventory');
    Route::get('/reports/purchases', [ReportController::class, 'purchaseReport'])
        ->middleware('permission:reports.purchases');
    Route::get('/reports/customers', [ReportController::class, 'customerReport'])
        ->middleware('permission:reports.customers');
    Route::get('/reports/suppliers', [ReportController::class, 'supplierReport'])
        ->middleware('permission:reports.suppliers');
    Route::get('/reports/expenses', [ReportController::class, 'expenseReport'])
        ->middleware('permission:reports.expenses');
    Route::get('/reports/cash', [ReportController::class, 'cashReport'])
        ->middleware('permission:reports.cash');
    Route::get('/reports/cashier', [CashierReportController::class, 'index'])
        ->middleware('permission:reports.sales|pos.access');
    Route::get('/reports/comparison', [ReportController::class, 'comparisonReport'])
        ->middleware('permission:reports.sales');
    Route::get('/reports/product-monthly', [ReportController::class, 'productMonthlyReport'])
        ->middleware('permission:reports.sales');

    // Users
    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.view');
    Route::get('/users/roles', [UserController::class, 'roles'])
        ->middleware('permission:users.view');
    Route::get('/users/permissions', [UserController::class, 'permissions'])
        ->middleware('permission:users.view');
    Route::get('/users/{id}', [UserController::class, 'show'])
        ->middleware('permission:users.view');
    Route::post('/users', [UserController::class, 'store'])
        ->middleware('permission:users.create');
    Route::put('/users/{id}', [UserController::class, 'update'])
        ->middleware('permission:users.edit');
    Route::post('/users/{id}/status', [UserController::class, 'updateStatus'])
        ->middleware('permission:users.edit');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])
        ->middleware('permission:users.delete');

    // Audit trail
    Route::get('/audit-trail', [AuditTrailController::class, 'index'])
        ->middleware('permission:settings.view');
});

// Unknown API paths must stay JSON instead of falling through to the SPA
// shell, otherwise a typo looks like a successful HTML response to axios.
Route::fallback(function () {
    return response()->json([
        'success' => false,
        'message' => 'API endpoint not found.',
    ], 404);
});

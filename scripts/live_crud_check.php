<?php

/**
 * Live CRUD smoke check.
 *
 * Signs in as each demo role through the real HTTP API and walks every CRUD
 * page's endpoints (the same calls the React pages make). Run it against the
 * vhost so the result reflects what the user will actually see:
 *
 *   php scripts/live_crud_check.php
 */
$base = getenv('POS_BASE_URL') ?: 'http://supermarket_isale_ake.test';

/** @var array<string, string> */
$credentials = [
    'admin' => 'admin@felix.com',
    'main_cashier' => 'cashier@felix.com',
    'ikeja_cashier' => 'ikeja.cashier@felix.com',
];

/**
 * @return array{status:int, body:mixed}
 */
function request(string $method, string $url, ?string $token = null, ?array $payload = null): array
{
    $headers = ['Accept: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
    ]);

    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['status' => $status, 'body' => json_decode((string) $raw, true)];
}

$pass = 0;
$fail = 0;

function check(string $label, int $status, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  OK   [{$status}] {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL [{$status}] {$label} {$detail}\n";
}

echo "== Signing in ==\n";
$tokens = [];
foreach ($credentials as $role => $email) {
    $res = request('POST', "{$base}/api/auth/login", null, [
        'email' => $email,
        'password' => 'password123',
    ]);
    $token = $res['body']['data']['token'] ?? $res['body']['token'] ?? null;
    check("login {$role} ({$email})", $res['status'], ($res['status'] === 200 && $token), json_encode($res['body']));
    if ($token) {
        $tokens[$role] = $token;
    }
}

$admin = $tokens['admin'] ?? null;
if (! $admin) {
    echo "\nNo admin token, aborting.\n";
    exit(1);
}

echo "\n== Read pages (admin) ==\n";
$gets = [
    'Dashboard' => '/api/dashboard',
    'Products' => '/api/products?per_page=10',
    'Product search' => '/api/products/search?q=a',
    'Categories' => '/api/categories?per_page=10',
    'Brands' => '/api/brands?per_page=10',
    'Suppliers' => '/api/suppliers?per_page=10',
    'Customers' => '/api/customers?per_page=10',
    'Purchases' => '/api/purchases?per_page=10',
    'Purchase summary' => '/api/purchases/summary',
    'Sales' => '/api/sales?per_page=10',
    'Sales today' => '/api/sales/today',
    'Expenses' => '/api/expenses?per_page=10',
    'Expense categories' => '/api/expenses/categories',
    'Expense summary' => '/api/expenses/summary',
    'Inventory movements' => '/api/inventory/movements',
    'Inventory adjustments' => '/api/inventory/adjustments',
    'Inventory valuation' => '/api/inventory/valuation',
    'Inventory damaged' => '/api/inventory/damaged',
    'Reports: sales' => '/api/reports/sales',
    'Reports: profit' => '/api/reports/profit',
    'Reports: inventory' => '/api/reports/inventory',
    'Reports: purchases' => '/api/reports/purchases',
    'Reports: customers' => '/api/reports/customers',
    'Reports: suppliers' => '/api/reports/suppliers',
    'Reports: expenses' => '/api/reports/expenses',
    'Reports: cash' => '/api/reports/cash',
    'Reports: profit-and-loss' => '/api/reports/profit-and-loss',
    'Reports: comparison' => '/api/reports/comparison',
    'Users' => '/api/users?per_page=10',
    'Roles' => '/api/users/roles',
    'Permissions' => '/api/users/permissions',
    'Branches' => '/api/branches',
    'Notifications' => '/api/notifications',
    'Notifications unread' => '/api/notifications/unread-count',
    'Settings' => '/api/settings',
    'Settings business' => '/api/settings/business',
    'Audit trail' => '/api/audit-trail',
];

foreach ($gets as $label => $path) {
    $res = request('GET', $base.$path, $admin);
    check($label, $res['status'], $res['status'] === 200, substr(json_encode($res['body']), 0, 160));
}

echo "\n== Create / update / delete (admin, live data) ==\n";
$stamp = time();

// Category
$res = request('POST', "{$base}/api/categories", $admin, ['name' => "Smoke Category {$stamp}"]);
$categoryId = $res['body']['data']['id'] ?? null;
check('Create category', $res['status'], in_array($res['status'], [200, 201], true) && $categoryId, json_encode($res['body']));

if ($categoryId) {
    $res = request('PUT', "{$base}/api/categories/{$categoryId}", $admin, ['name' => "Smoke Category {$stamp} (edited)"]);
    check('Update category', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// Brand
$res = request('POST', "{$base}/api/brands", $admin, ['name' => "Smoke Brand {$stamp}"]);
$brandId = $res['body']['data']['id'] ?? null;
check('Create brand', $res['status'], in_array($res['status'], [200, 201], true) && $brandId, json_encode($res['body']));

if ($brandId) {
    $res = request('PUT', "{$base}/api/brands/{$brandId}", $admin, ['name' => "Smoke Brand {$stamp} (edited)"]);
    check('Update brand', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// Supplier
$res = request('POST', "{$base}/api/suppliers", $admin, ['name' => "Smoke Supplier {$stamp}", 'phone' => '08000000000']);
$supplierId = $res['body']['data']['id'] ?? null;
check('Create supplier', $res['status'], in_array($res['status'], [200, 201], true) && $supplierId, json_encode($res['body']));

if ($supplierId) {
    $res = request('PUT', "{$base}/api/suppliers/{$supplierId}", $admin, ['name' => "Smoke Supplier {$stamp} (edited)", 'phone' => '08000000001']);
    check('Update supplier', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// Customer
$res = request('POST', "{$base}/api/customers", $admin, ['name' => "Smoke Customer {$stamp}", 'phone' => '08100000000']);
$customerId = $res['body']['data']['id'] ?? null;
check('Create customer', $res['status'], in_array($res['status'], [200, 201], true) && $customerId, json_encode($res['body']));

if ($customerId) {
    $res = request('PUT', "{$base}/api/customers/{$customerId}", $admin, ['name' => "Smoke Customer {$stamp} (edited)", 'phone' => '08100000001']);
    check('Update customer', $res['status'], $res['status'] === 200, json_encode($res['body']));

    $res = request('GET', "{$base}/api/customers/{$customerId}/sales", $admin);
    check('Customer sales history', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// Product
$res = request('POST', "{$base}/api/products", $admin, [
    'name' => "Smoke Product {$stamp}",
    'selling_price' => 1500,
    'cost_price' => 1000,
    'current_stock' => 25,
    'unit' => 'pcs',
    'status' => 'active',
]);
$productId = $res['body']['data']['id'] ?? null;
check('Create product', $res['status'], in_array($res['status'], [200, 201], true) && $productId, json_encode($res['body']));

if ($productId) {
    $res = request('PUT', "{$base}/api/products/{$productId}", $admin, [
        'name' => "Smoke Product {$stamp} (edited)",
        'selling_price' => 1600,
        'cost_price' => 1000,
        'unit' => 'pcs',
        'status' => 'active',
    ]);
    check('Update product (no SKU change)', $res['status'], $res['status'] === 200, json_encode($res['body']));

    $res = request('GET', "{$base}/api/products/{$productId}/stock-history", $admin);
    check('Product stock history', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// Expense (needs a real expense category id)
$catRes = request('GET', "{$base}/api/expenses/categories", $admin);
$expenseCategoryId = $catRes['body']['data'][0]['id'] ?? null;
$res = request('POST', "{$base}/api/expenses", $admin, [
    'expense_category_id' => $expenseCategoryId,
    'amount' => 500,
    'description' => "Smoke Expense {$stamp}",
    'payment_method' => 'cash',
    'expense_date' => date('Y-m-d'),
]);
$expenseId = $res['body']['data']['id'] ?? null;
check('Create expense', $res['status'], in_array($res['status'], [200, 201], true) && $expenseId, json_encode($res['body']));

if ($expenseId) {
    $res = request('PUT', "{$base}/api/expenses/{$expenseId}", $admin, [
        'expense_category_id' => $expenseCategoryId,
        'amount' => 600,
        'description' => "Smoke Expense {$stamp} (edited)",
        'payment_method' => 'cash',
        'expense_date' => date('Y-m-d'),
    ]);
    check('Update expense', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// User
$res = request('POST', "{$base}/api/users", $admin, [
    'name' => "Smoke User {$stamp}",
    'email' => "smoke.user.{$stamp}@felix.test",
    'password' => 'password123',
    'password_confirmation' => 'password123',
    'role' => 'cashier',
    'is_active' => true,
]);
$userId = $res['body']['data']['id'] ?? null;
check('Create user', $res['status'], in_array($res['status'], [200, 201], true) && $userId, json_encode($res['body']));

if ($userId) {
    $res = request('PUT', "{$base}/api/users/{$userId}", $admin, [
        'name' => "Smoke User {$stamp} (edited)",
        'email' => "smoke.user.{$stamp}@felix.test",
        'role' => 'cashier',
        'is_active' => true,
    ]);
    check('Update user', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

// Sale through POS (cash)
if ($productId && $customerId) {
    $res = request('POST', "{$base}/api/sales", $admin, [
        'customer_id' => $customerId,
        'items' => [
            ['product_id' => $productId, 'quantity' => 2, 'selling_price' => 1600],
        ],
        'payments' => [
            ['payment_method' => 'cash', 'amount' => 3200],
        ],
        'discount' => 0,
        'tax' => 0,
    ]);
    $saleId = $res['body']['data']['id'] ?? null;
    check('Create sale (POS cash)', $res['status'], in_array($res['status'], [200, 201], true) && $saleId, json_encode($res['body']));

    if ($saleId) {
        $res = request('GET', "{$base}/api/sales/{$saleId}", $admin);
        check('View sale detail', $res['status'], $res['status'] === 200, json_encode($res['body']));

        $res = request('GET', "{$base}/api/sales/{$saleId}/returns", $admin);
        check('Sale returns list', $res['status'], $res['status'] === 200, json_encode($res['body']));
    }
}

// Purchase
if ($supplierId && $productId) {
    $res = request('POST', "{$base}/api/purchases", $admin, [
        'supplier_id' => $supplierId,
        'purchase_date' => date('Y-m-d'),
        'status' => 'received',
        'items' => [
            ['product_id' => $productId, 'quantity' => 5, 'cost_price' => 1000],
        ],
    ]);
    $purchaseId = $res['body']['data']['id'] ?? null;
    check('Create purchase', $res['status'], in_array($res['status'], [200, 201], true) && $purchaseId, json_encode($res['body']));

    if ($purchaseId) {
        $res = request('GET', "{$base}/api/purchases/{$purchaseId}", $admin);
        check('View purchase detail', $res['status'], $res['status'] === 200, json_encode($res['body']));
    }
}

// Branch
$res = request('POST', "{$base}/api/branches", $admin, [
    'name' => "Smoke Branch {$stamp}",
    'address' => 'Smoke Street',
    'phone' => '08012345678',
]);
$branchId = $res['body']['data']['id'] ?? null;
check('Create branch', $res['status'], in_array($res['status'], [200, 201], true) && $branchId, json_encode($res['body']));

if ($branchId) {
    $res = request('PUT', "{$base}/api/branches/{$branchId}", $admin, ['name' => "Smoke Branch {$stamp} (edited)"]);
    check('Update branch', $res['status'], $res['status'] === 200, json_encode($res['body']));
}

echo "\n== Role scoping (branch cashier must be blocked) ==\n";
if ($ikeja = $tokens['ikeja_cashier'] ?? null) {
    $blocked = [
        'Users directory' => '/api/users',
        'Reports sales' => '/api/reports/sales',
        'Settings' => '/api/settings',
        'Branches' => '/api/branches',
        'Audit trail' => '/api/audit-trail',
        'Expenses' => '/api/expenses',
        'Purchases' => '/api/purchases',
    ];
    foreach ($blocked as $label => $path) {
        $res = request('GET', $base.$path, $ikeja);
        check("branch cashier blocked: {$label}", $res['status'], $res['status'] === 403, "got {$res['status']}");
    }

    $allowed = [
        'Products' => '/api/products?per_page=5',
        'Customers' => '/api/customers?per_page=5',
        'Sales' => '/api/sales?per_page=5',
        'POS sale create' => null,
    ];
    foreach ($allowed as $label => $path) {
        if ($path === null) {
            continue;
        }
        $res = request('GET', $base.$path, $ikeja);
        check("branch cashier allowed: {$label}", $res['status'], $res['status'] === 200, "got {$res['status']}");
    }
}

echo "\n== Cleanup created records ==\n";
$cleanup = array_filter([
    'categories' => $categoryId,
    'brands' => $brandId,
    'products' => $productId,
    'expenses' => $expenseId,
    'users' => $userId,
    'branches' => $branchId,
]);
foreach ($cleanup as $resource => $id) {
    $res = request('DELETE', "{$base}/api/{$resource}/{$id}", $admin);
    check("Delete {$resource} #{$id}", $res['status'], in_array($res['status'], [200, 204], true), json_encode($res['body']));
}

// Suppliers and customers created here now have purchases/sales attached; the
// API is expected to refuse deleting them. Confirm the guard fires.
foreach (['suppliers' => $supplierId, 'customers' => $customerId] as $resource => $id) {
    if (! $id) {
        continue;
    }
    $res = request('DELETE', "{$base}/api/{$resource}/{$id}", $admin);
    check("Refuses to delete {$resource} #{$id} with dependents", $res['status'], $res['status'] === 422, json_encode($res['body']));
}

echo "\n== Result: {$pass} passed, {$fail} failed ==\n";
exit($fail === 0 ? 0 : 1);

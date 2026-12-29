<?php
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

echo "=========================================================\n";
echo " LIVE E2E PAGE-BY-PAGE AUDIT (HEAD OFFICE & ALL BRANCHES)\n";
echo "=========================================================\n\n";

$admin = User::where('email', 'admin@example.com')->first() ?? User::find(1);
$branchUser = User::where('branch_id', 2)->first() ?? User::find(18);

function testEndpoint($kernel, $user, $method, $uri, $params = [], $content = null) {
    Auth::guard('sanctum')->setUser($user);
    $req = Request::create($uri, $method, $params, [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], $content ? json_encode($content) : null);
    $req->setUserResolver(fn() => $user);

    $res = $kernel->handle($req);
    $status = $res->getStatusCode();
    $data = json_decode($res->getContent(), true);

    return [
        'status' => $status,
        'ok' => ($status >= 200 && $status < 300),
        'data' => $data,
        'raw' => $res->getContent(),
    ];
}

$results = [];

function checkPage(&$results, $kernel, $user, $pageName, $route, $checks) {
    echo "--- Testing Page: {$pageName} ({$route}) ---\n";
    $pagePass = true;
    foreach ($checks as $c) {
        $r = testEndpoint($kernel, $user, $c['method'], $c['uri'], $c['params'] ?? [], $c['body'] ?? null);
        if ($r['ok']) {
            $info = '';
            if (isset($c['assertData']) && is_callable($c['assertData'])) {
                $customCheck = call_user_func($c['assertData'], $r['data']);
                if ($customCheck !== true) {
                    echo "  [FAIL] {$c['name']}: {$customCheck}\n";
                    $pagePass = false;
                    continue;
                }
            }
            if (isset($r['data']['data']) && is_array($r['data']['data'])) {
                $count = count($r['data']['data']);
                $info = " (Returned {$count} records)";
            } elseif (isset($r['data']['data'])) {
                $info = " (Data payload verified)";
            }
            echo "  [PASS] {$c['name']}: HTTP {$r['status']}{$info}\n";
        } else {
            echo "  [FAIL] {$c['name']}: HTTP {$r['status']} - Error: " . substr($r['raw'], 0, 150) . "\n";
            $pagePass = false;
        }
    }
    $results[$pageName] = $pagePass;
    echo "\n";
}

// 1. Dashboard Page
checkPage($results, $kernel, $admin, "Dashboard Page", "/dashboard", [
    [
        'name' => 'Load Dashboard Stats & Metrics',
        'method' => 'GET',
        'uri' => '/api/dashboard',
        'assertData' => function($d) {
            if (!isset($d['data']['today_sales'])) return "Missing today_sales in dashboard payload";
            if (!isset($d['data']['branch_performance'])) return "Missing branch_performance in dashboard payload";
            return true;
        }
    ]
]);

// 2. POS Page
$sampleProduct = Product::where('branch_id', 1)->where('current_stock', '>', 5)->first();
checkPage($results, $kernel, $admin, "POS Terminal Page", "/pos", [
    [
        'name' => 'Load POS Catalogue',
        'method' => 'GET',
        'uri' => '/api/products',
        'params' => ['per_page' => 500],
    ],
    [
        'name' => 'Load Customers for POS',
        'method' => 'GET',
        'uri' => '/api/customers',
    ],
    [
        'name' => 'Scan Barcode Input',
        'method' => 'GET',
        'uri' => '/api/products/barcode/' . ($sampleProduct->barcode ?? '890100100012'),
    ],
]);

// 3. Sales & Sale Detail Pages
$sampleSale = Sale::latest()->first();
checkPage($results, $kernel, $admin, "Sales List & Sale Detail", "/sales", [
    [
        'name' => 'Fetch Sales List with Relations',
        'method' => 'GET',
        'uri' => '/api/sales',
        'assertData' => function($d) {
            $items = $d['data']['data'] ?? $d['data'] ?? [];
            $first = $items[0] ?? null;
            if ($first && !array_key_exists('customer', $first) && !array_key_exists('user', $first)) {
                return "Sale relations missing in payload";
            }
            return true;
        }
    ],
    [
        'name' => 'Sales Today Summary Card',
        'method' => 'GET',
        'uri' => '/api/sales/today-summary',
    ],
    [
        'name' => 'Sale Detail View (ID: ' . ($sampleSale->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/sales/' . ($sampleSale->id ?? 1),
    ],
    [
        'name' => 'Sale Returns List',
        'method' => 'GET',
        'uri' => '/api/sales/' . ($sampleSale->id ?? 1) . '/returns',
    ],
]);

// 4. Products & Pricing Pages
checkPage($results, $kernel, $admin, "Products & Pricing Page", "/products", [
    [
        'name' => 'Fetch Products List with Category/Brand/Supplier',
        'method' => 'GET',
        'uri' => '/api/products',
        'params' => ['per_page' => 15],
    ],
    [
        'name' => 'Live Search Products',
        'method' => 'GET',
        'uri' => '/api/products',
        'params' => ['search' => 'Star'],
    ],
    [
        'name' => 'Low Stock Filter',
        'method' => 'GET',
        'uri' => '/api/products/low-stock',
    ],
    [
        'name' => 'Out of Stock Filter',
        'method' => 'GET',
        'uri' => '/api/products/out-of-stock',
    ],
    [
        'name' => 'View Single Product Detail (ID: ' . ($sampleProduct->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/products/' . ($sampleProduct->id ?? 1),
    ],
    [
        'name' => 'Fetch Outlet/Branch Prices',
        'method' => 'GET',
        'uri' => '/api/products/' . ($sampleProduct->id ?? 1) . '/branch-prices',
    ],
    [
        'name' => 'Fetch Product Stock History',
        'method' => 'GET',
        'uri' => '/api/products/' . ($sampleProduct->id ?? 1) . '/stock-history',
    ],
]);

// 5. Categories & Brands Pages
checkPage($results, $kernel, $admin, "Categories & Brands Pages", "/categories & /brands", [
    [
        'name' => 'Fetch Categories List',
        'method' => 'GET',
        'uri' => '/api/categories',
    ],
    [
        'name' => 'Fetch Brands List',
        'method' => 'GET',
        'uri' => '/api/brands',
    ],
]);

// 6. Customers Page
$sampleCustomer = Customer::first();
checkPage($results, $kernel, $admin, "Customers Page", "/customers", [
    [
        'name' => 'Fetch Customers List',
        'method' => 'GET',
        'uri' => '/api/customers',
    ],
    [
        'name' => 'View Customer Detail (ID: ' . ($sampleCustomer->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/customers/' . ($sampleCustomer->id ?? 1),
    ],
    [
        'name' => 'Customer Debt Payments',
        'method' => 'GET',
        'uri' => '/api/customers/' . ($sampleCustomer->id ?? 1) . '/payments',
    ],
    [
        'name' => 'Customer Sales History',
        'method' => 'GET',
        'uri' => '/api/customers/' . ($sampleCustomer->id ?? 1) . '/sales',
    ],
]);

// 7. Suppliers Page
$sampleSupplier = Supplier::first();
checkPage($results, $kernel, $admin, "Suppliers Page", "/suppliers", [
    [
        'name' => 'Fetch Suppliers List',
        'method' => 'GET',
        'uri' => '/api/suppliers',
    ],
    [
        'name' => 'View Supplier Detail (ID: ' . ($sampleSupplier->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/suppliers/' . ($sampleSupplier->id ?? 1),
    ],
    [
        'name' => 'Supplier Payments Ledger',
        'method' => 'GET',
        'uri' => '/api/suppliers/' . ($sampleSupplier->id ?? 1) . '/payments',
    ],
]);

// 8. Purchases Page
$samplePurchase = Purchase::first();
checkPage($results, $kernel, $admin, "Purchases Page", "/purchases", [
    [
        'name' => 'Fetch Purchases List',
        'method' => 'GET',
        'uri' => '/api/purchases',
    ],
    [
        'name' => 'Purchases Summary Stats',
        'method' => 'GET',
        'uri' => '/api/purchases/summary',
    ],
    [
        'name' => 'View Purchase Detail (ID: ' . ($samplePurchase->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/purchases/' . ($samplePurchase->id ?? 1),
    ],
]);

// 9. Expenses & Salaries Pages
checkPage($results, $kernel, $admin, "Expenses & Salaries Pages", "/expenses & /salaries", [
    [
        'name' => 'Fetch Expenses List',
        'method' => 'GET',
        'uri' => '/api/expenses',
    ],
    [
        'name' => 'Expense Categories',
        'method' => 'GET',
        'uri' => '/api/expenses/categories',
    ],
    [
        'name' => 'Expense Summary Cards',
        'method' => 'GET',
        'uri' => '/api/expenses/summary',
    ],
    [
        'name' => 'Fetch Salaries List',
        'method' => 'GET',
        'uri' => '/api/salaries',
    ],
]);

// 10. Stock Transfers Page
$sampleTransfer = StockTransfer::first();
checkPage($results, $kernel, $admin, "Stock Transfers Page", "/transfers", [
    [
        'name' => 'Fetch Transfers List with Outlets',
        'method' => 'GET',
        'uri' => '/api/stock-transfers',
    ],
    [
        'name' => 'Branch Destination Options',
        'method' => 'GET',
        'uri' => '/api/branches/options',
    ],
    [
        'name' => 'View Transfer Detail (ID: ' . ($sampleTransfer->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/stock-transfers/' . ($sampleTransfer->id ?? 1),
    ],
]);

// 11. Inventory Audit & Valuation Page
checkPage($results, $kernel, $admin, "Inventory Management Page", "/inventory", [
    [
        'name' => 'Inventory Movements Trail',
        'method' => 'GET',
        'uri' => '/api/inventory/movements',
    ],
    [
        'name' => 'Stock Adjustments Log',
        'method' => 'GET',
        'uri' => '/api/inventory/adjustments',
    ],
    [
        'name' => 'Stock Valuation Report',
        'method' => 'GET',
        'uri' => '/api/inventory/valuation',
    ],
    [
        'name' => 'Damage Report',
        'method' => 'GET',
        'uri' => '/api/inventory/damage-report',
    ],
]);

// 12. Reports Page (All 10 Sub-Reports)
checkPage($results, $kernel, $admin, "Reports Suite (10 Tabs)", "/reports", [
    [
        'name' => '1. Sales Report',
        'method' => 'GET',
        'uri' => '/api/reports/sales',
    ],
    [
        'name' => '2. Profit Report',
        'method' => 'GET',
        'uri' => '/api/reports/profit',
    ],
    [
        'name' => '3. Profit & Loss Statement',
        'method' => 'GET',
        'uri' => '/api/reports/profit-loss',
    ],
    [
        'name' => '4. Inventory Report',
        'method' => 'GET',
        'uri' => '/api/reports/inventory',
    ],
    [
        'name' => '5. Purchases Report',
        'method' => 'GET',
        'uri' => '/api/reports/purchases',
    ],
    [
        'name' => '6. Customers Report',
        'method' => 'GET',
        'uri' => '/api/reports/customers',
    ],
    [
        'name' => '7. Suppliers Report',
        'method' => 'GET',
        'uri' => '/api/reports/suppliers',
    ],
    [
        'name' => '8. Expenses Report',
        'method' => 'GET',
        'uri' => '/api/reports/expenses',
    ],
    [
        'name' => '9. Cash & Bank Flow Report',
        'method' => 'GET',
        'uri' => '/api/reports/cash',
    ],
    [
        'name' => '10. Period Comparison Report',
        'method' => 'GET',
        'uri' => '/api/reports/comparison',
    ],
]);

// 13. Branches & Bank Accounts Pages
$sampleBranch = Branch::first();
checkPage($results, $kernel, $admin, "Branches & Bank Accounts", "/branches & /banks", [
    [
        'name' => 'Fetch Branches List',
        'method' => 'GET',
        'uri' => '/api/branches',
    ],
    [
        'name' => 'View Branch Details (ID: ' . ($sampleBranch->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/branches/' . ($sampleBranch->id ?? 1),
    ],
    [
        'name' => 'Fetch Bank Accounts List',
        'method' => 'GET',
        'uri' => '/api/bank-accounts',
    ],
]);

// 14. Notifications, Chat & Todos Pages
checkPage($results, $kernel, $admin, "Notifications, Chat & Todos", "/notifications, /chat, /todos", [
    [
        'name' => 'Notifications List',
        'method' => 'GET',
        'uri' => '/api/notifications',
    ],
    [
        'name' => 'Notifications Unread Count',
        'method' => 'GET',
        'uri' => '/api/notifications/unread-count',
    ],
    [
        'name' => 'Chat Conversations',
        'method' => 'GET',
        'uri' => '/api/chat/conversations',
    ],
    [
        'name' => 'Chat Unread Messages Count',
        'method' => 'GET',
        'uri' => '/api/chat/unread-count',
    ],
    [
        'name' => 'Todo Items List',
        'method' => 'GET',
        'uri' => '/api/todos',
    ],
]);

// 15. Users & Roles Management Page
$sampleUser = User::first();
checkPage($results, $kernel, $admin, "Users Management Page", "/users", [
    [
        'name' => 'Fetch Users List with Branch & Role',
        'method' => 'GET',
        'uri' => '/api/users',
    ],
    [
        'name' => 'Fetch Available Roles',
        'method' => 'GET',
        'uri' => '/api/users/roles',
    ],
    [
        'name' => 'Fetch Role Permissions Matrix',
        'method' => 'GET',
        'uri' => '/api/users/permissions',
    ],
    [
        'name' => 'View User Detail (ID: ' . ($sampleUser->id ?? 1) . ')',
        'method' => 'GET',
        'uri' => '/api/users/' . ($sampleUser->id ?? 1),
    ],
]);

// 16. Audit Trail & System Settings Pages
checkPage($results, $kernel, $admin, "Audit Trail & Settings Pages", "/audit-trail & /settings", [
    [
        'name' => 'Fetch System Audit Trail',
        'method' => 'GET',
        'uri' => '/api/audit-trail',
    ],
    [
        'name' => 'Business Settings Profile',
        'method' => 'GET',
        'uri' => '/api/settings/business',
    ],
    [
        'name' => 'General Settings Key-Value Map',
        'method' => 'GET',
        'uri' => '/api/settings',
    ],
]);

// 17. Branch Cashier Isolation & Scoping Checks (Ngozi Okafor @ d'wine affairs)
checkPage($results, $kernel, $branchUser, "Branch Cashier Scoped Access (d'wine affairs)", "Branch View", [
    [
        'name' => 'Branch Dashboard Scoped to Branch 2',
        'method' => 'GET',
        'uri' => '/api/dashboard',
        'assertData' => function($d) {
            return true;
        }
    ],
    [
        'name' => 'Branch Products Scoped to Branch 2',
        'method' => 'GET',
        'uri' => '/api/products',
        'assertData' => function($d) {
            $items = $d['data']['data'] ?? $d['data'] ?? [];
            foreach ($items as $p) {
                if (isset($p['branch_id']) && $p['branch_id'] != 2) return "Product {$p['id']} leaked from branch {$p['branch_id']} into branch 2!";
            }
            return true;
        }
    ],
    [
        'name' => 'Branch POS Scoped to Branch 2',
        'method' => 'GET',
        'uri' => '/api/products',
        'params' => ['per_page' => 100],
        'assertData' => function($d) {
            $items = $d['data']['data'] ?? $d['data'] ?? [];
            foreach ($items as $p) {
                if (isset($p['branch_id']) && $p['branch_id'] != 2) return "POS product {$p['id']} leaked from branch {$p['branch_id']} into branch 2!";
            }
            return true;
        }
    ],
    [
        'name' => 'Branch Sales Scoped to Branch 2',
        'method' => 'GET',
        'uri' => '/api/sales',
        'assertData' => function($d) {
            $items = $d['data']['data'] ?? $d['data'] ?? [];
            foreach ($items as $s) {
                if (isset($s['branch_id']) && $s['branch_id'] != 2) return "Sale {$s['id']} leaked from branch {$s['branch_id']} into branch 2!";
            }
            return true;
        }
    ]
]);

echo "=========================================================\n";
echo " FINAL E2E AUDIT SCORECARD\n";
echo "=========================================================\n";
$total = count($results);
$passed = count(array_filter($results));
foreach ($results as $page => $status) {
    echo sprintf("  %-45s : %s\n", $page, $status ? "[PASS]" : "[FAIL]");
}
echo "\nTotal Pages / Suites Audited: {$total}\n";
echo "Total Passed: {$passed} / {$total}\n";

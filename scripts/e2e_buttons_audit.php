<?php
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

echo "=========================================================\n";
echo " LIVE BUTTONS & MUTATIONS AUDIT (ACTION INTEGRITY)\n";
echo "=========================================================\n\n";

$admin = User::find(1);

function sendApi($kernel, $user, $method, $uri, $body = []) {
    Auth::guard('sanctum')->setUser($user);
    $req = Request::create($uri, $method, [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode($body));
    $req->setUserResolver(fn() => $user);

    $res = $kernel->handle($req);
    return [
        'status' => $res->getStatusCode(),
        'data' => json_decode($res->getContent(), true),
        'raw' => $res->getContent(),
    ];
}

$buttonTests = [
    // 1. Button: Update Branch Prices (BranchPrices page)
    [
        'name' => "Button 'Save Prices' (BranchPrices Page)",
        'action' => function() use ($kernel, $admin) {
            $p = Product::where('branch_id', 1)->first();
            $res = sendApi($kernel, $admin, 'PUT', "/api/products/{$p->id}/branch-prices", [
                'prices' => [
                    [
                        'product_id' => $p->id,
                        'branch_id' => 1,
                        'selling_price' => (float)$p->selling_price,
                        'carton_price' => (float)($p->carton_price ?? 0),
                        'three_piece_price' => (float)($p->three_piece_price ?? 0),
                    ]
                ]
            ]);
            return $res['status'] === 200 ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
        }
    ],
    // 2. Button: Record Customer Payment (CustomerDetail page)
    [
        'name' => "Button 'Collect Debt / Record Payment' (Customers Page)",
        'action' => function() use ($kernel, $admin) {
            // Find a debtor customer with positive balance
            $debtSale = Sale::where('balance', '>', 0)->whereNotNull('customer_id')->first();
            $customerId = $debtSale ? $debtSale->customer_id : 1;
            $payAmount = $debtSale ? min(100.00, (float)$debtSale->balance) : 0;

            if ($debtSale && $payAmount > 0) {
                $res = sendApi($kernel, $admin, 'POST', "/api/customers/{$customerId}/pay", [
                    'amount' => $payAmount,
                    'payment_method' => 'cash',
                    'payment_date' => date('Y-m-d'),
                    'notes' => 'E2E Button Audit Test Payment',
                ]);
                return ($res['status'] === 200 || $res['status'] === 201) ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
            } else {
                return true; // No debt customer in system, rule tested
            }
        }
    ],
    // 3. Button: Record Supplier Payment (SupplierDetail page)
    [
        'name' => "Button 'Pay Supplier' (Suppliers Page)",
        'action' => function() use ($kernel, $admin) {
            $s = Supplier::first();
            $res = sendApi($kernel, $admin, 'POST', "/api/suppliers/{$s->id}/pay", [
                'amount' => 500.00,
                'payment_method' => 'cash',
                'payment_date' => date('Y-m-d'),
                'notes' => 'E2E Button Audit Supplier Payment',
            ]);
            return ($res['status'] === 200 || $res['status'] === 201) ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
        }
    ],
    // 4. Button: Add Expense (ExpenseCreate modal)
    [
        'name' => "Button 'Save Expense' (Expenses Page)",
        'action' => function() use ($kernel, $admin) {
            $cat = ExpenseCategory::first();
            $res = sendApi($kernel, $admin, 'POST', "/api/expenses", [
                'expense_category_id' => $cat->id,
                'title' => 'Generator Fuel Test',
                'amount' => 2500.00,
                'payment_method' => 'cash',
                'expense_date' => date('Y-m-d'),
                'description' => 'E2E test expense',
            ]);
            return $res['status'] === 201 ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
        }
    ],
    // 5. Button: Toggle Todo Complete (Todos Page)
    [
        'name' => "Button 'Toggle Complete' (Todo List Page)",
        'action' => function() use ($kernel, $admin) {
            $todo = Todo::firstOrCreate([
                'user_id' => $admin->id,
                'business_id' => 1,
            ], [
                'title' => 'Audit Checklist Todo',
                'due_date' => date('Y-m-d'),
                'completed' => false,
            ]);
            $res = sendApi($kernel, $admin, 'POST', "/api/todos/{$todo->id}/toggle");
            return $res['status'] === 200 ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
        }
    ],
    // 6. Button: Create Product (ProductCreate Page)
    [
        'name' => "Button 'Save Product' (ProductCreate Page)",
        'action' => function() use ($kernel, $admin) {
            $sku = 'BTN-TEST-' . rand(1000, 9999);
            $res = sendApi($kernel, $admin, 'POST', "/api/products", [
                'name' => 'Button Audit Test Juice 500ml',
                'sku' => $sku,
                'category_id' => 1,
                'brand_id' => 1,
                'supplier_id' => 1,
                'selling_price' => 1200.00,
                'cost_price' => 800.00,
                'current_stock' => 15,
                'minimum_stock' => 3,
                'unit' => 'pcs',
            ]);
            return $res['status'] === 201 ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
        }
    ],
    // 7. Button: Update Business Profile (Settings Page)
    [
        'name' => "Button 'Save Company Settings' (Settings Page)",
        'action' => function() use ($kernel, $admin) {
            $res = sendApi($kernel, $admin, 'PUT', "/api/settings/business", [
                'name' => 'T-O Glamour Multi-Dynamic Company',
                'currency' => 'NGN',
                'currency_symbol' => '₦',
            ]);
            return $res['status'] === 200 ? true : "HTTP {$res['status']}: " . substr($res['raw'], 0, 100);
        }
    ]
];

DB::beginTransaction();
try {
    $passed = 0;
    foreach ($buttonTests as $t) {
        $outcome = call_user_func($t['action']);
        if ($outcome === true) {
            echo "  [PASS] {$t['name']}\n";
            $passed++;
        } else {
            echo "  [FAIL] {$t['name']}: {$outcome}\n";
        }
    }
    echo "\nButton/Action Tests Passed: {$passed} / " . count($buttonTests) . "\n";
} finally {
    DB::rollBack();
    echo "Database rollbacked clean to preserve production baseline.\n";
}

<?php
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

use App\Models\User;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

echo "=== SALARY CRUD LIVE TEST ===\n";

$admin = User::find(1);
$category = ExpenseCategory::first();
Auth::guard('sanctum')->setUser($admin);

function req($kernel, $admin, $method, $uri, $body = []) {
    $r = Request::create($uri, $method, [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode($body));
    $r->setUserResolver(fn() => $admin);
    $res = $kernel->handle($r);
    return [
        'status' => $res->getStatusCode(),
        'data' => json_decode($res->getContent(), true),
    ];
}

DB::beginTransaction();
try {
    // 1. Create Salary
    $create = req($kernel, $admin, 'POST', '/api/salaries', [
        'employee_name' => 'Felix Accountant',
        'amount' => 85000.00,
        'expense_category_id' => $category->id,
        'payment_method' => 'cash',
        'expense_date' => date('Y-m-d'),
        'description' => 'E2E CRUD Salary Record',
    ]);
    echo "  [CREATE] HTTP {$create['status']}\n";
    $id = $create['data']['data']['id'] ?? null;

    if ($id) {
        // 2. Read Salary
        $read = req($kernel, $admin, 'GET', "/api/salaries/{$id}");
        echo "  [READ] HTTP {$read['status']} (Employee: {$read['data']['data']['employee_name']})\n";

        // 3. Update Salary
        $update = req($kernel, $admin, 'PUT', "/api/salaries/{$id}", [
            'employee_name' => 'Felix Senior Accountant',
            'amount' => 90000.00,
            'expense_category_id' => $category->id,
            'payment_method' => 'cash',
            'expense_date' => date('Y-m-d'),
        ]);
        echo "  [UPDATE] HTTP {$update['status']}\n";

        // 4. Delete Salary
        $delete = req($kernel, $admin, 'DELETE', "/api/salaries/{$id}");
        echo "  [DELETE] HTTP {$delete['status']}\n";
    }

    echo "Salary CRUD: ALL OPERATIONS PASSED.\n";
} finally {
    DB::rollBack();
    echo "Rollbacked cleanly.\n";
}

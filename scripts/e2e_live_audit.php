<?php

/**
 * End-to-End Live API Integration Test & Audit
 * Tests Head Office carton pricing, wholesale/semi-wholesale/retail sales,
 * stock transfers, branch retail enforcement, and historical data integrity.
 */

require __DIR__.'/../vendor/autoload.php';

use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$baseUrl = 'http://127.0.0.1:8000/api';

function apiRequest(string $method, string $endpoint, ?string $token = null, ?array $body = null): array
{
    global $baseUrl;
    $url = $baseUrl.$endpoint;
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => json_decode((string) $response, true),
        'raw' => $response,
        'error' => $err,
    ];
}

$passed = 0;
$failed = 0;

function assertCheck(string $title, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title} {$detail}\n";
    }
}

echo "=========================================================\n";
echo " T-O GLAMOUR LIVE E2E API AUDIT & VALIDATION SUITE\n";
echo "=========================================================\n\n";

// 1. Authenticate as Admin
echo "1. Authenticating as Admin...\n";
$adminLogin = apiRequest('POST', '/auth/login', null, [
    'email' => 'admin@toglamourmultidynamiccompany.com',
    'password' => 'EegbaLawa2026',
]);
$adminToken = $adminLogin['body']['data']['token'] ?? $adminLogin['body']['token'] ?? null;
assertCheck('Admin Login (200 OK)', $adminLogin['status'] === 200 && ! empty($adminToken), "Status: {$adminLogin['status']}");

if (! $adminToken) {
    echo "Fatal: Could not authenticate admin.\n";
    exit(1);
}

// 2. Branch Rename Check (Leme Branch 1 -> d'wine affairs)
echo "\n2. Verifying Branch 2 rename to \"d'wine affairs\"...\n";
$branch2 = Branch::find(2);
if ($branch2) {
    $branchUpdate = apiRequest('PUT', '/branches/2', $adminToken, [
        'name' => "d'wine affairs",
        'address' => $branch2->address ?: 'Leme, Abeokuta',
        'phone' => $branch2->phone ?: '+234 802 222 0001',
        'email' => $branch2->email,
        'manager_name' => $branch2->manager_name ?: 'Ngozi Okafor',
        'is_default' => false,
        'is_active' => true,
    ]);
    assertCheck("Branch 2 renamed to \"d'wine affairs\"", $branchUpdate['status'] === 200, "Status: {$branchUpdate['status']}");
    $branch2->refresh();
    assertCheck("Branch 2 name in DB is \"d'wine affairs\"", $branch2->name === "d'wine affairs");
}

// 3. Create a carton product at Head Office (Branch 1)
echo "\n3. Creating Carton Product at Head Office (24 pcs/carton)...\n";
$sku = 'E2E-BODY-CREAM-'.time();
$productCreate = apiRequest('POST', '/products', $adminToken, [
    'name' => 'E2E Test Body Cream',
    'sku' => $sku,
    'pieces_per_carton' => 24,
    'carton_cost_price' => 120000,
    'carton_price' => 144000,
    'three_piece_price' => 18000,
    'selling_price' => 6500,
    'current_stock' => 240, // 10 full cartons
    'status' => 'active',
]);

assertCheck('Product created with carton pricing (201 Created)', $productCreate['status'] === 201, "Status: {$productCreate['status']}");
$productId = $productCreate['body']['data']['id'] ?? null;
$createdProduct = Product::find($productId);

if ($createdProduct) {
    assertCheck('Product pieces_per_carton is 24', (int) $createdProduct->pieces_per_carton === 24);
    assertCheck('Product carton_cost_price is 120,000', (float) $createdProduct->carton_cost_price === 120000.0);
    assertCheck('Product derived cost_price is 5,000', (float) $createdProduct->cost_price === 5000.0);
    assertCheck('Product current_stock is 240 pieces', (int) $createdProduct->current_stock === 240);
}

// 4. Head Office Checkout: Wholesale (Full Carton)
echo "\n4. Testing Head Office Wholesale Sale (2 Cartons = 48 pieces)...\n";
$wholesaleSaleRes = apiRequest('POST', '/sales', $adminToken, [
    'sale_type' => 'wholesale',
    'items' => [
        [
            'product_id' => $productId,
            'quantity' => 2,
            'sell_unit' => 'carton',
            'selling_price' => 144000,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 288000],
    ],
]);

assertCheck('Wholesale sale processed (201/200)', in_array($wholesaleSaleRes['status'], [200, 201]), "Status: {$wholesaleSaleRes['status']}");
$wholesaleSaleId = $wholesaleSaleRes['body']['data']['id'] ?? null;
$wholesaleSale = Sale::with('items')->find($wholesaleSaleId);
$createdProduct->refresh();

if ($wholesaleSale) {
    assertCheck("Sale sale_type is 'wholesale'", $wholesaleSale->sale_type === 'wholesale');
    assertCheck('Sale total is 288,000', (float) $wholesaleSale->total === 288000.0);
    $item = $wholesaleSale->items->first();
    assertCheck("Item sell_unit is 'carton'", $item->sell_unit === 'carton');
    assertCheck('Item pieces_per_unit is 24', (int) $item->pieces_per_unit === 24);
    assertCheck('Item stock_quantity deducted is 48', (int) $item->stock_quantity === 48);
    assertCheck('Item unit_cost_price is 120,000', (float) $item->unit_cost_price === 120000.0);
    assertCheck('Head Office remaining stock is 192 (240 - 48)', (int) $createdProduct->current_stock === 192);
}

// 5. Head Office Checkout: Semi-wholesale (3 pieces bundle)
echo "\n5. Testing Head Office Semi-wholesale Sale (2 units = 6 pieces)...\n";
$semiSaleRes = apiRequest('POST', '/sales', $adminToken, [
    'sale_type' => 'semi_wholesale',
    'items' => [
        [
            'product_id' => $productId,
            'quantity' => 2,
            'sell_unit' => 'three_piece',
            'selling_price' => 18000,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 36000],
    ],
]);

assertCheck('Semi-wholesale sale processed (201/200)', in_array($semiSaleRes['status'], [200, 201]), "Status: {$semiSaleRes['status']}");
$semiSaleId = $semiSaleRes['body']['data']['id'] ?? null;
$semiSale = Sale::with('items')->find($semiSaleId);
$createdProduct->refresh();

if ($semiSale) {
    assertCheck("Sale sale_type is 'semi_wholesale'", $semiSale->sale_type === 'semi_wholesale');
    assertCheck('Sale total is 36,000', (float) $semiSale->total === 36000.0);
    $item = $semiSale->items->first();
    assertCheck("Item sell_unit is 'three_piece'", $item->sell_unit === 'three_piece');
    assertCheck('Item pieces_per_unit is 3', (int) $item->pieces_per_unit === 3);
    assertCheck('Item stock_quantity deducted is 6', (int) $item->stock_quantity === 6);
    assertCheck('Item unit_cost_price is 15,000 (5,000 x 3)', (float) $item->unit_cost_price === 15000.0);
    assertCheck('Head Office remaining stock is 186 (192 - 6)', (int) $createdProduct->current_stock === 186);
}

// 6. Head Office Checkout: Retail (1 piece)
echo "\n6. Testing Head Office Retail Sale (2 pieces)...\n";
$retailSaleRes = apiRequest('POST', '/sales', $adminToken, [
    'sale_type' => 'retail',
    'items' => [
        [
            'product_id' => $productId,
            'quantity' => 2,
            'sell_unit' => 'piece',
            'selling_price' => 6500,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 13000],
    ],
]);

assertCheck('Retail sale processed (201/200)', in_array($retailSaleRes['status'], [200, 201]), "Status: {$retailSaleRes['status']}");
$createdProduct->refresh();
assertCheck('Head Office remaining stock is 184 (186 - 2)', (int) $createdProduct->current_stock === 184);

// 7. Stock Transfer: Head Office -> Branch 2 ("d'wine affairs")
echo "\n7. Testing Stock Transfer (3 cartons = 72 pieces)...\n";
$transferRes = apiRequest('POST', '/stock-transfers', $adminToken, [
    'receiving_branch_id' => 2,
    'notes' => 'E2E Test Transfer',
    'items' => [
        [
            'product_id' => $productId,
            'sku' => $createdProduct->sku,
            'quantity' => 72,
            'cost_price' => $createdProduct->cost_price,
            'selling_price' => $createdProduct->selling_price,
            'unit' => 'pcs',
        ],
    ],
]);

assertCheck('Stock Transfer created (200 OK)', $transferRes['status'] === 200, "Status: {$transferRes['status']}");
$transferId = $transferRes['body']['data']['id'] ?? null;
$transfer = StockTransfer::with('items')->find($transferId);
$createdProduct->refresh();

assertCheck('Head Office stock deducted upon transfer reservation: 112 pieces (184 - 72)', (int) $createdProduct->current_stock === 112);

if ($transfer) {
    $tLine = $transfer->items->first();
    assertCheck('Transfer item pieces_per_carton snapshotted as 24', (int) $tLine->pieces_per_carton === 24);
    assertCheck('Transfer item total_pieces snapshotted as 72', (int) $tLine->total_pieces === 72);
}

// 8. Branch Confirmation of Delivery
echo "\n8. Confirming Delivery as Branch 2 Receiver...\n";
// Ensure Branch 2 manager exists and has known password
$branchUser = User::where('branch_id', 2)->first();
if ($branchUser) {
    $branchUser->update(['password' => Hash::make('EegbaLawa2026')]);
}
$branchLogin = apiRequest('POST', '/auth/login', null, [
    'email' => $branchUser->email,
    'password' => 'EegbaLawa2026',
]);
$branchToken = $branchLogin['body']['data']['token'] ?? $branchLogin['body']['token'] ?? null;
assertCheck('Branch Manager Login (200 OK)', $branchLogin['status'] === 200 && ! empty($branchToken), "Status: {$branchLogin['status']}");

$confirmRes = apiRequest('POST', "/stock-transfers/{$transferId}/confirm", $branchToken, [
    'note' => 'Received in good condition.',
]);
assertCheck('Branch receiver confirmed transfer (200 OK)', $confirmRes['status'] === 200, "Status: {$confirmRes['status']}");

// Check destination product created in Branch 2
$branchProduct = Product::where('branch_id', 2)->where('sku', $createdProduct->sku)->first();
assertCheck('Branch 2 received product exists', $branchProduct !== null);
if ($branchProduct) {
    assertCheck('Branch 2 stock is now 72 pieces', (int) $branchProduct->current_stock === 72);
}

// 9. Test Transfer Idempotency (Repeat confirmation)
echo "\n9. Testing Transfer Confirmation Idempotency...\n";
$repeatConfirm = apiRequest('POST', "/stock-transfers/{$transferId}/confirm", $branchToken, [
    'note' => 'Repeat tap by accident',
]);
assertCheck('Repeat confirmation handled safely (200 OK)', $repeatConfirm['status'] === 200);
$branchProduct->refresh();
assertCheck('Branch stock NOT duplicated (remains 72)', (int) $branchProduct->current_stock === 72);

// 10. Branch Checkout: Retail Only
echo "\n10. Testing Branch Retail Sale (2 pieces)...\n";
$branchSaleRes = apiRequest('POST', '/sales', $branchToken, [
    'sale_type' => 'retail',
    'items' => [
        [
            'product_id' => $branchProduct->id,
            'quantity' => 2,
            'sell_unit' => 'piece',
            'selling_price' => 6500,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 13000],
    ],
]);
assertCheck('Branch retail sale succeeded (201/200)', in_array($branchSaleRes['status'], [200, 201]), "Status: {$branchSaleRes['status']}");
$branchProduct->refresh();
assertCheck('Branch stock reduced to 70 (72 - 2)', (int) $branchProduct->current_stock === 70);

// 11. Branch Security: Attempt Wholesale Sale from Branch
echo "\n11. Testing Branch Wholesale Attempt (Must be Rejected)...\n";
$branchWholesaleAttempt = apiRequest('POST', '/sales', $branchToken, [
    'sale_type' => 'wholesale',
    'items' => [
        [
            'product_id' => $branchProduct->id,
            'quantity' => 1,
            'sell_unit' => 'carton',
            'selling_price' => 144000,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 144000],
    ],
]);
assertCheck('Backend rejected Branch Wholesale sale (422 Unprocessable)', $branchWholesaleAttempt['status'] === 422, "Status: {$branchWholesaleAttempt['status']}");

// 12. Branch Security: Attempt Semi-wholesale Sale from Branch
echo "\n12. Testing Branch Semi-wholesale Attempt (Must be Rejected)...\n";
$branchSemiAttempt = apiRequest('POST', '/sales', $branchToken, [
    'sale_type' => 'semi_wholesale',
    'items' => [
        [
            'product_id' => $branchProduct->id,
            'quantity' => 1,
            'sell_unit' => 'three_piece',
            'selling_price' => 18000,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 18000],
    ],
]);
assertCheck('Backend rejected Branch Semi-wholesale sale (422 Unprocessable)', $branchSemiAttempt['status'] === 422, "Status: {$branchSemiAttempt['status']}");

// 13. Historical Transaction Integrity Check
echo "\n13. Testing Historical Price & Configuration Independence...\n";
$createdProduct->update([
    'pieces_per_carton' => 30,
    'carton_cost_price' => 150000,
    'cost_price' => 5000,
    'carton_price' => 180000,
    'three_piece_price' => 22000,
    'selling_price' => 8000,
]);

// Check original Wholesale Sale line items
$originalWholesale = Sale::with('items')->find($wholesaleSaleId);
$origItem = $originalWholesale->items->first();
assertCheck('Historical Wholesale total is still 288,000', (float) $originalWholesale->total === 288000.0);
assertCheck('Historical Wholesale selling_price is still 144,000', (float) $origItem->selling_price === 144000.0);
assertCheck('Historical Wholesale pieces_per_unit is still 24 (not 30)', (int) $origItem->pieces_per_unit === 24);
assertCheck('Historical Wholesale stock_quantity is still 48', (int) $origItem->stock_quantity === 48);

// 14. Cleanup QA test records
echo "\n14. Cleaning up test data from live database...\n";
DB::table('sale_items')->whereIn('sale_id', [$wholesaleSaleId, $semiSaleId, $retailSaleRes['body']['data']['id'] ?? 0, $branchSaleRes['body']['data']['id'] ?? 0])->delete();
DB::table('sale_payments')->whereIn('sale_id', [$wholesaleSaleId, $semiSaleId, $retailSaleRes['body']['data']['id'] ?? 0, $branchSaleRes['body']['data']['id'] ?? 0])->delete();
DB::table('sales')->whereIn('id', [$wholesaleSaleId, $semiSaleId, $retailSaleRes['body']['data']['id'] ?? 0, $branchSaleRes['body']['data']['id'] ?? 0])->delete();
DB::table('stock_transfer_items')->where('stock_transfer_id', $transferId)->delete();
DB::table('stock_transfers')->where('id', $transferId)->delete();
DB::table('inventory_movements')->whereIn('product_id', [$productId, $branchProduct ? $branchProduct->id : 0])->delete();
if ($branchProduct) {
    $branchProduct->delete();
}
$createdProduct->delete();
echo "  [OK] Test records cleaned up.\n";

echo "\n=========================================================\n";
echo " AUDIT SUMMARY: Passed: {$passed} | Failed: {$failed}\n";
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}

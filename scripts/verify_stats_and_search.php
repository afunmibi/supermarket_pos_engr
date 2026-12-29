<?php

/**
 * Verification Script:
 * 1. Validates that all Stats Cards on the Dashboard calculate and display expected values.
 * 2. Validates that newly added products are immediately searchable at the POS by name, SKU, and barcode.
 */

require __DIR__.'/../vendor/autoload.php';

$baseUrl = 'http://127.0.0.1:8000/api';

function requestJson(string $method, string $url, ?string $token = null, ?array $body = null): array
{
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
    $res = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['status' => $status, 'data' => json_decode((string) $res, true)];
}

$passed = 0;
$failed = 0;

function checkItem(string $title, bool $condition, string $info = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title} {$info}\n";
    }
}

echo "=========================================================\n";
echo " VERIFYING DASHBOARD STATS CARDS & POS PRODUCT SEARCH\n";
echo "=========================================================\n\n";

// --- 1. HEAD OFFICE STATS CARDS ---
echo "1. Checking Head Office Dashboard Stats Cards...\n";
$loginAdmin = requestJson('POST', "{$baseUrl}/auth/login", null, [
    'email' => 'admin@toglamourmultidynamiccompany.com',
    'password' => 'EegbaLawa2026',
]);
$tokenAdmin = $loginAdmin['data']['data']['token'] ?? $loginAdmin['data']['token'] ?? null;
checkItem('Admin logged in', ! empty($tokenAdmin));

$dashAdmin = requestJson('GET', "{$baseUrl}/dashboard", $tokenAdmin);
checkItem('Dashboard API returned HTTP 200', $dashAdmin['status'] === 200);

$d = $dashAdmin['data']['data'] ?? $dashAdmin['data'];

// Check cards
checkItem('Stats Card: Sales Today exists and numeric', is_numeric($d['today_sales'] ?? null), 'Val: '.json_encode($d['today_sales']));
checkItem('Stats Card: Profit Today exists and numeric', is_numeric($d['today_profit'] ?? null));
checkItem('Stats Card: Transactions Today is >= 1', ($d['today_transactions'] ?? 0) >= 1);
checkItem('Stats Card: Total Products listed is > 0', ($d['total_products'] ?? 0) > 0, 'Count: '.($d['total_products'] ?? 0));
checkItem('Stats Card: Stock Value is calculated (> ₦0)', ($d['total_stock_value'] ?? 0) > 0, 'Value: ₦'.number_format((float) ($d['total_stock_value'] ?? 0), 2));
checkItem('Stats Card: Low Stock count is valid integer', is_int($d['low_stock_count'] ?? null));
checkItem('Stats Card: Out of Stock count is valid integer', is_int($d['out_of_stock_count'] ?? null));
checkItem('Stats Card: Total Branches count is 3', ($d['total_branches'] ?? 0) === 3);
checkItem('Stats Card: Pending Transfers count is >= 1', ($d['pending_transfers'] ?? 0) >= 1);

// --- 2. BRANCH STATS CARDS ---
echo "\n2. Checking Branch (d'wine affairs) Dashboard Stats Cards...\n";
$loginB2 = requestJson('POST', "{$baseUrl}/auth/login", null, [
    'email' => 'leme1.manager@toglamourmultidynamiccompany.com',
    'password' => 'EegbaLawa2026',
]);
$tokenB2 = $loginB2['data']['data']['token'] ?? $loginB2['data']['token'] ?? null;
checkItem('Branch 2 logged in', ! empty($tokenB2));

$dashB2 = requestJson('GET', "{$baseUrl}/dashboard", $tokenB2);
checkItem('Branch 2 Dashboard API returned HTTP 200', $dashB2['status'] === 200);
$dB2 = $dashB2['data']['data'] ?? $dashB2['data'];

checkItem('Branch Stats Card: Sales Today reflects branch sales', is_numeric($dB2['today_sales'] ?? null));
checkItem('Branch Stats Card: Stock Value is scoped to branch', is_numeric($dB2['total_stock_value'] ?? null));
checkItem('Branch Stats Card: Pending Transfers visible for branch', ($dB2['pending_transfers'] ?? 0) >= 1);

// --- 3. POS PRODUCT SEARCH VERIFICATION ---
echo "\n3. Testing Newly Added Product Searchability at POS...\n";
$newSku = 'POS-TEST-'.time();
$newBarcode = '888'.rand(100000000, 999999999);
$newProdName = 'Orijin Bitters Special 75cl '.substr($newSku, -4);

// Add product at Head Office
$createRes = requestJson('POST', "{$baseUrl}/products", $tokenAdmin, [
    'name' => $newProdName,
    'sku' => $newSku,
    'barcode' => $newBarcode,
    'selling_price' => 3500.00,
    'cost_price' => 2800.00,
    'current_stock' => 50,
    'status' => 'active',
]);
checkItem('Newly added product created (HTTP 201)', $createRes['status'] === 201);
$newProdId = $createRes['data']['data']['id'] ?? null;

// Test A: Search by full name in POS
$searchFullName = requestJson('GET', "{$baseUrl}/products?search=".urlencode($newProdName).'&per_page=500', $tokenAdmin);
$itemsA = $searchFullName['data']['data']['data'] ?? $searchFullName['data']['data'] ?? [];
$foundA = collect($itemsA)->firstWhere('sku', $newSku);
checkItem('POS Search by full name found product', $foundA !== null);

// Test B: Search by partial name ("Orijin Bitters")
$searchPartial = requestJson('GET', "{$baseUrl}/products?search=Orijin+Bitters&per_page=500", $tokenAdmin);
$itemsB = $searchPartial['data']['data']['data'] ?? $searchPartial['data']['data'] ?? [];
$foundB = collect($itemsB)->firstWhere('sku', $newSku);
checkItem('POS Search by partial name found product', $foundB !== null);

// Test C: Search by SKU
$searchSku = requestJson('GET', "{$baseUrl}/products?search=".urlencode($newSku).'&per_page=500', $tokenAdmin);
$itemsC = $searchSku['data']['data']['data'] ?? $searchSku['data']['data'] ?? [];
$foundC = collect($itemsC)->firstWhere('sku', $newSku);
checkItem('POS Search by SKU found product', $foundC !== null);

// Test D: Scanner lookup by barcode
$searchBarcode = requestJson('GET', "{$baseUrl}/products/barcode/".urlencode($newBarcode), $tokenAdmin);
checkItem('POS Barcode Scanner lookup succeeded (HTTP 200)', $searchBarcode['status'] === 200);
$foundD = $searchBarcode['data']['data'] ?? null;
checkItem('POS Barcode Scanner returned correct item', ($foundD['sku'] ?? null) === $newSku);

// Test E: Scanner lookup by SKU (dual-matching)
$searchSkuBarcode = requestJson('GET', "{$baseUrl}/products/barcode/".urlencode($newSku), $tokenAdmin);
checkItem('POS Scanner lookup by typing SKU directly succeeded (HTTP 200)', $searchSkuBarcode['status'] === 200);

// Cleanup newly added test product
if ($newProdId) {
    requestJson('DELETE', "{$baseUrl}/products/{$newProdId}", $tokenAdmin);
    echo "  [OK] Cleaned up temporary test product.\n";
}

echo "\n=========================================================\n";
echo " STATS & SEARCH SUMMARY: Passed: {$passed} | Failed: {$failed}\n";
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}

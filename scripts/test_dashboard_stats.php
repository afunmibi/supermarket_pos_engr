<?php

/**
 * Diagnostic test for Dashboard Stats Cards and POS Product Search.
 */
$baseUrl = 'http://127.0.0.1:8000/api';

function curlJson(string $method, string $url, ?string $token = null, ?array $body = null): array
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

// 1. Authenticate
$login = curlJson('POST', "{$baseUrl}/auth/login", null, [
    'email' => 'admin@toglamourmultidynamiccompany.com',
    'password' => 'EegbaLawa2026',
]);
$token = $login['data']['data']['token'] ?? $login['data']['token'] ?? null;
if (! $token) {
    echo "Login failed\n";
    exit(1);
}

echo "=== 1. DASHBOARD STATS CARDS CHECK ===\n";
$dash = curlJson('GET', "{$baseUrl}/dashboard", $token);
if ($dash['status'] !== 200) {
    echo "Dashboard request failed with status: {$dash['status']}\n";
    exit(1);
}

$d = $dash['data']['data'] ?? $dash['data'];

echo "Today Metrics:\n";
echo '  - Sales today: '.($d['today_sales'] ?? 'NULL')."\n";
echo '  - Profit today: '.($d['today_profit'] ?? 'NULL')."\n";
echo '  - Expenses today: '.($d['today_expenses'] ?? 'NULL')."\n";
echo '  - Transactions today: '.($d['today_transactions'] ?? 'NULL')."\n";

echo "Month Metrics:\n";
echo '  - Month sales: '.($d['month_sales'] ?? 'NULL')."\n";
echo '  - Month profit: '.($d['month_profit'] ?? 'NULL')."\n";
echo '  - Month transactions: '.($d['month_transactions'] ?? 'NULL')."\n";

echo "All-Time Metrics:\n";
echo '  - All-time sales: '.($d['all_time_sales'] ?? 'NULL')."\n";
echo '  - All-time profit: '.($d['all_time_profit'] ?? 'NULL')."\n";
echo '  - All-time transactions: '.($d['all_time_transactions'] ?? 'NULL')."\n";

echo "Stock Metrics:\n";
echo '  - Total products: '.($d['total_products'] ?? 'NULL')."\n";
echo '  - Stock value: '.($d['total_stock_value'] ?? 'NULL')."\n";
echo '  - Low stock: '.($d['low_stock_count'] ?? 'NULL')."\n";
echo '  - Out of stock: '.($d['out_of_stock_count'] ?? 'NULL')."\n";

echo "Directory Metrics:\n";
echo '  - Total customers: '.($d['total_customers'] ?? 'NULL')."\n";
echo '  - Total suppliers: '.($d['total_suppliers'] ?? 'NULL')."\n";
echo '  - Total categories: '.($d['total_categories'] ?? 'NULL')."\n";
echo '  - Total brands: '.($d['total_brands'] ?? 'NULL')."\n";
echo '  - Total branches: '.($d['total_branches'] ?? 'NULL')."\n";
echo '  - Pending transfers: '.($d['pending_transfers'] ?? 'NULL')."\n";

echo "\n=== 2. POS SEARCH CHECKS ===\n";
// Let's test searching for various products in POS
$searches = [
    'Body Cream' => 'search by product name',
    'BDY-GLOW-24' => 'search by SKU/barcode',
    'Heineken' => 'search by brand/beverage name',
    'HEI-60CL-12' => 'search by SKU',
];

foreach ($searches as $term => $label) {
    $searchRes = curlJson('GET', "{$baseUrl}/products?search=".urlencode($term).'&per_page=100', $token);
    $items = $searchRes['data']['data']['data'] ?? $searchRes['data']['data'] ?? [];
    $count = count($items);
    echo "  [{$count} found] Search: \"{$term}\" ({$label})\n";
    if ($count > 0) {
        $first = $items[0];
        echo "    -> Found: {$first['name']} | SKU: {$first['sku']} | Stock: {$first['current_stock']} pcs | Price: ₦".number_format((float) $first['selling_price'], 2)."\n";
    }
}

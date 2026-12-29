<?php

/**
 * Live Branch Checkout & Security Validation
 * Tests that branches sell retail only, maintain isolated stock, and use their own retail prices.
 */
$baseUrl = 'http://127.0.0.1:8000/api';

function apiCall(string $method, string $endpoint, ?string $token = null, ?array $body = null): array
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
    curl_close($ch);

    return [
        'status' => $status,
        'body' => json_decode((string) $response, true),
    ];
}

$passed = 0;
$failed = 0;

function reportCheck(string $title, bool $condition, string $detail = ''): void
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
echo " LIVE BRANCH POINT OF SALE & ISOLATION VALIDATION\n";
echo "=========================================================\n\n";

// --- Branch 2 (d'wine affairs) ---
echo "1. Testing Branch 2 (d'wine affairs)...\n";
$loginB2 = apiCall('POST', '/auth/login', null, [
    'email' => 'leme1.manager@toglamourmultidynamiccompany.com',
    'password' => 'EegbaLawa2026',
]);
$tokenB2 = $loginB2['body']['data']['token'] ?? $loginB2['body']['token'] ?? null;
reportCheck('Branch 2 Login successful', $loginB2['status'] === 200 && ! empty($tokenB2));

// Fetch Branch 2 products
$prodsB2Res = apiCall('GET', '/products?search=Body+Cream', $tokenB2);
$prodsB2 = $prodsB2Res['body']['data']['data'] ?? $prodsB2Res['body']['data'] ?? [];
$creamB2 = $prodsB2[0] ?? null;

reportCheck('Branch 2 retrieves its own Body Cream', $creamB2 !== null);
if ($creamB2) {
    reportCheck('Branch 2 retail price is ₦6,500', (float) $creamB2['selling_price'] === 6500.0);
}

// Perform Branch 2 Retail Sale
$b2SaleRes = apiCall('POST', '/sales', $tokenB2, [
    'sale_type' => 'retail',
    'items' => [
        [
            'product_id' => $creamB2['id'],
            'quantity' => 1,
            'sell_unit' => 'piece',
            'selling_price' => 6500,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 6500],
    ],
]);
reportCheck('Branch 2 completes Retail Sale (201/200)', in_array($b2SaleRes['status'], [200, 201]));

// Attempt Wholesale Sale at Branch 2
$b2WholesaleAttempt = apiCall('POST', '/sales', $tokenB2, [
    'sale_type' => 'wholesale',
    'items' => [
        [
            'product_id' => $creamB2['id'],
            'quantity' => 1,
            'sell_unit' => 'carton',
            'selling_price' => 144000,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 144000],
    ],
]);
reportCheck('Branch 2 Wholesale attempt blocked by backend (HTTP 422)', $b2WholesaleAttempt['status'] === 422);

// --- Branch 3 (Leme Branch 2) ---
echo "\n2. Testing Branch 3 (Leme Branch 2)...\n";
$loginB3 = apiCall('POST', '/auth/login', null, [
    'email' => 'leme2.manager@toglamourmultidynamiccompany.com',
    'password' => 'EegbaLawa2026',
]);
$tokenB3 = $loginB3['body']['data']['token'] ?? $loginB3['body']['token'] ?? null;
reportCheck('Branch 3 Login successful', $loginB3['status'] === 200 && ! empty($tokenB3));

// Fetch Branch 3 products
$prodsB3Res = apiCall('GET', '/products?search=Body+Cream', $tokenB3);
$prodsB3 = $prodsB3Res['body']['data']['data'] ?? $prodsB3Res['body']['data'] ?? [];
$creamB3 = $prodsB3[0] ?? null;

reportCheck('Branch 3 retrieves its own Body Cream', $creamB3 !== null);
if ($creamB3) {
    reportCheck('Branch 3 retail price is distinct at ₦6,800', (float) $creamB3['selling_price'] === 6800.0);
}

// Perform Branch 3 Retail Sale
$b3SaleRes = apiCall('POST', '/sales', $tokenB3, [
    'sale_type' => 'retail',
    'items' => [
        [
            'product_id' => $creamB3['id'],
            'quantity' => 1,
            'sell_unit' => 'piece',
            'selling_price' => 6800,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 6800],
    ],
]);
reportCheck('Branch 3 completes Retail Sale (201/200)', in_array($b3SaleRes['status'], [200, 201]));

// Attempt Wholesale Sale at Branch 3
$b3WholesaleAttempt = apiCall('POST', '/sales', $tokenB3, [
    'sale_type' => 'wholesale',
    'items' => [
        [
            'product_id' => $creamB3['id'],
            'quantity' => 1,
            'sell_unit' => 'carton',
            'selling_price' => 148000,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 148000],
    ],
]);
reportCheck('Branch 3 Wholesale attempt blocked by backend (HTTP 422)', $b3WholesaleAttempt['status'] === 422);

// Cross-branch security: Branch 3 trying to sell Branch 2's product
$crossBranchAttempt = apiCall('POST', '/sales', $tokenB3, [
    'sale_type' => 'retail',
    'items' => [
        [
            'product_id' => $creamB2['id'],
            'quantity' => 1,
            'sell_unit' => 'piece',
            'selling_price' => 6500,
        ],
    ],
    'payments' => [
        ['payment_method' => 'cash', 'amount' => 6500],
    ],
]);
reportCheck('Cross-branch sale blocked (Branch 3 cannot sell Branch 2 stock)', in_array($crossBranchAttempt['status'], [404, 422]));

echo "\n=========================================================\n";
echo " LIVE BRANCH TEST SUMMARY: Passed: {$passed} | Failed: {$failed}\n";
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}

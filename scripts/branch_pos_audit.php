<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Branch;
use App\Models\Product;

echo PHP_EOL.'=== POS CLICKABILITY AUDIT — ALL BRANCHES ==='.PHP_EOL;

$totalBlocked = 0;
$totalBlocked3 = 0;
$totalOos = 0;
$totalNoPrice = 0;

foreach (Branch::orderBy('id')->get() as $branch) {
    echo PHP_EOL."Branch: {$branch->name} (id={$branch->id})".PHP_EOL;
    $products = Product::where('branch_id', $branch->id)
        ->get(['id', 'name', 'current_stock', 'selling_price', 'pieces_per_carton', 'carton_price', 'three_piece_price', 'status']);

    $total = $products->count();
    $oos = $products->where('current_stock', 0)->count();
    $ok = $products->where('current_stock', '>', 0)->count();

    // Carton products where stock < pieces_per_carton  (blocked in wholesale mode)
    $blocked = $products->filter(function ($p) {
        return $p->pieces_per_carton > 0
            && $p->carton_price > 0
            && $p->three_piece_price > 0
            && $p->current_stock > 0
            && $p->current_stock < $p->pieces_per_carton;
    });

    // Same but stock < 3 (blocked even in 3-piece mode)
    $blocked3 = $products->filter(function ($p) {
        return $p->pieces_per_carton > 0
            && $p->carton_price > 0
            && $p->three_piece_price > 0
            && $p->current_stock > 0
            && $p->current_stock < 3;
    });

    // In-stock products with no selling price
    $noPrice = $products->filter(function ($p) {
        return $p->current_stock > 0 && (float) $p->selling_price <= 0;
    });

    printf("  Total: %d | In stock: %d | Out of stock: %d\n", $total, $ok, $oos);
    printf("  Carton products blocked in wholesale (stock < ppc): %d\n", $blocked->count());
    foreach ($blocked as $p) {
        printf("    [ID %d] %s  |  stock=%d  ppc=%d\n", $p->id, $p->name, $p->current_stock, $p->pieces_per_carton);
    }
    printf("  Carton products ALSO blocked in 3-piece mode (stock < 3): %d\n", $blocked3->count());
    foreach ($blocked3 as $p) {
        printf("    [ID %d] %s  |  stock=%d\n", $p->id, $p->name, $p->current_stock);
    }
    printf("  In-stock products with selling_price=0: %d\n", $noPrice->count());
    foreach ($noPrice as $p) {
        printf("    [ID %d] %s\n", $p->id, $p->name);
    }

    $totalBlocked += $blocked->count();
    $totalBlocked3 += $blocked3->count();
    $totalOos += $oos;
    $totalNoPrice += $noPrice->count();
}

echo PHP_EOL.'=== SUMMARY ACROSS ALL BRANCHES ==='.PHP_EOL;
printf("  Out of stock products:                           %d\n", $totalOos);
printf("  Carton products blocked in wholesale mode:       %d\n", $totalBlocked);
printf("  Carton products blocked even in 3-piece mode:   %d\n", $totalBlocked3);
printf("  In-stock products with no selling price:         %d\n", $totalNoPrice);
echo PHP_EOL.'NOTE: The auto-fallback fix handles #2 and #3 — they will now sell as'.PHP_EOL;
echo '      individual pieces instead of being unclickable.'.PHP_EOL;
echo PHP_EOL.'Done.'.PHP_EOL;

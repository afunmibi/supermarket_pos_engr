<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Product;

$samples = Product::latest()->take(5)->get(['id', 'branch_id', 'name', 'sku', 'barcode', 'cost_price', 'selling_price']);
foreach ($samples as $s) {
    echo "ID: {$s->id} | Branch: {$s->branch_id} | Name: {$s->name} | SKU: {$s->sku} | Barcode: {$s->barcode}\n";
}

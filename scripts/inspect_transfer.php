<?php

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\StockTransfer;
use App\Models\StockTransferItem;

$t = StockTransfer::with(['items.product', 'sendingBranch', 'receivingBranch'])
    ->where('reference', 'LIKE', '%ZFCIGC%')
    ->first();

if (!$t) {
    echo "No transfer matched ZFCIGC\n";
    exit(1);
}

echo "Transfer ID: {$t->id}, Ref: {$t->reference}, Status: {$t->status}\n";
echo "Sending: {$t->sendingBranch?->name} (ID {$t->sending_branch_id})\n";
echo "Receiving: {$t->receivingBranch?->name} (ID {$t->receiving_branch_id})\n";
foreach ($t->items as $i) {
    echo "Item ID: {$i->id}, Name: {$i->product_name}, SKU: {$i->sku}, Unit: '{$i->unit}', Product Unit: '{$i->product?->unit}'\n";
    echo "Product ID in Item: {$i->product_id}\n";
    if ($i->product) {
        echo "Product details: Name: {$i->product->name}, Unit: '{$i->product->unit}'\n";
    } else {
        echo "Product is NULL!\n";
    }
}

<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Contracts\Console\Kernel;

$today = now()->format('Ymd');

echo "Today prefix: {$today}\n\n";

echo "Sales with today's invoice prefix (all businesses):\n";
foreach (Sale::withTrashed()->where('invoice_number', 'like', "INV-{$today}-%")->orderByDesc('invoice_number')->get() as $s) {
    echo "  id={$s->id} business_id={$s->business_id} invoice={$s->invoice_number} deleted_at={$s->deleted_at}\n";
}

echo "\nPurchases with today's reference prefix (all businesses):\n";
foreach (Purchase::withTrashed()->where('reference', 'like', "PUR-{$today}-%")->orderByDesc('reference')->get() as $p) {
    echo "  id={$p->id} business_id={$p->business_id} reference={$p->reference} deleted_at={$p->deleted_at}\n";
}

echo "\nSales table uses SoftDeletes? ".(method_exists(Sale::class, 'trashed') ? 'yes' : 'no')."\n";
echo 'Purchase table uses SoftDeletes? '.(method_exists(Purchase::class, 'trashed') ? 'yes' : 'no')."\n";

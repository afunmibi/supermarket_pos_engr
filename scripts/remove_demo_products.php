<?php

/**
 * Remove the seeded demo beverage catalogue from the main store now that the
 * real head-office product list has been imported.
 *
 * Products are soft deleted, so sales, purchases and stock movements that
 * already reference them keep their history; only the catalogue, POS and
 * inventory listings stop offering them. Pending stock transfers that carry
 * nothing but demo products are cancelled, so a removed product cannot be
 * resurrected at a branch by a late delivery confirmation.
 *
 * Run with `--dry-run` to see what would be removed:
 *
 *     php scripts/remove_demo_products.php --dry-run
 */

use App\Models\Product;
use App\Models\StockTransfer;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// The audit observer reads the current request, which a CLI script lacks.
$app->instance('request', Request::capture());

$mainStoreBranchId = 1;

/** The beverage list the seeder gave the main store. */
$demoSkus = [
    'TRP-60B-1', 'TRP-50C-1', 'HEI-60B-1', 'HEI-50C-1', 'STR-60B-1', 'STR-50C-1',
    'GLD-60B-1', 'LIF-60B-1', 'GDB-60B-1', 'EXP-60B-1', 'SAT-60B-1', 'DSP-50C-1',
    'GNS-60B-1', 'GNS-50C-1', 'HRP-60B-1', 'MLT-33C-1', 'MTG-33C-1', 'AMS-33C-1',
    'MTG-60P-1', 'COK-50P-1', 'FNT-50P-1', 'SPR-50P-1', 'COK-15L-1', 'FNT-15L-1',
    'SPR-15L-1', 'PEP-50P-1', 'SUP-50P-1', 'MIR-50P-1', 'SCH-33C-1', 'COK-35C-1',
    'EVA-75-1', 'EVA-15L-1', 'SWN-75-1', 'RAG-75-1', 'DSP-19L-1', 'RBL-25C-1',
    'MNS-50C-1', 'BLT-50C-1', 'SGR-75-1', 'GRD-70-1', 'CHL-75-1', 'LRD-75-1',
    'ORJ-75-1', 'ACT-100-1', 'ACT-200-1', 'ALO-200-1', 'YOY-200-1', 'RUZ-200-1',
    'CHV-1L-1', 'CHX-1L-1', 'FVA-1L-1', 'ICE-5KG-1', 'CHP-1L-1', 'TNC-33C-1',
];

/** Rows created while trying the application out; part of no real list. */
$testSkus = ['VOD16-0001', 'MJJ01-0001', 'PEP01-0001', 'UIT00-0001'];

$skus = array_merge($demoSkus, $testSkus);
$dryRun = in_array('--dry-run', $argv, true);

$liveBefore = Product::where('branch_id', $mainStoreBranchId)->count();

$products = Product::withTrashed()
    ->where('branch_id', $mainStoreBranchId)
    ->whereIn('sku', $skus)
    ->orderBy('id')
    ->get();

$removable = $products->whereNull('deleted_at');

$transfers = StockTransfer::with('items')
    ->where('status', 'pending_receiver')
    ->get()
    ->filter(fn (StockTransfer $transfer): bool => $transfer->items->isNotEmpty()
        && $transfer->items->every(fn ($item): bool => in_array($item->sku, $skus, true)));

echo 'Main store products now: '.$liveBefore.PHP_EOL;
echo 'Demo products to remove: '.$removable->count().PHP_EOL;

foreach ($removable as $product) {
    echo '  - '.$product->sku.'  '.$product->name.PHP_EOL;
}

echo 'Pending transfers to cancel: '.$transfers->count().PHP_EOL;

foreach ($transfers as $transfer) {
    echo '  - '.$transfer->reference.' -> '.$transfer->receiving_branch_id.' ('
        .$transfer->items->pluck('product_name')->implode(', ').')'.PHP_EOL;
}

if ($dryRun) {
    echo 'Dry run only, nothing was changed.'.PHP_EOL;

    return;
}

DB::transaction(function () use ($removable, $transfers) {
    foreach ($removable as $product) {
        $product->delete();
    }

    foreach ($transfers as $transfer) {
        $transfer->update([
            'status' => 'cancelled',
            'receiver_note' => 'Cancelled because the demo product list was removed.',
        ]);
    }
});

$liveAfter = Product::where('branch_id', $mainStoreBranchId)->count();

echo 'Removed: '.$removable->count().PHP_EOL;
echo 'Main store products now: '.$liveAfter.PHP_EOL;

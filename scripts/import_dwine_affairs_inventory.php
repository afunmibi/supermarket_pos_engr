<?php

/**
 * Import d'wine affairs inventory from storage/app/imports/dwine_affairs_stock.json
 *
 * d'wine affairs is Leme Branch 1 (branch_id 2).
 * Usage:
 *   php scripts/import_dwine_affairs_inventory.php           (Dry run: previews actions)
 *   php scripts/import_dwine_affairs_inventory.php --apply   (Applies changes to database)
 *   php scripts/import_dwine_affairs_inventory.php --apply --prices=prices.json
 */

require __DIR__.'/../vendor/autoload.php';

use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['apply', 'prices:', 'file:']);
$apply = array_key_exists('apply', $options);
$jsonFile = $options['file'] ?? (__DIR__.'/../storage/app/imports/dwine_affairs_stock.json');
$pricesFile = $options['prices'] ?? null;

if (! file_exists($jsonFile)) {
    fwrite(STDERR, "Error: JSON file not found at {$jsonFile}\n");
    exit(1);
}

$items = json_decode(file_get_contents($jsonFile), true);
if (! is_array($items) || count($items) === 0) {
    fwrite(STDERR, "Error: No items found in {$jsonFile}\n");
    exit(1);
}

$customPrices = [];
if ($pricesFile && file_exists($pricesFile)) {
    $customPrices = json_decode(file_get_contents($pricesFile), true) ?: [];
}

$branch = Branch::find(2);
if (! $branch) {
    fwrite(STDERR, "Error: Branch 2 (d'wine affairs) not found.\n");
    exit(1);
}

$businessId = $branch->business_id;

echo "=========================================================\n";
echo " D'WINE AFFAIRS (BRANCH 2) STOCK INVENTORY IMPORTER\n";
echo ' Mode: '.($apply ? 'APPLY (writing to database)' : 'DRY RUN (preview only)')."\n";
echo ' Total items in source: '.count($items)."\n";
echo "=========================================================\n\n";

$createdCount = 0;
$updatedCount = 0;

DB::beginTransaction();

try {
    // 1. Ensure categories exist
    $categoryMap = [];
    $allCategories = Category::where('business_id', $businessId)->get();
    foreach ($allCategories as $cat) {
        $categoryMap[mb_strtolower(trim($cat->name))] = $cat->id;
    }

    $existingProducts = Product::where('business_id', $businessId)
        ->where('branch_id', $branch->id)
        ->get()
        ->keyBy(fn ($p) => mb_strtolower(trim($p->name)));

    $usedSkus = Product::where('business_id', $businessId)
        ->where('branch_id', $branch->id)
        ->pluck('sku')
        ->flip()
        ->all();

    $skuGen = function (string $name, ?int $catId) use (&$usedSkus): string {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $name);
        $prefix = strtoupper(substr($clean, 0, 3)) ?: 'DWA';
        $catPart = $catId ? str_pad($catId, 2, '0', STR_PAD_LEFT) : '00';
        $seq = 1;
        do {
            $sku = "{$prefix}-{$catPart}-".str_pad($seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (isset($usedSkus[$sku]));
        $usedSkus[$sku] = true;

        return $sku;
    };

    foreach ($items as $idx => $item) {
        $name = trim($item['name']);
        $catName = trim($item['category'] ?? 'Other');
        $catKey = mb_strtolower($catName);

        if (! isset($categoryMap[$catKey])) {
            if ($apply) {
                $newCat = Category::create([
                    'business_id' => $businessId,
                    'name' => $catName,
                    'description' => "Category for {$catName}",
                ]);
                $categoryMap[$catKey] = $newCat->id;
            } else {
                $categoryMap[$catKey] = 999;
            }
        }
        $categoryId = $categoryMap[$catKey];

        $piecesPerCarton = (int) ($item['pieces_per_carton'] ?? 1);
        $totalPieces = (int) ($item['total_pieces'] ?? 0);

        // Prices if supplied
        $priceInfo = $customPrices[$name] ?? $customPrices[$item['base_name']] ?? null;
        $costPrice = $priceInfo['cost_price'] ?? $item['cost_price'] ?? 0.0;
        $sellingPrice = $priceInfo['selling_price'] ?? $item['selling_price'] ?? 0.0;
        $cartonCostPrice = $priceInfo['carton_cost_price'] ?? ($costPrice * $piecesPerCarton);
        $cartonPrice = $priceInfo['carton_price'] ?? null;
        $threePiecePrice = $priceInfo['three_piece_price'] ?? null;

        $nameKey = mb_strtolower($name);
        $existing = $existingProducts->get($nameKey);

        if ($existing) {
            $updatedCount++;
            echo " [UPDATE] {$name} (Stock: {$existing->current_stock} -> {$totalPieces} pcs, Pack: {$piecesPerCarton})\n";
            if ($apply) {
                $oldStock = $existing->current_stock;
                $existing->update([
                    'current_stock' => $totalPieces,
                    'pieces_per_carton' => $piecesPerCarton > 1 ? $piecesPerCarton : null,
                    'unit' => 'pcs',
                    'category_id' => $categoryId,
                    'stock_status' => $totalPieces <= 0 ? 'out_of_stock' : 'in_stock',
                ]);

                if ($totalPieces != $oldStock) {
                    InventoryMovement::create([
                        'product_id' => $existing->id,
                        'branch_id' => $branch->id,
                        'user_id' => 1,
                        'type' => 'adjustment',
                        'quantity' => $totalPieces - $oldStock,
                        'previous_stock' => $oldStock,
                        'new_stock' => $totalPieces,
                        'reference_type' => Product::class,
                        'reference_id' => $existing->id,
                        'reference_no' => 'INV-IMPORT-'.date('Ymd'),
                        'reason' => "d'wine affairs stock take import",
                        'movement_date' => now(),
                    ]);
                }
            }
        } else {
            $createdCount++;
            $sku = $skuGen($name, $categoryId);
            echo " [CREATE] {$name} (SKU: {$sku}, Stock: {$totalPieces} pcs, Pack: {$piecesPerCarton})\n";
            if ($apply) {
                $newProduct = Product::create([
                    'business_id' => $businessId,
                    'branch_id' => $branch->id,
                    'category_id' => $categoryId,
                    'name' => $name,
                    'sku' => $sku,
                    'barcode' => $sku,
                    'cost_price' => $costPrice,
                    'carton_cost_price' => $piecesPerCarton > 1 ? $cartonCostPrice : null,
                    'selling_price' => $sellingPrice,
                    'three_piece_price' => $threePiecePrice,
                    'carton_price' => $cartonPrice,
                    'pieces_per_carton' => $piecesPerCarton > 1 ? $piecesPerCarton : null,
                    'current_stock' => $totalPieces,
                    'minimum_stock' => 0,
                    'unit' => 'pcs',
                    'status' => 'active',
                    'stock_status' => $totalPieces <= 0 ? 'out_of_stock' : 'in_stock',
                    'description' => "Imported inventory item for d'wine affairs",
                ]);

                if ($totalPieces > 0) {
                    InventoryMovement::create([
                        'product_id' => $newProduct->id,
                        'branch_id' => $branch->id,
                        'user_id' => 1,
                        'type' => 'adjustment',
                        'quantity' => $totalPieces,
                        'previous_stock' => 0,
                        'new_stock' => $totalPieces,
                        'reference_type' => Product::class,
                        'reference_id' => $newProduct->id,
                        'reference_no' => 'INV-IMPORT-'.date('Ymd'),
                        'reason' => "Initial d'wine affairs stock inventory import",
                        'movement_date' => now(),
                    ]);
                }
            }
        }
    }

    if ($apply) {
        DB::commit();
        echo "\n>>> SUCCESS: All changes successfully committed to the database!\n";
    } else {
        DB::rollBack();
        echo "\n>>> DRY RUN COMPLETE: Run with --apply to commit changes.\n";
    }

    echo "Summary: New Products to Create: {$createdCount} | Existing to Update: {$updatedCount}\n";
} catch (Throwable $e) {
    DB::rollBack();
    echo "\n>>> ERROR: ".$e->getMessage()."\n".$e->getTraceAsString()."\n";
    exit(1);
}

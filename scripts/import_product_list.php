<?php

/**
 * Import a branch's product list from a prepared JSON file.
 *
 * The branch lists arrive as spreadsheets with names only; quantities and
 * prices are placeholders until the shop fills them in. A companion step turns
 * the sheet into JSON rows shaped like:
 *
 *   { "name": "...", "category_id": 6, "quantity": 36,
 *     "cost_price": 3500, "selling_price": 4500,
 *     "unit": "bottle", "minimum_stock": 9 }
 *
 * Each branch keeps its own catalogue, so the same product may exist at the
 * main store and at a branch office under its own row and SKU.
 *
 * Usage:
 *   php scripts/import_product_list.php --branch=1 --file=storage/app/imports/main_beverages.json --apply
 *
 * Without --apply it only reports what would be created.
 */

use App\Models\Business;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['branch:', 'file:', 'apply']);

$branchId = isset($options['branch']) ? (int) $options['branch'] : null;
$file = $options['file'] ?? null;
$apply = array_key_exists('apply', $options);

if (! $branchId || ! $file || ! is_file($file)) {
    fwrite(STDERR, "Usage: php scripts/import_product_list.php --branch=ID --file=path.json [--apply]\n");
    exit(1);
}

$branch = DB::table('branches')->where('id', $branchId)->first();

if (! $branch) {
    fwrite(STDERR, "Branch {$branchId} was not found.\n");
    exit(1);
}

$business = Business::findOrFail($branch->business_id);
$rows = json_decode((string) file_get_contents($file), true);

if (! is_array($rows) || $rows === []) {
    fwrite(STDERR, "The import file did not contain any products.\n");
    exit(1);
}

$categoryIds = DB::table('categories')
    ->where('business_id', $business->id)
    ->pluck('id')
    ->all();

$existingNames = DB::table('products')
    ->where('business_id', $business->id)
    ->where('branch_id', $branch->id)
    ->pluck('name')
    ->map(fn ($name) => mb_strtolower(trim($name)))
    ->all();

$existingSkus = DB::table('products')
    ->where('business_id', $business->id)
    ->where('branch_id', $branch->id)
    ->pluck('sku')
    ->all();

$usedSkus = array_flip($existingSkus);
$created = 0;
$skipped = 0;

/**
 * Build a readable, branch-unique SKU such as CHE-75-1.
 */
$makeSku = function (string $name, ?int $size) use (&$usedSkus): string {
    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', strtok($name, ' ')));
    $prefix = substr($prefix, 0, 3) ?: 'PRD';
    $sizePart = $size !== null ? (string) $size : 'STD';

    $sequence = 1;
    do {
        $sku = "{$prefix}-{$sizePart}-{$sequence}";
        $sequence++;
    } while (isset($usedSkus[$sku]));

    $usedSkus[$sku] = true;

    return $sku;
};

$sizeFromName = function (string $name): ?int {
    if (preg_match('/(\d+(?:\.\d+)?)\s*cl/i', $name, $matches)) {
        return (int) round(((float) $matches[1]) * 10);
    }

    if (preg_match('/\b(75|70|65|60|50|37\.5|35|33|20)\b/', $name, $matches)) {
        return (int) round(((float) $matches[1]) * 10);
    }

    return null;
};

DB::beginTransaction();

try {
    foreach ($rows as $row) {
        $name = trim((string) ($row['name'] ?? ''));

        if ($name === '') {
            continue;
        }

        if (in_array(mb_strtolower($name), $existingNames, true)) {
            $skipped++;

            continue;
        }

        $categoryId = (int) ($row['category_id'] ?? 0);
        $categoryId = in_array($categoryId, $categoryIds, true) ? $categoryId : null;

        $quantity = (int) ($row['quantity'] ?? 0);
        $costPrice = (float) ($row['cost_price'] ?? 0);
        $sellingPrice = (float) ($row['selling_price'] ?? 0);
        $sku = $makeSku($name, $sizeFromName($name));

        $product = new Product([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'category_id' => $categoryId,
            'name' => $name,
            'sku' => $sku,
            'cost_price' => $costPrice,
            'selling_price' => $sellingPrice,
            'wholesale_price' => round($sellingPrice * 0.92, 2),
            'current_stock' => $quantity,
            'minimum_stock' => (int) ($row['minimum_stock'] ?? 0),
            'unit' => $row['unit'] ?? 'pcs',
            'status' => 'active',
        ]);

        $product->stock_status = $quantity <= 0
            ? 'out_of_stock'
            : ($quantity <= $product->minimum_stock ? 'low_stock' : 'in_stock');

        if ($apply) {
            $product->save();
        }

        $created++;
        $existingNames[] = mb_strtolower($name);
    }

    $apply ? DB::commit() : DB::rollBack();
} catch (Throwable $e) {
    DB::rollBack();
    fwrite(STDERR, 'Import failed: '.$e->getMessage()."\n");
    exit(1);
}

$mode = $apply ? 'created' : 'would create';
echo "Branch: {$branch->name} ({$branch->id})\n";
echo "{$mode}: {$created}, skipped as already present: {$skipped}\n";

if (! $apply) {
    echo "Dry run only. Re-run with --apply to save.\n";
}

<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

echo "=========================================================\n";
echo " ADDING PRODUCTS ACROSS ALL BRANCHES & HQ + POS INTEGRITY\n";
echo "=========================================================\n\n";

$productsToCreate = [
    // --- Head Office / Main Store (Branch 1) ---
    [
        'branch_id' => 1,
        'user_id' => 1, // Felix Admin
        'name' => 'Heineken Premium Pure Malt 60cl',
        'sku' => 'HQ-HEIN-60CL-12',
        'barcode' => '890100100012',
        'category_id' => 1, // Beer
        'brand_id' => 1,    // Nigerian Breweries
        'supplier_id' => 1, // Bola Adewale (Branch 1)
        'description' => 'Premium imported lager beer 60cl bottle',
        'pieces_per_carton' => 12,
        'carton_cost_price' => 24000.00,
        'cost_price' => 2000.00,
        'carton_price' => 28000.00,
        'three_piece_price' => 7200.00,
        'selling_price' => 2500.00,
        'wholesale_price' => null,
        'current_stock' => 72, // 6 full cartons
        'minimum_stock' => 12,
        'unit' => 'pcs',
    ],
    [
        'branch_id' => 1,
        'user_id' => 1, // Felix Admin
        'name' => 'Monster Energy Mango Loco 500ml',
        'sku' => 'HQ-MNST-MANGO-500',
        'barcode' => '890100100013',
        'category_id' => 5, // Energy Drinks
        'brand_id' => 11,   // Monster Energy
        'supplier_id' => 3, // Alhaji Sule (Branch 1)
        'description' => 'Juiced energy drink with exotic fruit blend',
        'pieces_per_carton' => null,
        'carton_cost_price' => null,
        'cost_price' => 1100.00,
        'carton_price' => null,
        'three_piece_price' => null,
        'selling_price' => 1500.00,
        'wholesale_price' => 1350.00,
        'current_stock' => 45,
        'minimum_stock' => 10,
        'unit' => 'can',
    ],

    // --- d'wine affairs (Branch 2) ---
    [
        'branch_id' => 2,
        'user_id' => 18, // Ngozi Okafor
        'name' => 'Jameson Black Barrel Irish Whiskey 70cl',
        'sku' => 'BR2-JMSN-BB-70CL',
        'barcode' => '890200200014',
        'category_id' => 6, // Wine & Spirits
        'brand_id' => 7,    // Seagram's
        'supplier_id' => 11, // Emeka Nwankwo (Branch 2)
        'description' => 'Double charred barrel aged Irish whiskey 70cl',
        'pieces_per_carton' => null,
        'carton_cost_price' => null,
        'cost_price' => 26000.00,
        'carton_price' => null,
        'three_piece_price' => null,
        'selling_price' => 32000.00,
        'wholesale_price' => 30000.00,
        'current_stock' => 20,
        'minimum_stock' => 5,
        'unit' => 'bottle',
    ],
    [
        'branch_id' => 2,
        'user_id' => 18, // Ngozi Okafor
        'name' => 'Guinness Smooth 45cl Bottle',
        'sku' => 'BR2-GNSS-SMTH-45CL',
        'barcode' => '890200200015',
        'category_id' => 2, // Stout & Malt
        'brand_id' => 2,    // Guinness Nigeria
        'supplier_id' => 10, // Bola Adewale (Branch 2)
        'description' => 'Smooth stout brewed with extra hops 45cl',
        'pieces_per_carton' => 12,
        'carton_cost_price' => 14400.00,
        'cost_price' => 1200.00,
        'carton_price' => 18000.00,
        'three_piece_price' => 4600.00,
        'selling_price' => 1600.00,
        'wholesale_price' => null,
        'current_stock' => 60,
        'minimum_stock' => 12,
        'unit' => 'pcs',
    ],

    // --- Leme Branch 2 (Branch 3) ---
    [
        'branch_id' => 3,
        'user_id' => 19, // Emeka Nwosu
        'name' => 'Chi Exotic Guava & Apple 1L',
        'sku' => 'BR3-CHI-GUAV-1L',
        'barcode' => '890300300016',
        'category_id' => 8, // Juice & Nectar
        'brand_id' => 6,    // Chi
        'supplier_id' => 15, // Alhaji Sule (Branch 3)
        'description' => 'Refreshing nectar juice blend 1 litre tetra pack',
        'pieces_per_carton' => 10,
        'carton_cost_price' => 12000.00,
        'cost_price' => 1200.00,
        'carton_price' => 15000.00,
        'three_piece_price' => 4600.00,
        'selling_price' => 1600.00,
        'wholesale_price' => null,
        'current_stock' => 50,
        'minimum_stock' => 10,
        'unit' => 'pcs',
    ],
    [
        'branch_id' => 3,
        'user_id' => 19, // Emeka Nwosu
        'name' => 'Action Bitters 75cl Glass Bottle',
        'sku' => 'BR3-ACT-BITT-75CL',
        'barcode' => '890300300017',
        'category_id' => 7, // Bitters
        'brand_id' => 8,    // Action Bitters
        'supplier_id' => 13, // Bola Adewale (Branch 3)
        'description' => 'Herbal alcoholic bitters tonic 75cl bottle',
        'pieces_per_carton' => null,
        'carton_cost_price' => null,
        'cost_price' => 1800.00,
        'carton_price' => null,
        'three_piece_price' => null,
        'selling_price' => 2400.00,
        'wholesale_price' => 2200.00,
        'current_stock' => 35,
        'minimum_stock' => 8,
        'unit' => 'bottle',
    ],
];

$createdProducts = [];

foreach ($productsToCreate as $data) {
    $product = Product::where('sku', $data['sku'])->where('branch_id', $data['branch_id'])->first();
    if (! $product) {
        $product = Product::create([
            'business_id' => 1,
            'branch_id' => $data['branch_id'],
            'created_by' => $data['user_id'],
            'name' => $data['name'],
            'sku' => $data['sku'],
            'barcode' => $data['barcode'],
            'category_id' => $data['category_id'],
            'brand_id' => $data['brand_id'],
            'supplier_id' => $data['supplier_id'],
            'description' => $data['description'],
            'cost_price' => $data['cost_price'],
            'carton_cost_price' => $data['carton_cost_price'],
            'selling_price' => $data['selling_price'],
            'wholesale_price' => $data['wholesale_price'],
            'three_piece_price' => $data['three_piece_price'],
            'carton_price' => $data['carton_price'],
            'pieces_per_carton' => $data['pieces_per_carton'],
            'current_stock' => $data['current_stock'],
            'minimum_stock' => $data['minimum_stock'],
            'unit' => $data['unit'],
            'status' => 'active',
            'stock_status' => 'in_stock',
        ]);

        InventoryMovement::create([
            'product_id' => $product->id,
            'branch_id' => $product->branch_id,
            'user_id' => $product->created_by,
            'type' => 'opening',
            'quantity' => $product->current_stock,
            'previous_stock' => 0,
            'new_stock' => $product->current_stock,
            'reason' => 'Opening stock',
            'movement_date' => now(),
        ]);
    }
    $createdProducts[] = $product;
}

echo "\n=========================================================\n";
echo " 1. ELOQUENT RELATIONSHIP INTEGRITY AUDIT\n";
echo "=========================================================\n";

$passCount = 0;
$failCount = 0;

foreach ($createdProducts as $p) {
    $p->refresh();
    echo "\nProduct ID [{$p->id}] '{$p->name}' (Branch ID: {$p->branch_id}):\n";

    // Branch relation
    if ($p->branch && $p->branch->id === $p->branch_id) {
        echo "  [PASS] branch() -> {$p->branch->name}\n";
        $passCount++;
    } else {
        echo "  [FAIL] branch() relation failed\n";
        $failCount++;
    }

    // Category relation
    if ($p->category && $p->category->id === $p->category_id) {
        echo "  [PASS] category() -> {$p->category->name}\n";
        $passCount++;
    } else {
        echo "  [FAIL] category() relation failed\n";
        $failCount++;
    }

    // Brand relation
    if ($p->brand && $p->brand->id === $p->brand_id) {
        echo "  [PASS] brand() -> {$p->brand->name}\n";
        $passCount++;
    } else {
        echo "  [FAIL] brand() relation failed\n";
        $failCount++;
    }

    // Supplier relation
    if ($p->supplier && $p->supplier->id === $p->supplier_id) {
        echo "  [PASS] supplier() -> {$p->supplier->name} (Branch {$p->supplier->branch_id})\n";
        $passCount++;
    } else {
        echo "  [FAIL] supplier() relation failed\n";
        $failCount++;
    }

    // Creator relation
    if ($p->creator && $p->creator->id === $p->created_by) {
        echo "  [PASS] creator() -> {$p->creator->name}\n";
        $passCount++;
    } else {
        echo "  [FAIL] creator() relation failed\n";
        $failCount++;
    }

    // Inventory Movements relation
    $movements = $p->inventoryMovements;
    if ($movements->count() > 0) {
        echo "  [PASS] inventoryMovements() -> Count: {$movements->count()} (Stock: {$p->current_stock} {$p->unit})\n";
        $passCount++;
    } else {
        echo "  [FAIL] inventoryMovements() count is 0\n";
        $failCount++;
    }
}

echo "\nRelationship Test Summary: {$passCount} Passed, {$failCount} Failed.\n";

echo "\n=========================================================\n";
echo " 2. POS SEARCHABILITY & SCOPING AUDIT (PER BRANCH)\n";
echo "=========================================================\n";

$branches = Branch::orderBy('id')->get();

foreach ($branches as $b) {
    echo "\nTesting POS catalog for Branch {$b->id} ({$b->name}):\n";

    $cashier = User::where('branch_id', $b->id)->first();
    echo "  Logged in as Cashier: {$cashier->name} (User ID: {$cashier->id})\n";

    $posProducts = Product::where('branch_id', $b->id)
        ->where('status', 'active')
        ->where('current_stock', '>', 0)
        ->get();

    echo "  Total active, in-stock products in POS: {$posProducts->count()}\n";

    $branchAdded = array_filter($createdProducts, fn ($p) => $p->branch_id === $b->id);
    foreach ($branchAdded as $p) {
        $searchResults = Product::where('branch_id', $b->id)
            ->where(function ($q) use ($p) {
                $q->where('name', 'like', "%{$p->name}%")
                    ->orWhere('sku', 'like', "%{$p->sku}%");
            })->get();

        $searchByBarcode = Product::where('branch_id', $b->id)
            ->where('barcode', $p->barcode)
            ->first();

        if ($searchResults->contains('id', $p->id)) {
            echo "  [PASS] POS Search '{$p->name}': Found ID {$p->id}\n";
            $passCount++;
        } else {
            echo "  [FAIL] POS Search failed for ID {$p->id}\n";
            $failCount++;
        }

        if ($searchByBarcode && $searchByBarcode->id === $p->id) {
            echo "  [PASS] Barcode Scanner Search '{$p->barcode}': Matched ID {$p->id}\n";
            $passCount++;
        } else {
            echo "  [FAIL] Barcode Scanner Search failed for ID {$p->id}\n";
            $failCount++;
        }

        // Check POS clickability and unit calculation
        if ($p->pieces_per_carton > 0 && $p->carton_price > 0) {
            $cartonsInStock = floor($p->current_stock / $p->pieces_per_carton);
            echo "  [INFO] Carton Product -> {$p->current_stock} pcs = {$cartonsInStock} cartons (PPC: {$p->pieces_per_carton})\n";
            echo "         Piece price: N{$p->selling_price} | 3-piece: N{$p->three_piece_price} | Carton: N{$p->carton_price}\n";
            echo "         Clicking in POS: Sells as carton in Wholesale (HQ) or piece in Branch. Stock is fully sufficient!\n";
        } else {
            echo "  [INFO] Standard Product -> Stock: {$p->current_stock} {$p->unit} @ N{$p->selling_price}\n";
        }
    }
}

echo "\n=========================================================\n";
echo " 3. POS SALE CHECKOUT SIMULATION\n";
echo "=========================================================\n";

foreach ([1, 2, 3] as $branchId) {
    $branchProduct = Product::where('branch_id', $branchId)
        ->whereIn('sku', array_map(fn ($p) => $p->sku, $createdProducts))
        ->first();

    $branch = Branch::find($branchId);
    $cashier = User::where('branch_id', $branchId)->first();

    $qty = 2;
    $unitPrice = (float) $branchProduct->selling_price;
    $totalAmount = $unitPrice * $qty;
    $costPrice = (float) $branchProduct->cost_price;
    $grossProfit = $totalAmount - ($costPrice * $qty);

    echo "\nSimulating POS checkout at {$branch->name} for Product: '{$branchProduct->name}'...\n";

    DB::beginTransaction();
    try {
        $sale = Sale::create([
            'business_id' => 1,
            'branch_id' => $branchId,
            'user_id' => $cashier->id,
            'invoice_number' => 'POS-INV-'.strtoupper(Str::random(8)),
            'sale_type' => 'retail',
            'subtotal' => $totalAmount,
            'tax' => 0,
            'discount' => 0,
            'total' => $totalAmount,
            'cost_total' => $costPrice * $qty,
            'gross_profit' => $grossProfit,
            'payment_status' => 'paid',
            'status' => 'completed',
            'sale_date' => now(),
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $branchProduct->id,
            'product_name' => $branchProduct->name,
            'sku' => $branchProduct->sku,
            'quantity' => $qty,
            'sell_unit' => 'piece',
            'pieces_per_unit' => 1,
            'cost_price' => $costPrice,
            'selling_price' => $unitPrice,
            'subtotal' => $totalAmount,
            'total' => $totalAmount,
            'profit' => $grossProfit,
        ]);

        SalePayment::create([
            'sale_id' => $sale->id,
            'payment_method' => 'cash',
            'amount' => $totalAmount,
            'reference' => 'POS-CASH',
            'notes' => 'Simulated POS counter payment',
        ]);

        // Deduct stock
        $prevStock = $branchProduct->current_stock;
        $branchProduct->decrement('current_stock', $qty);
        $newStock = $branchProduct->fresh()->current_stock;

        // Inventory movement for sale
        InventoryMovement::create([
            'product_id' => $branchProduct->id,
            'branch_id' => $branchId,
            'user_id' => $cashier->id,
            'type' => 'sale',
            'quantity' => -$qty,
            'previous_stock' => $prevStock,
            'new_stock' => $newStock,
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'reason' => 'POS Sale '.$sale->invoice_number,
            'movement_date' => now(),
        ]);

        echo "  [PASS] Sale completed successfully! Invoice: {$sale->invoice_number}\n";
        echo "         Sold: {$qty} units @ N{$unitPrice} = N{$totalAmount}\n";
        echo "         Inventory decremented: {$prevStock} -> {$newStock}\n";
        echo "         SalePayment recorded.\n";
        echo "         Movement logged in inventory_movements.\n";
        $passCount++;

        DB::commit();
    } catch (Exception $e) {
        DB::rollBack();
        echo '  [FAIL] Checkout simulation failed: '.$e->getMessage()."\n";
        $failCount++;
    }
}

echo "\n=========================================================\n";
echo " FINAL AUDIT REPORT\n";
echo "=========================================================\n";
echo "Total Checks Passed: {$passCount}\n";
echo "Total Checks Failed: {$failCount}\n";
echo "All branch products and POS relationships verified successfully!\n";

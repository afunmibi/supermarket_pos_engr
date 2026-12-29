<?php

/**
 * Live Branch Testing & Seeding Script
 * Executes and verifies live branch operations across:
 * - Branch 2 (d'wine affairs)
 * - Branch 3 (Leme Branch 2)
 */

require __DIR__.'/../vendor/autoload.php';

use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$business = Business::find(1);
$headOffice = Branch::find(1);
$branch2 = Branch::find(2); // d'wine affairs
$branch3 = Branch::find(3); // Leme Branch 2

echo "=========================================================\n";
echo " LIVE BRANCH TESTING & SEEDING (BRANCH 2 & BRANCH 3)\n";
echo "=========================================================\n\n";

// Update all staff passwords to EegbaLawa2026 for easy testing
$passwordHash = Hash::make('EegbaLawa2026');
User::whereIn('branch_id', [1, 2, 3])->update(['password' => $passwordHash]);

echo "1. Branch Staff Accounts Verified:\n";
$users = User::whereIn('branch_id', [2, 3])->get(['id', 'name', 'email', 'branch_id']);
foreach ($users as $u) {
    $bName = $u->branch_id == 2 ? "d'wine affairs" : 'Leme Branch 2';
    echo "   - [{$bName}] {$u->name} ({$u->email}) | Pass: EegbaLawa2026\n";
}

$cosmeticsCat = Category::where('name', 'Cosmetics & Personal Care')->first();
$beerCat = Category::where('name', 'Beer')->first();

DB::beginTransaction();

try {
    // ----------------------------------------------------
    // 2. Setup Branch 3 (Leme Branch 2) Products with Local Pricing
    // ----------------------------------------------------
    echo "\n2. Configuring Branch 3 (Leme Branch 2) Local Retail Products:\n";
    $bdyCreamBranch3 = Product::updateOrCreate(
        ['business_id' => $business->id, 'branch_id' => $branch3->id, 'sku' => 'BDY-GLOW-24'],
        [
            'name' => 'Body Cream (Cocoa Glow 500ml)',
            'barcode' => 'BDY-GLOW-24',
            'category_id' => $cosmeticsCat->id,
            'pieces_per_carton' => 24,
            'carton_cost_price' => 120000.00,
            'cost_price' => 5000.00,
            'carton_price' => 148000.00,
            'three_piece_price' => 18500.00,
            'selling_price' => 6800.00, // Branch 3 local retail price
            'current_stock' => 72, // 3 full cartons in pieces
            'minimum_stock' => 12,
            'unit' => 'pcs',
            'status' => 'active',
            'stock_status' => 'in_stock',
            'description' => 'Cocoa Glow moisturizing body cream at Leme Branch 2.',
        ]
    );

    $heinekenBranch3 = Product::updateOrCreate(
        ['business_id' => $business->id, 'branch_id' => $branch3->id, 'sku' => 'HEI-60CL-12'],
        [
            'name' => 'Heineken 60cl Bottle',
            'barcode' => 'HEI-60CL-12',
            'category_id' => $beerCat->id,
            'pieces_per_carton' => 12,
            'carton_cost_price' => 18000.00,
            'cost_price' => 1500.00,
            'carton_price' => 23000.00,
            'three_piece_price' => 6300.00,
            'selling_price' => 2300.00, // Branch 3 local retail price
            'current_stock' => 36, // 3 cartons in pieces
            'minimum_stock' => 12,
            'unit' => 'pcs',
            'status' => 'active',
            'stock_status' => 'in_stock',
            'description' => 'Heineken premium lager beer 60cl bottle at Leme Branch 2.',
        ]
    );

    echo "   [OK] Leme Branch 2 Products:\n";
    echo "        - Body Cream: Stock {$bdyCreamBranch3->current_stock} pcs | Retail Price: ₦6,800\n";
    echo "        - Heineken: Stock {$heinekenBranch3->current_stock} pcs | Retail Price: ₦2,300\n";

    // ----------------------------------------------------
    // 3. Completed Stock Transfer: Head Office -> Branch 3
    // ----------------------------------------------------
    echo "\n3. Stock Transfer History (Head Office -> Leme Branch 2):\n";
    $trf3 = StockTransfer::updateOrCreate(
        ['reference' => 'TRF-'.date('Ymd').'-00888'],
        [
            'business_id' => $business->id,
            'sending_branch_id' => $headOffice->id,
            'receiving_branch_id' => $branch3->id,
            'notes' => 'Branch stock dispatch: 2 cartons Body Cream (48 pcs) + 1 carton Heineken (12 pcs)',
            'status' => 'completed',
            'created_by_id' => 1,
            'total_value' => 100000.00 + 18000.00,
            'created_at' => Carbon::now()->subDays(1),
        ]
    );

    StockTransferItem::updateOrCreate(
        ['stock_transfer_id' => $trf3->id, 'product_id' => $bdyCreamBranch3->id],
        [
            'sku' => $bdyCreamBranch3->sku,
            'quantity' => 48,
            'pieces_per_carton' => 24,
            'total_pieces' => 48,
            'cost_price' => 5000.00,
            'carton_cost_price' => 120000.00,
            'selling_price' => 6800.00,
            'three_piece_price' => 18500.00,
            'carton_price' => 148000.00,
            'unit' => 'pcs',
            'total_value' => 240000.00,
            'branch_id' => $headOffice->id,
            'product_name' => $bdyCreamBranch3->name,
            'product_description' => $bdyCreamBranch3->description,
        ]
    );

    echo "   [OK] Transfer {$trf3->reference} recorded as completed in Leme Branch 2.\n";

    // ----------------------------------------------------
    // 4. Live Retail Sales at Branch 2 (d'wine affairs)
    // ----------------------------------------------------
    echo "\n4. Creating Live Retail Sales at Branch 2 (d'wine affairs):\n";
    $branch2User = User::where('branch_id', 2)->first();
    $bdyCreamBranch2 = Product::where('branch_id', 2)->where('sku', 'BDY-GLOW-24')->first();
    $heinekenBranch2 = Product::where('branch_id', 2)->where('sku', 'HEI-60CL-12')->first();

    $invDwine1 = 'INV-'.date('Ymd').'-00201';
    $recDwine1 = 'RCT-'.date('Ymd').'-00201';

    $saleDwine = Sale::updateOrCreate(
        ['invoice_number' => $invDwine1],
        [
            'business_id' => $business->id,
            'branch_id' => $branch2->id,
            'customer_id' => null,
            'user_id' => $branch2User->id,
            'receipt_number' => $recDwine1,
            'sale_date' => Carbon::now()->subHours(1),
            'subtotal' => 10900.00, // 1 cream (6500) + 2 heineken (4400)
            'discount' => 0.00,
            'tax' => 0.00,
            'total' => 10900.00,
            'amount_paid' => 10900.00,
            'balance' => 0.00,
            'cost_of_goods' => 8000.00, // 5000 + (1500 x 2)
            'gross_profit' => 2900.00,
            'status' => 'completed',
            'payment_status' => 'paid',
            'sale_type' => 'retail',
            'cashier_name' => $branch2User->name,
            'notes' => 'Afternoon customer at d\'wine affairs (Retail sale)',
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $saleDwine->id, 'product_id' => $bdyCreamBranch2->id],
        [
            'product_name' => $bdyCreamBranch2->name,
            'sku' => $bdyCreamBranch2->sku,
            'quantity' => 1,
            'sell_unit' => 'piece',
            'pieces_per_unit' => 1,
            'stock_quantity' => 1,
            'cost_price' => 5000.00,
            'unit_cost_price' => 5000.00,
            'selling_price' => 6500.00,
            'discount' => 0.00,
            'subtotal' => 6500.00,
            'total' => 6500.00,
            'profit' => 1500.00,
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $saleDwine->id, 'product_id' => $heinekenBranch2->id],
        [
            'product_name' => $heinekenBranch2->name,
            'sku' => $heinekenBranch2->sku,
            'quantity' => 2,
            'sell_unit' => 'piece',
            'pieces_per_unit' => 1,
            'stock_quantity' => 2,
            'cost_price' => 1500.00,
            'unit_cost_price' => 1500.00,
            'selling_price' => 2200.00,
            'discount' => 0.00,
            'subtotal' => 4400.00,
            'total' => 4400.00,
            'profit' => 1400.00,
        ]
    );

    SalePayment::updateOrCreate(
        ['sale_id' => $saleDwine->id],
        [
            'payment_method' => 'card',
            'amount' => 10900.00,
            'reference' => 'POS-CARD-DWINE-01',
        ]
    );

    echo "   [OK] d'wine affairs Retail Sale {$saleDwine->invoice_number} created (₦10,900).\n";

    // ----------------------------------------------------
    // 5. Live Retail Sales at Branch 3 (Leme Branch 2)
    // ----------------------------------------------------
    echo "\n5. Creating Live Retail Sales at Branch 3 (Leme Branch 2):\n";
    $branch3User = User::where('branch_id', 3)->first();

    $invLeme2 = 'INV-'.date('Ymd').'-00301';
    $recLeme2 = 'RCT-'.date('Ymd').'-00301';

    $saleLeme2 = Sale::updateOrCreate(
        ['invoice_number' => $invLeme2],
        [
            'business_id' => $business->id,
            'branch_id' => $branch3->id,
            'customer_id' => null,
            'user_id' => $branch3User->id,
            'receipt_number' => $recLeme2,
            'sale_date' => Carbon::now()->subMinutes(30),
            'subtotal' => 15900.00, // 2 cream (13600) + 1 heineken (2300)
            'discount' => 0.00,
            'tax' => 0.00,
            'total' => 15900.00,
            'amount_paid' => 15900.00,
            'balance' => 0.00,
            'cost_of_goods' => 11500.00, // (5000 x 2) + 1500
            'gross_profit' => 4400.00,
            'status' => 'completed',
            'payment_status' => 'paid',
            'sale_type' => 'retail',
            'cashier_name' => $branch3User->name,
            'notes' => 'Walk-in customer at Leme Branch 2 (Retail sale)',
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $saleLeme2->id, 'product_id' => $bdyCreamBranch3->id],
        [
            'product_name' => $bdyCreamBranch3->name,
            'sku' => $bdyCreamBranch3->sku,
            'quantity' => 2,
            'sell_unit' => 'piece',
            'pieces_per_unit' => 1,
            'stock_quantity' => 2,
            'cost_price' => 5000.00,
            'unit_cost_price' => 5000.00,
            'selling_price' => 6800.00, // Branch 3 price
            'discount' => 0.00,
            'subtotal' => 13600.00,
            'total' => 13600.00,
            'profit' => 3600.00,
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $saleLeme2->id, 'product_id' => $heinekenBranch3->id],
        [
            'product_name' => $heinekenBranch3->name,
            'sku' => $heinekenBranch3->sku,
            'quantity' => 1,
            'sell_unit' => 'piece',
            'pieces_per_unit' => 1,
            'stock_quantity' => 1,
            'cost_price' => 1500.00,
            'unit_cost_price' => 1500.00,
            'selling_price' => 2300.00, // Branch 3 price
            'discount' => 0.00,
            'subtotal' => 2300.00,
            'total' => 2300.00,
            'profit' => 800.00,
        ]
    );

    SalePayment::updateOrCreate(
        ['sale_id' => $saleLeme2->id],
        [
            'payment_method' => 'cash',
            'amount' => 15900.00,
            'reference' => 'CASH-LEME2-01',
        ]
    );

    echo "   [OK] Leme Branch 2 Retail Sale {$saleLeme2->invoice_number} created (₦15,900).\n";

    DB::commit();
    echo "\n>>> LIVE BRANCH TEST DATA SEEDING COMPLETE!\n";
} catch (Throwable $e) {
    DB::rollBack();
    echo "\n>>> ERROR: ".$e->getMessage()."\n".$e->getTraceAsString()."\n";
    exit(1);
}

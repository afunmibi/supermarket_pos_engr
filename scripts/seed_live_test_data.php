<?php

/**
 * Seed Live Test Data for T-O Glamour Multi-Dynamic Company
 * Sets up carton products at Head Office, branch products at d'wine affairs,
 * sample sales across all 3 modes, and a pending transfer ready to receive in browser.
 */

require __DIR__.'/../vendor/autoload.php';

use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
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
$headOffice = Branch::where('id', 1)->first();
$dwineAffairs = Branch::where('id', 2)->first();

if (! $business || ! $headOffice || ! $dwineAffairs) {
    echo "Fatal: Business or Branches not found.\n";
    exit(1);
}

// Ensure passwords for QA users
$admin = User::where('email', 'admin@toglamourmultidynamiccompany.com')->first();
$branchManager = User::where('branch_id', 2)->first();
$mainCashier = User::where('email', 'qa.cashier.main@toglamour.test')->first();
$branchCashier = User::where('email', 'qa.cashier.leme1@toglamour.test')->first();

if ($admin) {
    $admin->update(['password' => Hash::make('EegbaLawa2026')]);
}
if ($branchManager) {
    $branchManager->update(['password' => Hash::make('EegbaLawa2026')]);
}
if ($mainCashier) {
    $mainCashier->update(['password' => Hash::make('EegbaLawa2026')]);
}
if ($branchCashier) {
    $branchCashier->update(['password' => Hash::make('EegbaLawa2026')]);
}

echo "== Seeding Live Test Data ==\n";

DB::beginTransaction();

try {
    // 1. Ensure Category
    $cosmeticsCat = Category::firstOrCreate(
        ['business_id' => $business->id, 'name' => 'Cosmetics & Personal Care'],
        ['description' => 'Body creams, lotions and beauty care products']
    );

    $beerCat = Category::firstOrCreate(
        ['business_id' => $business->id, 'name' => 'Beer'],
        ['description' => 'Bottled and canned beers']
    );

    // 2. Head Office Products
    // Product A: Body Cream (Cocoa Glow 500ml)
    $bdyCreamHo = Product::updateOrCreate(
        ['business_id' => $business->id, 'branch_id' => $headOffice->id, 'sku' => 'BDY-GLOW-24'],
        [
            'name' => 'Body Cream (Cocoa Glow 500ml)',
            'barcode' => 'BDY-GLOW-24',
            'category_id' => $cosmeticsCat->id,
            'pieces_per_carton' => 24,
            'carton_cost_price' => 120000.00,
            'cost_price' => 5000.00, // 120,000 / 24
            'carton_price' => 144000.00,
            'three_piece_price' => 18000.00,
            'selling_price' => 6500.00,
            'current_stock' => 240, // 10 cartons
            'minimum_stock' => 24,
            'unit' => 'pcs',
            'status' => 'active',
            'stock_status' => 'in_stock',
            'description' => 'Premium Cocoa Glow moisturizing body cream, packed 24 pieces per carton.',
        ]
    );

    // Product B: Heineken 60cl Bottle
    $heinekenHo = Product::updateOrCreate(
        ['business_id' => $business->id, 'branch_id' => $headOffice->id, 'sku' => 'HEI-60CL-12'],
        [
            'name' => 'Heineken 60cl Bottle',
            'barcode' => 'HEI-60CL-12',
            'category_id' => $beerCat->id,
            'pieces_per_carton' => 12,
            'carton_cost_price' => 18000.00,
            'cost_price' => 1500.00, // 18,000 / 12
            'carton_price' => 22000.00,
            'three_piece_price' => 6000.00,
            'selling_price' => 2200.00,
            'current_stock' => 120, // 10 cartons
            'minimum_stock' => 12,
            'unit' => 'pcs',
            'status' => 'active',
            'stock_status' => 'in_stock',
            'description' => 'Heineken premium lager beer 60cl bottle, 12 bottles per crate/carton.',
        ]
    );

    echo "  [OK] Head Office carton products configured:\n";
    echo "       - {$bdyCreamHo->name}: Stock {$bdyCreamHo->current_stock} pcs (Carton: ₦144,000 | 3-Pcs: ₦18,000 | 1-Pc: ₦6,500)\n";
    echo "       - {$heinekenHo->name}: Stock {$heinekenHo->current_stock} pcs (Carton: ₦22,000 | 3-Pcs: ₦6,000 | 1-Pc: ₦2,200)\n";

    // 3. Branch Products at d'wine affairs
    $bdyCreamBranch = Product::updateOrCreate(
        ['business_id' => $business->id, 'branch_id' => $dwineAffairs->id, 'sku' => 'BDY-GLOW-24'],
        [
            'name' => 'Body Cream (Cocoa Glow 500ml)',
            'barcode' => 'BDY-GLOW-24',
            'category_id' => $cosmeticsCat->id,
            'pieces_per_carton' => 24,
            'carton_cost_price' => 120000.00,
            'cost_price' => 5000.00,
            'carton_price' => 144000.00,
            'three_piece_price' => 18000.00,
            'selling_price' => 6500.00,
            'current_stock' => 48, // 2 cartons in pieces
            'minimum_stock' => 12,
            'unit' => 'pcs',
            'status' => 'active',
            'stock_status' => 'in_stock',
            'description' => 'Cocoa Glow moisturizing body cream at d\'wine affairs.',
        ]
    );

    $heinekenBranch = Product::updateOrCreate(
        ['business_id' => $business->id, 'branch_id' => $dwineAffairs->id, 'sku' => 'HEI-60CL-12'],
        [
            'name' => 'Heineken 60cl Bottle',
            'barcode' => 'HEI-60CL-12',
            'category_id' => $beerCat->id,
            'pieces_per_carton' => 12,
            'carton_cost_price' => 18000.00,
            'cost_price' => 1500.00,
            'carton_price' => 22000.00,
            'three_piece_price' => 6000.00,
            'selling_price' => 2200.00,
            'current_stock' => 24, // 2 cartons in pieces
            'minimum_stock' => 12,
            'unit' => 'pcs',
            'status' => 'active',
            'stock_status' => 'in_stock',
            'description' => 'Heineken premium lager beer 60cl bottle at d\'wine affairs.',
        ]
    );

    echo "  [OK] d'wine affairs retail products configured:\n";
    echo "       - {$bdyCreamBranch->name}: Stock {$bdyCreamBranch->current_stock} pcs (Retail: ₦6,500)\n";
    echo "       - {$heinekenBranch->name}: Stock {$heinekenBranch->current_stock} pcs (Retail: ₦2,200)\n";

    // 4. Sample Sale 1: Head Office Wholesale Sale
    $customerHotel = Customer::firstOrCreate(
        ['business_id' => $business->id, 'phone' => '+234 809 876 5432'],
        ['name' => 'Chief Emeka Hotels']
    );

    $invNo1 = 'INV-'.date('Ymd').'-00901';
    $recNo1 = 'RCT-'.date('Ymd').'-00901';

    $sale1 = Sale::updateOrCreate(
        ['invoice_number' => $invNo1],
        [
            'business_id' => $business->id,
            'branch_id' => $headOffice->id,
            'customer_id' => $customerHotel->id,
            'user_id' => $admin->id,
            'receipt_number' => $recNo1,
            'sale_date' => Carbon::now()->subHours(3),
            'subtotal' => 288000.00,
            'discount' => 0.00,
            'tax' => 0.00,
            'total' => 288000.00,
            'amount_paid' => 288000.00,
            'balance' => 0.00,
            'cost_of_goods' => 240000.00,
            'gross_profit' => 48000.00,
            'status' => 'completed',
            'payment_status' => 'paid',
            'sale_type' => 'wholesale',
            'cashier_name' => $admin->name,
            'notes' => 'Wholesale order for Chief Emeka Hotels (2 full cartons)',
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $sale1->id, 'product_id' => $bdyCreamHo->id],
        [
            'product_name' => $bdyCreamHo->name,
            'sku' => $bdyCreamHo->sku,
            'quantity' => 2,
            'sell_unit' => 'carton',
            'pieces_per_unit' => 24,
            'stock_quantity' => 48,
            'cost_price' => 5000.00,
            'unit_cost_price' => 120000.00,
            'selling_price' => 144000.00,
            'discount' => 0.00,
            'subtotal' => 288000.00,
            'total' => 288000.00,
            'profit' => 48000.00,
        ]
    );

    SalePayment::updateOrCreate(
        ['sale_id' => $sale1->id],
        [
            'payment_method' => 'bank_transfer',
            'amount' => 288000.00,
            'reference' => 'TXN-WHOLESALE-DEMO-01',
        ]
    );

    // 5. Sample Sale 2: Head Office Semi-Wholesale Sale
    $customerSpot = Customer::firstOrCreate(
        ['business_id' => $business->id, 'phone' => '+234 807 654 3210'],
        ['name' => 'Mama Nkechi Cool Spot']
    );

    $invNo2 = 'INV-'.date('Ymd').'-00902';
    $recNo2 = 'RCT-'.date('Ymd').'-00902';

    $sale2 = Sale::updateOrCreate(
        ['invoice_number' => $invNo2],
        [
            'business_id' => $business->id,
            'branch_id' => $headOffice->id,
            'customer_id' => $customerSpot->id,
            'user_id' => $admin->id,
            'receipt_number' => $recNo2,
            'sale_date' => Carbon::now()->subHours(2),
            'subtotal' => 42000.00,
            'discount' => 0.00,
            'tax' => 0.00,
            'total' => 42000.00,
            'amount_paid' => 42000.00,
            'balance' => 0.00,
            'cost_of_goods' => 34500.00,
            'gross_profit' => 7500.00,
            'status' => 'completed',
            'payment_status' => 'paid',
            'sale_type' => 'semi_wholesale',
            'cashier_name' => $admin->name,
            'notes' => 'Semi-wholesale 3-piece bundles order',
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $sale2->id, 'product_id' => $bdyCreamHo->id],
        [
            'product_name' => $bdyCreamHo->name,
            'sku' => $bdyCreamHo->sku,
            'quantity' => 2,
            'sell_unit' => 'three_piece',
            'pieces_per_unit' => 3,
            'stock_quantity' => 6,
            'cost_price' => 5000.00,
            'unit_cost_price' => 15000.00,
            'selling_price' => 18000.00,
            'discount' => 0.00,
            'subtotal' => 36000.00,
            'total' => 36000.00,
            'profit' => 6000.00,
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $sale2->id, 'product_id' => $heinekenHo->id],
        [
            'product_name' => $heinekenHo->name,
            'sku' => $heinekenHo->sku,
            'quantity' => 1,
            'sell_unit' => 'three_piece',
            'pieces_per_unit' => 3,
            'stock_quantity' => 3,
            'cost_price' => 1500.00,
            'unit_cost_price' => 4500.00,
            'selling_price' => 6000.00,
            'discount' => 0.00,
            'subtotal' => 6000.00,
            'total' => 6000.00,
            'profit' => 1500.00,
        ]
    );

    SalePayment::updateOrCreate(
        ['sale_id' => $sale2->id],
        [
            'payment_method' => 'moniepoint',
            'amount' => 42000.00,
            'reference' => 'TXN-SEMI-DEMO-02',
        ]
    );

    // 6. Sample Sale 3: Head Office Retail Sale
    $invNo3 = 'INV-'.date('Ymd').'-00903';
    $recNo3 = 'RCT-'.date('Ymd').'-00903';

    $sale3 = Sale::updateOrCreate(
        ['invoice_number' => $invNo3],
        [
            'business_id' => $business->id,
            'branch_id' => $headOffice->id,
            'customer_id' => null,
            'user_id' => $admin->id,
            'receipt_number' => $recNo3,
            'sale_date' => Carbon::now()->subMinutes(45),
            'subtotal' => 13000.00,
            'discount' => 0.00,
            'tax' => 0.00,
            'total' => 13000.00,
            'amount_paid' => 13000.00,
            'balance' => 0.00,
            'cost_of_goods' => 10000.00,
            'gross_profit' => 3000.00,
            'status' => 'completed',
            'payment_status' => 'paid',
            'sale_type' => 'retail',
            'cashier_name' => $admin->name,
            'notes' => 'Walk-in retail customer (2 single pieces)',
        ]
    );

    SaleItem::updateOrCreate(
        ['sale_id' => $sale3->id, 'product_id' => $bdyCreamHo->id],
        [
            'product_name' => $bdyCreamHo->name,
            'sku' => $bdyCreamHo->sku,
            'quantity' => 2,
            'sell_unit' => 'piece',
            'pieces_per_unit' => 1,
            'stock_quantity' => 2,
            'cost_price' => 5000.00,
            'unit_cost_price' => 5000.00,
            'selling_price' => 6500.00,
            'discount' => 0.00,
            'subtotal' => 13000.00,
            'total' => 13000.00,
            'profit' => 3000.00,
        ]
    );

    SalePayment::updateOrCreate(
        ['sale_id' => $sale3->id],
        [
            'payment_method' => 'cash',
            'amount' => 13000.00,
            'reference' => 'TXN-RETAIL-DEMO-03',
        ]
    );

    echo "  [OK] Head Office historical sales created:\n";
    echo "       - Wholesale: {$sale1->invoice_number} (₦288,000 for 2 full cartons)\n";
    echo "       - Semi-wholesale: {$sale2->invoice_number} (₦42,000 for 3-piece packs)\n";
    echo "       - Retail: {$sale3->invoice_number} (₦13,000 for 2 pieces)\n";

    // 7. Live Pending Stock Transfer from Head Office to d'wine affairs
    $transferRef = 'TRF-'.date('Ymd').'-00777';
    $transfer = StockTransfer::updateOrCreate(
        ['reference' => $transferRef],
        [
            'business_id' => $business->id,
            'sending_branch_id' => $headOffice->id,
            'receiving_branch_id' => $dwineAffairs->id,
            'notes' => 'Stock replenishment transfer: 1 carton Body Cream + 2 cartons Heineken',
            'status' => 'pending_receiver',
            'created_by_id' => $admin->id,
            'total_value' => 120000.00 + 36000.00,
            'created_at' => Carbon::now()->subMinutes(20),
        ]
    );

    StockTransferItem::updateOrCreate(
        ['stock_transfer_id' => $transfer->id, 'product_id' => $bdyCreamHo->id],
        [
            'sku' => $bdyCreamHo->sku,
            'quantity' => 24, // 1 carton = 24 pieces
            'pieces_per_carton' => 24,
            'total_pieces' => 24,
            'cost_price' => 5000.00,
            'carton_cost_price' => 120000.00,
            'selling_price' => 6500.00,
            'three_piece_price' => 18000.00,
            'carton_price' => 144000.00,
            'unit' => 'pcs',
            'total_value' => 120000.00,
            'branch_id' => $headOffice->id,
            'product_name' => $bdyCreamHo->name,
            'product_description' => $bdyCreamHo->description,
        ]
    );

    StockTransferItem::updateOrCreate(
        ['stock_transfer_id' => $transfer->id, 'product_id' => $heinekenHo->id],
        [
            'sku' => $heinekenHo->sku,
            'quantity' => 24, // 2 cartons = 24 pieces
            'pieces_per_carton' => 12,
            'total_pieces' => 24,
            'cost_price' => 1500.00,
            'carton_cost_price' => 18000.00,
            'selling_price' => 2200.00,
            'three_piece_price' => 6000.00,
            'carton_price' => 22000.00,
            'unit' => 'pcs',
            'total_value' => 36000.00,
            'branch_id' => $headOffice->id,
            'product_name' => $heinekenHo->name,
            'product_description' => $heinekenHo->description,
        ]
    );

    echo "  [OK] Pending Stock Transfer created:\n";
    echo "       - Reference: {$transfer->reference} (Head Office -> d'wine affairs)\n";
    echo "       - Status: pending_receiver (Ready to confirm receipt in browser!)\n";

    DB::commit();
    echo "\n>>> LIVE TEST DATA READY!\n";
} catch (Throwable $e) {
    DB::rollBack();
    echo "\n>>> ERROR: ".$e->getMessage()."\n".$e->getTraceAsString()."\n";
    exit(1);
}

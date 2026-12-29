<?php

/**
 * Validate all Eloquent Model Relationships in the application.
 */

require __DIR__.'/../vendor/autoload.php';

use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Supplier;
use Illuminate\Contracts\Console\Kernel;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$passed = 0;
$failed = 0;

function relCheck(string $modelName, string $relationship, callable $fn): void
{
    global $passed, $failed;
    try {
        $result = $fn();
        $passed++;
        echo "  [PASS] {$modelName}::{$relationship}() -> {$result}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  [FAIL] {$modelName}::{$relationship}() -> ERROR: ".$e->getMessage()."\n";
    }
}

echo "=========================================================\n";
echo " ELOQUENT RELATIONSHIP INTEGRITY AUDIT\n";
echo "=========================================================\n\n";

echo "1. Product Relationships:\n";
relCheck('Product', 'branch', fn () => Product::with('branch')->whereNotNull('branch_id')->first()?->branch?->name ?: 'OK (null)');
relCheck('Product', 'category', fn () => Product::with('category')->whereNotNull('category_id')->first()?->category?->name ?: 'OK (null)');
relCheck('Product', 'brand', fn () => Product::with('brand')->whereNotNull('brand_id')->first()?->brand?->name ?: 'OK (null)');
relCheck('Product', 'supplier', fn () => Product::with('supplier')->whereNotNull('supplier_id')->first()?->supplier?->name ?: 'OK (null)');
relCheck('Product', 'creator', fn () => Product::with('creator')->whereNotNull('created_by')->first()?->creator?->name ?: 'OK (null)');
relCheck('Product', 'saleItems', fn () => 'Count: '.(Product::withCount('saleItems')->first()?->sale_items_count ?? 0));
relCheck('Product', 'inventoryMovements', fn () => 'Count: '.(Product::withCount('inventoryMovements')->first()?->inventory_movements_count ?? 0));

echo "\n2. Sale Relationships:\n";
relCheck('Sale', 'branch', fn () => Sale::with('branch')->first()?->branch?->name ?: 'OK');
relCheck('Sale', 'customer', fn () => Sale::with('customer')->first()?->customer?->name ?: 'Walk-in / OK');
relCheck('Sale', 'cashier', fn () => Sale::with('cashier')->first()?->cashier?->name ?: 'OK');
relCheck('Sale', 'items', fn () => 'Items count: '.(Sale::with('items')->first()?->items->count() ?? 0));
relCheck('Sale', 'payments', fn () => 'Payments count: '.(Sale::with('payments')->first()?->payments->count() ?? 0));
relCheck('Sale', 'returns', fn () => 'Returns count: '.(Sale::with('returns')->first()?->returns->count() ?? 0));

echo "\n3. SaleItem Relationships:\n";
relCheck('SaleItem', 'sale', fn () => 'Invoice: '.SaleItem::with('sale')->first()?->sale?->invoice_number);
relCheck('SaleItem', 'product', fn () => 'Product: '.SaleItem::with('product')->first()?->product?->name);

echo "\n4. StockTransfer Relationships:\n";
relCheck('StockTransfer', 'sendingBranch', fn () => 'From: '.StockTransfer::with('sendingBranch')->first()?->sendingBranch?->name);
relCheck('StockTransfer', 'receivingBranch', fn () => 'To: '.StockTransfer::with('receivingBranch')->first()?->receivingBranch?->name);
relCheck('StockTransfer', 'createdBy', fn () => 'By: '.StockTransfer::with('createdBy')->first()?->createdBy?->name);
relCheck('StockTransfer', 'items', fn () => 'Lines: '.(StockTransfer::with('items')->first()?->items->count() ?? 0));

echo "\n5. StockTransferItem Relationships:\n";
relCheck('StockTransferItem', 'transfer', fn () => 'Ref: '.StockTransferItem::with('transfer')->first()?->transfer?->reference);
relCheck('StockTransferItem', 'product', fn () => 'Product: '.StockTransferItem::with('product')->first()?->product?->name);

echo "\n6. Branch Relationships:\n";
relCheck('Branch', 'business', fn () => Branch::with('business')->first()?->business?->name ?: 'OK');
relCheck('Branch', 'users', fn () => 'Users count: '.(Branch::withCount('users')->first()?->users_count ?? 0));
relCheck('Branch', 'products', fn () => 'Products count: '.(Branch::withCount('products')->first()?->products_count ?? 0));
relCheck('Branch', 'sales', fn () => 'Sales count: '.(Branch::withCount('sales')->first()?->sales_count ?? 0));

echo "\n7. Customer & Supplier Relationships:\n";
relCheck('Customer', 'branch', fn () => Customer::with('branch')->first()?->branch?->name ?: 'OK');
relCheck('Customer', 'sales', fn () => 'Sales count: '.(Customer::withCount('sales')->first()?->sales_count ?? 0));
relCheck('Supplier', 'branch', fn () => Supplier::with('branch')->first()?->branch?->name ?: 'OK');

echo "\n8. InventoryMovement Relationships:\n";
relCheck('InventoryMovement', 'product', fn () => 'Product: '.InventoryMovement::with('product')->first()?->product?->name);
relCheck('InventoryMovement', 'branch', fn () => 'Branch: '.InventoryMovement::with('branch')->first()?->branch?->name);
relCheck('InventoryMovement', 'user', fn () => 'User: '.InventoryMovement::with('user')->first()?->user?->name);
relCheck('InventoryMovement', 'reference (morphTo)', fn () => 'Morph: '.(InventoryMovement::whereNotNull('reference_type')->first()?->reference ? 'Resolved' : 'None'));

echo "\n=========================================================\n";
echo " RELATIONSHIPS AUDIT SUMMARY: Passed: {$passed} | Failed: {$failed}\n";
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}

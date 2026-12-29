<?php

/**
 * Removes the records left behind by scripts/live_crud_check.php.
 *
 * The smoke script creates rows named "Smoke ..." and links sales/purchases to
 * them, which the API (correctly) refuses to delete. This cleanup removes them
 * directly so the demo data stays tidy and the next smoke run starts clean.
 */

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;

$customerIds = Customer::withTrashed()->where('name', 'like', 'Smoke Customer%')->pluck('id');
$supplierIds = Supplier::withTrashed()->where('name', 'like', 'Smoke Supplier%')->pluck('id');
$productIds = Product::withTrashed()->where('name', 'like', 'Smoke Product%')->pluck('id');

$sales = Sale::whereIn('customer_id', $customerIds)->get();
$purchases = Purchase::whereIn('supplier_id', $supplierIds)->get();

$counts = [
    'sale_payments' => 0,
    'sale_items' => 0,
    'sales' => 0,
    'purchases' => 0,
    'customers' => 0,
    'suppliers' => 0,
    'products' => 0,
    'expenses' => 0,
    'users' => 0,
    'branches' => 0,
    'categories' => 0,
    'brands' => 0,
];

foreach ($sales as $sale) {
    $counts['sale_payments'] += $sale->payments()->delete();
    $counts['sale_items'] += $sale->items()->delete();
    $sale->delete();
    $counts['sales']++;
}

foreach ($purchases as $purchase) {
    $purchase->items()->delete();
    $purchase->delete();
    $counts['purchases']++;
}

$counts['customers'] = Customer::withTrashed()->whereIn('id', $customerIds)->forceDelete();
$counts['suppliers'] = Supplier::withTrashed()->whereIn('id', $supplierIds)->forceDelete();
$counts['products'] = Product::withTrashed()->whereIn('id', $productIds)->forceDelete();
$counts['expenses'] = Expense::where('description', 'like', 'Smoke Expense%')->delete();
$counts['users'] = User::withTrashed()->where('name', 'like', 'Smoke User%')->forceDelete();
$counts['branches'] = Branch::where('name', 'like', 'Smoke Branch%')->delete();
$counts['categories'] = Category::withTrashed()->where('name', 'like', 'Smoke Category%')->forceDelete();
$counts['brands'] = Brand::withTrashed()->where('name', 'like', 'Smoke Brand%')->forceDelete();

echo 'Cleaned: '.json_encode($counts).PHP_EOL;

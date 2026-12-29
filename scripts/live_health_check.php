<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Supplier;
use Carbon\Carbon;

$today = Carbon::today();
$ms = Carbon::now()->startOfMonth();

echo "\n=== DASHBOARD STATS (LIVE) ===\n";
printf("Today sales:       N%.2f (%d txns)\n", Sale::where('status', 'completed')->whereDate('sale_date', $today)->sum('total'), Sale::where('status', 'completed')->whereDate('sale_date', $today)->count());
printf("Today profit:      N%.2f\n", Sale::where('status', 'completed')->whereDate('sale_date', $today)->sum('gross_profit'));
printf("Today expenses:    N%.2f\n", Expense::whereDate('expense_date', $today)->sum('amount'));
printf("Month sales:       N%.2f (%d txns)\n", Sale::where('status', 'completed')->where('sale_date', '>=', $ms)->sum('total'), Sale::where('status', 'completed')->where('sale_date', '>=', $ms)->count());
printf("All-time sales:    N%.2f (%d txns)\n", Sale::where('status', 'completed')->sum('total'), Sale::where('status', 'completed')->count());
printf("Products: %d | Low stock: %d | Out of stock: %d\n", Product::count(), Product::whereColumn('current_stock', '<=', 'minimum_stock')->where('current_stock', '>', 0)->count(), Product::where('current_stock', 0)->count());
printf("Credit open:       N%.2f\n", Sale::where('status', 'completed')->whereIn('payment_status', ['credit', 'partial'])->where('balance', '>', 0)->sum('balance'));
printf("Customers: %d | Suppliers: %d | Pending transfers: %d\n", Customer::count(), Supplier::count(), StockTransfer::where('status', 'pending_receiver')->count());

echo "\n=== POS PRODUCT SEARCH ===\n";
foreach (['star', 'beer', 'malt', 'water'] as $term) {
    $r = Product::where(function ($q) use ($term) {
        $q->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%");
    })->get(['id', 'name', 'current_stock', 'selling_price']);
    printf("Search [%s]: %d results\n", $term, $r->count());
    foreach ($r->take(3) as $p) {
        printf("  [%d] %s | stock:%d | price:N%.2f\n", $p->id, $p->name, $p->current_stock, $p->selling_price);
    }
}

echo "\n=== BRANCHES ===\n";
foreach (Branch::withCount(['products', 'sales', 'users'])->get() as $b) {
    printf("%s: %d products | %d sales | %d users\n", $b->name, $b->products_count, $b->sales_count, $b->users_count);
}

echo "\nDone.\n";

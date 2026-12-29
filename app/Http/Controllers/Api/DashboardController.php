<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Todo;
use App\Models\User;
use App\Reminders\TodoReminders;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $businessId = $user->business_id;
            $businessWide = $user->canViewAllBranches();

            // Main office and branch outlets keep completely separate inventories
            // and sales totals. When an administrator opens the dashboard without
            // specifying ?branch_id=, the primary cards show Main Office ONLY;
            // each branch outlet is reported separately in `branch_performance`.
            $mainOfficeBranchId = Branch::where('business_id', $businessId)
                ->where('is_default', true)
                ->value('id') ?? $user->branch_id;

            $branchId = $businessWide
                ? ($request->filled('branch_id') ? (int) $request->branch_id : $mainOfficeBranchId)
                : $user->branch_id;

            // Each figure is only calculated for roles allowed to see it. A
            // cashier has no reports or expense permissions, so the shop's
            // worth, profit and supplier balances are never sent to them.
            $can = fn (string $permission): bool => $user->hasPermissionTo($permission);

            $showSales = $can('sales.view');
            $showProfit = $can('reports.profit');
            $showExpenses = $can('expenses.view');
            $showStockValue = $can('reports.inventory');
            $showCustomerBalances = $can('reports.customers');
            $showSupplierBalances = $can('reports.suppliers');
            $showStockAlerts = $can('inventory.view');
            $showPaymentBreakdown = $can('reports.sales');

            // The to-do list is the administrator's own. Opening the dashboard
            // is the reminder: anything inside the three day window rings the
            // bell, once a day, until it is ticked off.
            $showTodos = $user->canManageTodos();

            if ($showTodos) {
                TodoReminders::dispatchFor($user);
            }

            $upcomingTodos = $showTodos
                ? Todo::where('user_id', $user->id)
                    ->pending()
                    ->orderBy('due_date')
                    ->limit(20)
                    ->get()
                    ->map(fn (Todo $todo) => [
                        'id' => $todo->id,
                        'title' => $todo->title,
                        'details' => $todo->details,
                        'due_date' => $todo->due_date?->toDateString(),
                        'days_left' => $todo->daysLeft(),
                        'is_overdue' => $todo->isOverdue(),
                    ])
                : collect();

            $today = Carbon::today();
            $sevenDaysAgo = Carbon::now()->subDays(6)->startOfDay();
            $thirtyDaysAgo = Carbon::now()->subDays(29)->startOfDay();

            // Base scopes
            $salesQuery = Sale::where('business_id', $businessId)->where('status', 'completed');
            $expensesQuery = Expense::where('business_id', $businessId);
            $productsQuery = Product::where('business_id', $businessId);
            $customersQuery = Customer::where('business_id', $businessId);
            $suppliersQuery = Supplier::where('business_id', $businessId);

            if ($branchId) {
                $salesQuery->where('branch_id', $branchId);
                $expensesQuery->where('branch_id', $branchId);
                $productsQuery->where('branch_id', $branchId);
                $customersQuery->where('branch_id', $branchId);
                $suppliersQuery->where('branch_id', $branchId);
            }

            // --- Today's metrics ---
            $todaySalesQuery = (clone $salesQuery)->whereDate('sale_date', $today);

            $todaySales = $showSales ? $todaySalesQuery->sum('total') : 0;
            $todayProfit = $showProfit ? $todaySalesQuery->sum('gross_profit') : 0;
            $todayExpenses = $showExpenses
                ? (clone $expensesQuery)->whereDate('expense_date', $today)->sum('amount')
                : 0;
            $todayNetProfit = $showProfit && $showExpenses ? $todayProfit - $todayExpenses : 0;
            $todayTransactions = $showSales ? (clone $todaySalesQuery)->count() : 0;

            // --- Product metrics ---
            $totalProducts = $showStockAlerts || $showStockValue ? (clone $productsQuery)->count() : 0;
            $totalStockValue = $showStockValue
                ? ((clone $productsQuery)->selectRaw('SUM(current_stock * cost_price) as total')->value('total') ?? 0)
                : 0;
            $lowStockCount = $showStockAlerts
                ? (clone $productsQuery)->whereColumn('current_stock', '<=', 'minimum_stock')
                    ->where('current_stock', '>', 0)->count()
                : 0;
            $outOfStockCount = $showStockAlerts ? (clone $productsQuery)->where('current_stock', 0)->count() : 0;

            // --- Credit & balances ---
            $creditSalesTotal = $showCustomerBalances
                ? (clone $salesQuery)
                    ->whereIn('payment_status', ['credit', 'partial'])
                    ->where('balance', '>', 0)
                    ->sum('balance')
                : 0;

            // Every customer still carrying a balance, with the details the
            // shop needs to follow them up. The dashboard shows this as a
            // blinking alert, so the query also reports how old the debt is
            // and whether a promised payment date has passed.
            $owingCustomersBase = $businessWide && ! $request->filled('branch_id')
                ? Customer::where('business_id', $businessId)
                : (clone $customersQuery);

            $owingCustomers = $showCustomerBalances
                ? $owingCustomersBase
                    ->with('branch:id,name')
                    ->withSum(['sales as credit_sales_balance' => function ($query) {
                        $query->where('status', 'completed')
                            ->whereIn('payment_status', ['credit', 'partial'])
                            ->where('balance', '>', 0);
                    }], 'balance')
                    ->withCount(['sales as credit_sales_count' => function ($query) {
                        $query->where('status', 'completed')
                            ->whereIn('payment_status', ['credit', 'partial'])
                            ->where('balance', '>', 0);
                    }])
                    ->withSum('payments as customer_payments_total', 'amount')
                    ->withSum(['salePayments as applied_customer_payments' => function ($query) {
                        $query->whereNotNull('customer_payment_id');
                    }], 'amount')
                    ->withMax(['sales as last_sale_date' => function ($query) {
                        $query->where('status', 'completed');
                    }], 'sale_date')
                    ->withMin(['sales as oldest_credit_sale_date' => function ($query) {
                        $query->where('status', 'completed')
                            ->whereIn('payment_status', ['credit', 'partial'])
                            ->where('balance', '>', 0);
                    }], 'sale_date')
                    ->withMin(['sales as next_promised_payment_date' => function ($query) {
                        $query->where('status', 'completed')
                            ->whereIn('payment_status', ['credit', 'partial'])
                            ->where('balance', '>', 0)
                            ->whereNotNull('promised_payment_date');
                    }], 'promised_payment_date')
                    ->withMax('payments as last_payment_date', 'payment_date')
                    ->get()
                    ->map(function (Customer $customer) {
                        $creditBalance = (float) ($customer->credit_sales_balance ?? 0);
                        $paymentsTotal = (float) ($customer->customer_payments_total ?? 0);
                        $appliedPayments = (float) ($customer->applied_customer_payments ?? 0);
                        $unappliedPayments = max(0, $paymentsTotal - $appliedPayments);
                        $outstanding = max(
                            0,
                            (float) $customer->opening_balance + $creditBalance - $unappliedPayments
                        );

                        $oldestDebtDate = $customer->oldest_credit_sale_date
                            ? Carbon::parse($customer->oldest_credit_sale_date)
                            : ($customer->created_at ? Carbon::parse($customer->created_at) : null);

                        $promisedDate = $customer->next_promised_payment_date
                            ? Carbon::parse($customer->next_promised_payment_date)
                            : null;

                        $daysOutstanding = $oldestDebtDate
                            ? max(0, (int) floor(
                                (Carbon::today()->startOfDay()->timestamp - $oldestDebtDate->startOfDay()->timestamp) / 86400
                            ))
                            : 0;

                        return [
                            'id' => $customer->id,
                            'name' => $customer->name,
                            'phone' => $customer->phone,
                            'email' => $customer->email,
                            'address' => $customer->address,
                            'type' => $customer->type,
                            'branch_id' => $customer->branch_id,
                            'branch_name' => $customer->branch->name ?? null,
                            'outstanding_balance' => (float) round($outstanding, 2),
                            'opening_balance' => (float) round((float) $customer->opening_balance, 2),
                            'credit_sales_balance' => (float) round($creditBalance, 2),
                            'credit_sales_count' => (int) ($customer->credit_sales_count ?? 0),
                            'last_sale_date' => $customer->last_sale_date
                                ? Carbon::parse($customer->last_sale_date)->toIso8601String()
                                : null,
                            'last_payment_date' => $customer->last_payment_date
                                ? Carbon::parse($customer->last_payment_date)->toDateString()
                                : null,
                            'oldest_debt_date' => $oldestDebtDate?->toDateString(),
                            'days_outstanding' => $daysOutstanding,
                            'promised_payment_date' => $promisedDate?->toDateString(),
                            'is_overdue' => $promisedDate
                                ? $promisedDate->startOfDay()->lt(Carbon::today())
                                : false,
                        ];
                    })
                    ->filter(fn (array $customer) => $customer['outstanding_balance'] > 0)
                    ->sortByDesc('outstanding_balance')
                    ->values()
                : collect();

            $amountOwedByCustomers = $owingCustomers->sum('outstanding_balance');

            $amountOwedToSuppliers = $showSupplierBalances
                ? (clone $suppliersQuery)->get()->sum(function ($supplier) {
                    return $supplier->outstandingBalance();
                })
                : 0;

            // --- Lifetime and monthly totals ---
            $monthStart = Carbon::now()->startOfMonth();

            $allTimeSales = $showSales ? (clone $salesQuery)->sum('total') : 0;
            $allTimeProfit = $showProfit ? (clone $salesQuery)->sum('gross_profit') : 0;
            $allTimeTransactions = $showSales ? (clone $salesQuery)->count() : 0;
            $allTimeExpenses = $showExpenses ? (clone $expensesQuery)->sum('amount') : 0;

            $monthSalesQuery = (clone $salesQuery)->where('sale_date', '>=', $monthStart);
            $monthSales = $showSales ? (clone $monthSalesQuery)->sum('total') : 0;
            $monthProfit = $showProfit ? (clone $monthSalesQuery)->sum('gross_profit') : 0;
            $monthTransactions = $showSales ? (clone $monthSalesQuery)->count() : 0;
            $monthExpenses = $showExpenses
                ? (clone $expensesQuery)->where('expense_date', '>=', $monthStart)->sum('amount')
                : 0;

            // --- App-wide directory counts. Every figure is only sent to the
            // roles that are allowed to open the matching screen. ---
            $showCustomerCount = $can('customers.view');
            $totalCustomers = $showCustomerCount ? (clone $customersQuery)->count() : 0;

            $showSupplierCount = $can('suppliers.view');
            $totalSuppliers = $showSupplierCount ? (clone $suppliersQuery)->count() : 0;

            $showCategoryCount = $can('categories.view');
            $totalCategories = $showCategoryCount
                ? Category::where('business_id', $businessId)->count()
                : 0;

            $showBrandCount = $can('brands.view');
            $totalBrands = $showBrandCount
                ? Brand::where('business_id', $businessId)->count()
                : 0;

            $showBranchCount = $can('branches.view');
            $totalBranches = $showBranchCount
                ? Branch::where('business_id', $businessId)->count()
                : 0;

            $showPurchases = $can('purchases.view');
            $purchasesQuery = Purchase::where('business_id', $businessId);
            if ($branchId) {
                $purchasesQuery->where('branch_id', $branchId);
            }
            $monthPurchases = $showPurchases
                ? (clone $purchasesQuery)
                    ->where('purchase_date', '>=', $monthStart)
                    ->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total')
                    ->first()
                : null;
            $purchasesMonthCount = (int) ($monthPurchases?->count ?? 0);
            $purchasesMonthTotal = (float) ($monthPurchases?->total ?? 0);

            $showTransfers = $can('inventory.view_history');
            $transfersQuery = StockTransfer::where('business_id', $businessId);
            if ($user->branch_id) {
                $transfersQuery->where(function ($query) use ($user) {
                    $query->where('sending_branch_id', $user->branch_id)
                        ->orWhere('receiving_branch_id', $user->branch_id);
                });
            }
            $pendingTransfers = $showTransfers
                ? (clone $transfersQuery)->where('status', 'pending_receiver')->count()
                : 0;
            $transfersMonthCount = $showTransfers
                ? (clone $transfersQuery)->where('created_at', '>=', $monthStart)->count()
                : 0;

            // --- Team roster. Branch staff counts are visible to everyone,
            // the personal details only to those who may manage users. ---
            $staffQuery = User::where('business_id', $businessId);
            if (! $businessWide) {
                $staffQuery->where('branch_id', $user->branch_id);
            }
            $showUsers = $can('users.view');
            $staffCount = (clone $staffQuery)->count();
            $branchStaff = $showUsers
                ? (clone $staffQuery)
                    ->with('roles:id,name')
                    ->orderBy('name')
                    ->get()
                    ->map(fn (User $member) => [
                        'id' => $member->id,
                        'name' => $member->name,
                        'email' => $member->email,
                        'role' => $member->roles->first()?->name ?? '—',
                        'is_active' => $member->is_active,
                    ])
                : collect();

            // --- Sales last 7 days ---
            $salesLast7Days = $showSales
                ? $this->getDailySales(clone $salesQuery, $sevenDaysAgo, $today)
                : [];

            // --- Sales last 30 days ---
            $salesLast30Days = $showSales
                ? $this->getDailySales(clone $salesQuery, $thirtyDaysAgo, $today)
                : [];

            // --- Top products (profit column only shown to profit viewers) ---
            $topProducts = $showSales
                ? SaleItem::whereHas('sale', function ($q) use ($businessId, $branchId) {
                    $q->where('business_id', $businessId)->where('status', 'completed');
                    if ($branchId) {
                        $q->where('branch_id', $branchId);
                    }
                })
                    ->with('product.branch:id,name')
                    ->select('product_id', 'product_name')
                    ->selectRaw('SUM(quantity) as quantity')
                    ->selectRaw('SUM(total) as revenue')
                    ->selectRaw('SUM(profit) as profit')
                    ->groupBy('product_id', 'product_name')
                    ->orderByDesc('revenue')
                    ->limit(10)
                    ->get()
                    ->map(fn ($item) => [
                        'name' => $item->product_name,
                        'branch_name' => $item->product->branch->name ?? null,
                        'quantity' => (int) $item->quantity,
                        'revenue' => (float) round($item->revenue, 2),
                        'profit' => $showProfit ? (float) round($item->profit, 2) : null,
                    ])
                : collect();

            // --- Separate branch outlet stats (business-wide admins only) ---
            // Branch outlets stand completely separate from the Main Office:
            // each branch gets its own sales (today / month / all-time), profit,
            // expenses, and inventory figures without ever adding into Main Office.
            $otherBranchIds = $businessWide
                ? Branch::where('business_id', $businessId)
                    ->where('is_default', false)
                    ->pluck('id')
                : collect();

            $branchSalesBase = $businessWide && $otherBranchIds->isNotEmpty()
                ? Sale::where('business_id', $businessId)
                    ->where('status', 'completed')
                    ->whereIn('branch_id', $otherBranchIds)
                : null;

            $todayByBranch = $branchSalesBase
                ? (clone $branchSalesBase)
                    ->whereDate('sale_date', $today)
                    ->selectRaw('branch_id, SUM(total) as sales, SUM(gross_profit) as profit, COUNT(*) as transactions')
                    ->groupBy('branch_id')
                    ->get()
                    ->keyBy('branch_id')
                : collect();

            $monthByBranch = $branchSalesBase
                ? (clone $branchSalesBase)
                    ->where('sale_date', '>=', $monthStart)
                    ->selectRaw('branch_id, SUM(total) as sales, SUM(gross_profit) as profit, COUNT(*) as transactions')
                    ->groupBy('branch_id')
                    ->get()
                    ->keyBy('branch_id')
                : collect();

            $allTimeByBranch = $branchSalesBase
                ? (clone $branchSalesBase)
                    ->selectRaw('branch_id, SUM(total) as sales, SUM(gross_profit) as profit, COUNT(*) as transactions')
                    ->groupBy('branch_id')
                    ->get()
                    ->keyBy('branch_id')
                : collect();

            $todayExpensesByBranch = $businessWide && $showExpenses && $otherBranchIds->isNotEmpty()
                ? Expense::where('business_id', $businessId)
                    ->whereIn('branch_id', $otherBranchIds)
                    ->whereDate('expense_date', $today)
                    ->selectRaw('branch_id, SUM(amount) as total')
                    ->groupBy('branch_id')
                    ->pluck('total', 'branch_id')
                : collect();

            $inventoryByBranch = $businessWide && ($showStockValue || $showStockAlerts) && $otherBranchIds->isNotEmpty()
                ? Product::where('business_id', $businessId)
                    ->whereIn('branch_id', $otherBranchIds)
                    ->selectRaw('branch_id')
                    ->selectRaw('COUNT(*) as total_products')
                    ->selectRaw('COALESCE(SUM(current_stock * cost_price), 0) as stock_value')
                    ->selectRaw('SUM(CASE WHEN current_stock > 0 AND current_stock <= minimum_stock THEN 1 ELSE 0 END) as low_stock_count')
                    ->selectRaw('SUM(CASE WHEN current_stock = 0 THEN 1 ELSE 0 END) as out_of_stock_count')
                    ->groupBy('branch_id')
                    ->get()
                    ->keyBy('branch_id')
                : collect();

            // What each branch outlet actually sold today, by product name.
            $branchProductsToday = $businessWide && $otherBranchIds->isNotEmpty()
                ? SaleItem::query()
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sales.business_id', $businessId)
                    ->where('sales.status', 'completed')
                    ->whereIn('sales.branch_id', $otherBranchIds)
                    ->whereDate('sales.sale_date', $today)
                    ->selectRaw('sales.branch_id as branch_id')
                    ->selectRaw("COALESCE(NULLIF(sale_items.product_name, ''), 'Product') as product_name")
                    ->selectRaw('SUM(sale_items.quantity) as quantity')
                    ->selectRaw('SUM(sale_items.total) as revenue')
                    ->selectRaw('SUM(sale_items.profit) as profit')
                    ->groupBy('sales.branch_id', 'sale_items.product_name')
                    ->orderByDesc('revenue')
                    ->get()
                    ->groupBy('branch_id')
                : collect();

            $branchPerformance = $businessWide
                ? Branch::where('business_id', $businessId)
                    ->where('is_default', false)
                    ->get()
                    ->map(function (Branch $branch) use (
                        $todayByBranch,
                        $monthByBranch,
                        $allTimeByBranch,
                        $todayExpensesByBranch,
                        $inventoryByBranch,
                        $branchProductsToday,
                        $showProfit,
                        $showExpenses,
                        $showStockValue,
                        $showStockAlerts,
                    ) {
                        $todayRow = $todayByBranch->get($branch->id);
                        $monthRow = $monthByBranch->get($branch->id);
                        $allTimeRow = $allTimeByBranch->get($branch->id);
                        $invRow = $inventoryByBranch->get($branch->id);

                        $products = ($branchProductsToday->get($branch->id) ?? collect())
                            ->map(fn ($line) => [
                                'name' => $line->product_name,
                                'quantity' => (int) $line->quantity,
                                'revenue' => (float) round($line->revenue, 2),
                                'profit' => $showProfit ? (float) round($line->profit, 2) : null,
                            ])
                            ->values();

                        return [
                            'branch_id' => $branch->id,
                            'branch_name' => $branch->name,
                            'is_default' => false,
                            'sales' => (float) round($todayRow->sales ?? 0, 2),
                            'profit' => $showProfit ? (float) round($todayRow->profit ?? 0, 2) : null,
                            'expenses_today' => $showExpenses ? (float) round((float) ($todayExpensesByBranch->get($branch->id) ?? 0), 2) : null,
                            'transactions' => (int) ($todayRow->transactions ?? 0),
                            'month_sales' => (float) round($monthRow->sales ?? 0, 2),
                            'month_profit' => $showProfit ? (float) round($monthRow->profit ?? 0, 2) : null,
                            'month_transactions' => (int) ($monthRow->transactions ?? 0),
                            'all_time_sales' => (float) round($allTimeRow->sales ?? 0, 2),
                            'all_time_profit' => $showProfit ? (float) round($allTimeRow->profit ?? 0, 2) : null,
                            'all_time_transactions' => (int) ($allTimeRow->transactions ?? 0),
                            'total_products' => $showStockValue || $showStockAlerts ? (int) ($invRow->total_products ?? 0) : null,
                            'stock_value' => $showStockValue ? (float) round($invRow->stock_value ?? 0, 2) : null,
                            'low_stock_count' => $showStockAlerts ? (int) ($invRow->low_stock_count ?? 0) : null,
                            'out_of_stock_count' => $showStockAlerts ? (int) ($invRow->out_of_stock_count ?? 0) : null,
                            'products' => $products,
                            'product_count' => $products->count(),
                            'items_sold' => (int) $products->sum('quantity'),
                        ];
                    })
                    ->sortByDesc('sales')
                    ->values()
                : collect();

            // --- Recent sales ---
            $recentSales = $showSales
                ? (clone $salesQuery)
                    ->with(['customer:id,name', 'branch:id,name', 'items.product:id,name'])
                    ->orderByDesc('sale_date')
                    ->limit(10)
                    ->get()
                    ->map(fn ($sale) => [
                        'id' => $sale->id,
                        'invoice_number' => $sale->invoice_number,
                        'receipt_number' => $sale->receipt_number,
                        'customer_name' => $sale->customer->name ?? 'Walk-in',
                        'branch_name' => $sale->branch->name ?? null,
                        'items' => $sale->items->map(fn ($item) => [
                            'name' => $item->product->name ?? $item->product_name ?? 'Product',
                            'quantity' => (int) $item->quantity,
                        ])->values(),
                        'total' => (float) $sale->total,
                        'payment_status' => $sale->payment_status,
                        'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                        'cashier_name' => $sale->cashier_name,
                    ])
                : collect();

            // --- Low stock products ---
            $lowStockProducts = $showStockAlerts
                ? (clone $productsQuery)
                    ->whereColumn('current_stock', '<=', 'minimum_stock')
                    ->where('current_stock', '>', 0)
                    ->with(['category:id,name', 'branch:id,name'])
                    ->orderBy('current_stock', 'asc')
                    ->limit(50)
                    ->get()
                    ->map(fn ($product) => [
                        'id' => $product->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'branch_name' => $product->branch->name ?? null,
                        'current_stock' => (int) $product->current_stock,
                        'minimum_stock' => (int) $product->minimum_stock,
                        'selling_price' => (float) $product->selling_price,
                        'category_name' => $product->category->name ?? null,
                    ])
                : collect();

            // --- Out of stock products ---
            $outOfStockProducts = $showStockAlerts
                ? (clone $productsQuery)
                    ->where('current_stock', 0)
                    ->with(['category:id,name', 'branch:id,name'])
                    ->limit(50)
                    ->get()
                    ->map(fn ($product) => [
                        'id' => $product->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'branch_name' => $product->branch->name ?? null,
                        'current_stock' => 0,
                        'category_name' => $product->category->name ?? null,
                    ])
                : collect();

            // --- Sales by payment method ---
            $salesByPaymentMethod = $showPaymentBreakdown
                ? SalePayment::whereHas('sale', function ($q) use ($businessId, $branchId) {
                    $q->where('business_id', $businessId)->where('status', 'completed');
                    if ($branchId) {
                        $q->where('branch_id', $branchId);
                    }
                })
                    ->select('payment_method')
                    ->selectRaw('SUM(amount) as amount')
                    ->selectRaw('COUNT(*) as count')
                    ->groupBy('payment_method')
                    ->get()
                    ->map(fn ($item) => [
                        'method' => $item->payment_method,
                        'amount' => (float) round($item->amount, 2),
                        'count' => (int) $item->count,
                    ])
                : collect();

            return response()->json([
                'success' => true,
                'message' => 'Dashboard data loaded',
                'data' => [
                    'generated_at' => now()->toIso8601String(),
                    'branch' => $branchId ? Branch::whereKey($branchId)->first(['id', 'name']) : null,
                    'today_date' => $today->toDateString(),
                    'today_sales' => (float) round($todaySales, 2),
                    'today_profit' => (float) round($todayProfit, 2),
                    'today_expenses' => (float) round($todayExpenses, 2),
                    'today_net_profit' => (float) round($todayNetProfit, 2),
                    'today_transactions' => (int) $todayTransactions,
                    'month_sales' => (float) round($monthSales, 2),
                    'month_profit' => (float) round($monthProfit, 2),
                    'month_expenses' => (float) round($monthExpenses, 2),
                    'month_transactions' => (int) $monthTransactions,
                    'all_time_sales' => (float) round($allTimeSales, 2),
                    'all_time_profit' => (float) round($allTimeProfit, 2),
                    'all_time_expenses' => (float) round($allTimeExpenses, 2),
                    'all_time_transactions' => (int) $allTimeTransactions,
                    'total_products' => (int) $totalProducts,
                    'total_stock_value' => (float) round($totalStockValue, 2),
                    'low_stock_count' => (int) $lowStockCount,
                    'out_of_stock_count' => (int) $outOfStockCount,
                    'credit_sales_total' => (float) round($creditSalesTotal, 2),
                    'amount_owed_by_customers' => (float) round($amountOwedByCustomers, 2),
                    'owing_customers' => $owingCustomers,
                    'owing_customers_count' => $owingCustomers->count(),
                    'owing_customers_total' => (float) round($amountOwedByCustomers, 2),
                    'amount_owed_to_suppliers' => (float) round($amountOwedToSuppliers, 2),
                    'total_customers' => (int) $totalCustomers,
                    'total_suppliers' => (int) $totalSuppliers,
                    'total_categories' => (int) $totalCategories,
                    'total_brands' => (int) $totalBrands,
                    'total_branches' => (int) $totalBranches,
                    'staff_count' => (int) $staffCount,
                    'branch_staff' => $branchStaff,
                    'purchases_month_total' => (float) round($purchasesMonthTotal, 2),
                    'purchases_month_count' => (int) $purchasesMonthCount,
                    'pending_transfers' => (int) $pendingTransfers,
                    'transfers_month_count' => (int) $transfersMonthCount,
                    'sales_last_7_days' => $salesLast7Days,
                    'sales_last_30_days' => $salesLast30Days,
                    'top_products' => $topProducts,
                    'recent_sales' => $recentSales,
                    'branch_performance' => $branchPerformance,
                    'is_business_wide' => $businessWide,
                    'low_stock_products' => $lowStockProducts,
                    'out_of_stock_products' => $outOfStockProducts,
                    'sales_by_payment_method' => $salesByPaymentMethod,
                    'upcoming_todos' => $upcomingTodos,
                    // Lets the dashboard render only the cards this role may
                    // see, instead of showing empty placeholders.
                    'can_view_sales' => $showSales,
                    'can_view_profit' => $showProfit,
                    'can_view_expenses' => $showExpenses,
                    'can_view_stock_value' => $showStockValue,
                    'can_view_customer_balances' => $showCustomerBalances,
                    'can_view_supplier_balances' => $showSupplierBalances,
                    'can_view_stock_alerts' => $showStockAlerts,
                    'can_view_customers' => $showCustomerCount,
                    'can_view_suppliers' => $showSupplierCount,
                    'can_view_categories' => $showCategoryCount,
                    'can_view_brands' => $showBrandCount,
                    'can_view_branches' => $showBranchCount,
                    'can_view_purchases' => $showPurchases,
                    'can_view_transfers' => $showTransfers,
                    'can_view_users' => $showUsers,
                    // The to-do list only exists on the administrator's board.
                    'can_view_todos' => $showTodos,
                ],
            ], 200);

        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load dashboard data.',
            ], 500);
        }
    }

    private function getDailySales($query, Carbon $startDate, Carbon $endDate): array
    {
        $results = (clone $query)
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->selectRaw('DATE(sale_date) as date')
            ->selectRaw('SUM(total) as sales')
            ->selectRaw('SUM(gross_profit) as profit')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $daily = [];
        $current = $startDate->copy()->startOfDay();

        while ($current->lte($endDate)) {
            $dateStr = $current->format('Y-m-d');
            $daily[] = [
                'date' => $dateStr,
                'sales' => $results->has($dateStr) ? (float) round($results[$dateStr]->sales, 2) : 0.0,
                'profit' => $results->has($dateStr) ? (float) round($results[$dateStr]->profit, 2) : 0.0,
            ];
            $current->addDay();
        }

        return $daily;
    }
}

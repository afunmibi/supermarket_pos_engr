<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Business;
use App\Services\ReportExporter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportExporter $exporter) {}

    /**
     * The currency symbol the business trades in.
     */
    private function currencySymbol(Request $request): string
    {
        return $request->user()->business?->currency_symbol ?: '₦';
    }

    /**
     * Return the report as JSON, or as a downloadable CSV/PDF when the caller
     * asks for it with `?format=csv` or `?format=pdf`.
     *
     * The export always goes through the same permission middleware as the
     * JSON response, so nobody can download data they cannot view.
     *
     * @param  array<string, mixed>  $data
     * @param  array{title: string, sections: array<int, array{heading?: string, columns: array<int, string>, rows: array<int, array<int, mixed>>, totals?: array<int, mixed>}>}  $export
     */
    private function respond(Request $request, array $data, array $export, ?Carbon $start = null, ?Carbon $end = null): JsonResponse|Response|StreamedResponse
    {
        $format = strtolower((string) $request->query('format', ''));

        if ($format === '' || $format === 'json') {
            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        }

        $business = Business::findOrFail($request->user()->business_id);

        // A branch user always exports their own outlet, even though the UI
        // never sends a branch_id for them. Head office exports every branch
        // unless it picks one.
        $branchIdForMeta = $request->user()->canViewAllBranches()
            ? ($request->filled('branch_id') ? (int) $request->query('branch_id') : null)
            : $request->user()->branch_id;

        $branchName = null;
        if ($branchIdForMeta) {
            $branch = Branch::where('business_id', $request->user()->business_id)
                ->find($branchIdForMeta);
            $branchName = $branch?->name;
        }

        $meta = $this->exporter->meta($business, $start, $end, $branchName);

        if ($format === 'csv') {
            return $this->exporter->csv($export, $meta);
        }

        if ($format === 'pdf') {
            return $this->exporter->pdf($export, $business, $meta);
        }

        return response()->json([
            'success' => false,
            'message' => 'Unsupported export format. Use csv or pdf.',
        ], 422);
    }

    /**
     * Resolve the reporting scope for the signed-in user.
     *
     * @return array{0: int, 1: int|null}
     */
    private function scope(Request $request): array
    {
        $user = $request->user();
        $businessId = (int) $user->business_id;

        $branchId = $user->canViewAllBranches()
            ? ($request->filled('branch_id') ? (int) $request->branch_id : null)
            : $user->branch_id;

        return [$businessId, $branchId ? (int) $branchId : null];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(Request $request): array
    {
        $start = Carbon::parse($request->input('start_date', now()->subDays(30)->toDateString()))->startOfDay();
        $end = Carbon::parse($request->input('end_date', now()->toDateString()))->endOfDay();

        return [$start, $end];
    }

    /**
     * Inclusive bounds for a date or datetime column.
     *
     * `sale_date` is a datetime, so comparing it to a bare `Y-m-d` end date
     * silently dropped everything sold after midnight on the final day. The
     * end bound is padded to the last second of the day; date-only columns
     * still compare correctly against it.
     *
     * @return array{0: string, 1: string}
     */
    private function dateBounds(Carbon $start, Carbon $end): array
    {
        return [$start->toDateString(), $end->toDateString().' 23:59:59'];
    }

    public function salesReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $rows = DB::table('sales')
            ->selectRaw('DATE(sale_date) as date, COUNT(*) as transactions, SUM(total) as sales, SUM(gross_profit) as profit')
            ->where('business_id', $businessId)
            ->where('status', 'completed')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('sale_date', $this->dateBounds($start, $end))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $byCategory = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->selectRaw('COALESCE(categories.name, "Uncategorised") as category, SUM(sale_items.total) as sales, SUM(sale_items.quantity) as quantity')
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.sale_date', $this->dateBounds($start, $end))
            ->groupBy('category')
            ->orderByDesc('sales')
            ->get();

        $topProducts = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->selectRaw('sale_items.product_name, SUM(sale_items.quantity) as quantity, SUM(sale_items.total) as revenue, SUM(sale_items.profit) as profit')
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.sale_date', $this->dateBounds($start, $end))
            ->groupBy('sale_items.product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Sales Report',
            'sections' => [
                [
                    'heading' => 'Daily breakdown',
                    'columns' => ['Date', 'Transactions', 'Sales', 'Profit'],
                    'rows' => $rows->map(fn ($row) => [
                        $row->date,
                        (int) $row->transactions,
                        $currency.number_format((float) $row->sales, 2),
                        $currency.number_format((float) $row->profit, 2),
                    ])->all(),
                    'totals' => [
                        'Total',
                        (int) $rows->sum('transactions'),
                        $currency.number_format((float) $rows->sum('sales'), 2),
                        $currency.number_format((float) $rows->sum('profit'), 2),
                    ],
                ],
                [
                    'heading' => 'Sales by category',
                    'columns' => ['Category', 'Quantity', 'Sales'],
                    'rows' => $byCategory->map(fn ($row) => [
                        $row->category,
                        (float) $row->quantity,
                        $currency.number_format((float) $row->sales, 2),
                    ])->all(),
                ],
                [
                    'heading' => 'Top products',
                    'columns' => ['Product', 'Quantity', 'Revenue', 'Profit'],
                    'rows' => $topProducts->map(fn ($row) => [
                        $row->product_name,
                        (float) $row->quantity,
                        $currency.number_format((float) $row->revenue, 2),
                        $currency.number_format((float) $row->profit, 2),
                    ])->all(),
                ],
            ],
        ];

        return $this->respond($request, [
            'daily_breakdown' => $rows->map(fn ($row) => [
                'date' => $row->date,
                'sales' => (float) $row->sales,
                'profit' => (float) $row->profit,
                'transactions' => (int) $row->transactions,
            ])->values(),
            'sales_by_category' => $byCategory,
            'top_products' => $topProducts,
            'totals' => [
                'total_sales' => (float) $rows->sum('sales'),
                'total_profit' => (float) $rows->sum('profit'),
                'total_transactions' => (int) $rows->sum('transactions'),
            ],
        ], $export, $start, $end);
    }

    public function profitReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $sales = DB::table('sales')
            ->selectRaw('DATE(sale_date) as date, SUM(total) as sales, SUM(gross_profit) as profit, SUM(cost_of_goods) as cost')
            ->where('business_id', $businessId)
            ->where('status', 'completed')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('sale_date', $this->dateBounds($start, $end))
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $expenses = DB::table('expenses')
            ->selectRaw('DATE(expense_date) as date, SUM(amount) as amount')
            ->where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('expense_date', $this->dateBounds($start, $end))
            ->groupBy('date')
            ->pluck('amount', 'date');

        $days = $sales->keys()->merge($expenses->keys())->unique()->sort()->values();

        $daily = $days->map(function ($date) use ($sales, $expenses) {
            $sale = $sales->get($date);
            $profit = (float) ($sale->profit ?? 0);
            $expense = (float) ($expenses[$date] ?? 0);

            return [
                'date' => $date,
                'sales' => (float) ($sale->sales ?? 0),
                'profit' => $profit,
                'cost' => (float) ($sale->cost ?? 0),
                'expense' => $expense,
                'net' => $profit - $expense,
            ];
        });

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Profit Report',
            'sections' => [
                [
                    'heading' => 'Daily profit and loss',
                    'columns' => ['Date', 'Sales', 'Cost of goods', 'Gross profit', 'Expenses', 'Net'],
                    'rows' => $daily->map(fn ($row) => [
                        $row['date'],
                        $currency.number_format($row['sales'], 2),
                        $currency.number_format($row['cost'], 2),
                        $currency.number_format($row['profit'], 2),
                        $currency.number_format($row['expense'], 2),
                        $currency.number_format($row['net'], 2),
                    ])->all(),
                    'totals' => [
                        'Total',
                        $currency.number_format((float) $daily->sum('sales'), 2),
                        $currency.number_format((float) $daily->sum('cost'), 2),
                        $currency.number_format((float) $daily->sum('profit'), 2),
                        $currency.number_format((float) $daily->sum('expense'), 2),
                        $currency.number_format((float) $daily->sum('net'), 2),
                    ],
                ],
            ],
        ];

        return $this->respond($request, [
            'daily' => $daily,
            'totals' => [
                'total_sales' => (float) $daily->sum('sales'),
                'total_profit' => (float) $daily->sum('profit'),
                'total_cost' => (float) $daily->sum('cost'),
                'total_expense' => (float) $daily->sum('expense'),
                'net_profit' => (float) $daily->sum('net'),
            ],
        ], $export, $start, $end);
    }

    public function inventoryReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);

        $products = DB::table('products')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->selectRaw('products.id, products.name, products.sku, categories.name as category, products.cost_price, products.selling_price, products.current_stock, products.minimum_stock')
            ->where('products.business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('products.branch_id', $branchId))
            ->whereNull('products.deleted_at')
            ->orderBy('products.current_stock')
            ->get();

        $lowStock = $products->filter(fn ($p) => (float) $p->current_stock > 0 && (float) $p->current_stock <= (float) $p->minimum_stock)->values();
        $outOfStock = $products->filter(fn ($p) => (float) $p->current_stock <= 0)->values();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Inventory Report',
            'sections' => [
                [
                    'heading' => 'Stock on hand',
                    'columns' => ['SKU', 'Product', 'Category', 'Cost', 'Price', 'Stock', 'Minimum'],
                    'rows' => $products->map(fn ($p) => [
                        $p->sku,
                        $p->name,
                        $p->category ?? '—',
                        $currency.number_format((float) $p->cost_price, 2),
                        $currency.number_format((float) $p->selling_price, 2),
                        (int) $p->current_stock,
                        (int) $p->minimum_stock,
                    ])->all(),
                    'totals' => [
                        'Total', '', '', '', '',
                        (int) $products->sum('current_stock'),
                        '',
                    ],
                ],
                [
                    'heading' => 'Low stock',
                    'columns' => ['SKU', 'Product', 'Stock', 'Minimum'],
                    'rows' => $lowStock->map(fn ($p) => [
                        $p->sku,
                        $p->name,
                        (int) $p->current_stock,
                        (int) $p->minimum_stock,
                    ])->all(),
                ],
                [
                    'heading' => 'Out of stock',
                    'columns' => ['SKU', 'Product', 'Category'],
                    'rows' => $outOfStock->map(fn ($p) => [
                        $p->sku,
                        $p->name,
                        $p->category ?? '—',
                    ])->all(),
                ],
            ],
        ];

        return $this->respond($request, [
            'products' => $products,
            'valuation' => (float) $products->sum(fn ($p) => (float) $p->current_stock * (float) $p->cost_price),
            'low_stock' => $lowStock,
            'out_of_stock' => $outOfStock,
        ], $export);
    }

    public function purchaseReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $rows = DB::table('purchases')
            ->selectRaw('DATE(purchase_date) as date, COUNT(*) as count, SUM(total) as total, SUM(amount_paid) as paid')
            ->where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('purchase_date', $this->dateBounds($start, $end))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Purchase Report',
            'sections' => [
                [
                    'heading' => 'Purchases over time',
                    'columns' => ['Date', 'Purchases', 'Total', 'Paid', 'Outstanding'],
                    'rows' => $rows->map(fn ($row) => [
                        $row->date,
                        (int) $row->count,
                        $currency.number_format((float) $row->total, 2),
                        $currency.number_format((float) $row->paid, 2),
                        $currency.number_format((float) $row->total - (float) $row->paid, 2),
                    ])->all(),
                    'totals' => [
                        'Total',
                        (int) $rows->sum('count'),
                        $currency.number_format((float) $rows->sum('total'), 2),
                        $currency.number_format((float) $rows->sum('paid'), 2),
                        $currency.number_format((float) $rows->sum(fn ($r) => (float) $r->total - (float) $r->paid), 2),
                    ],
                ],
            ],
        ];

        return $this->respond($request, [
            'daily' => $rows->map(fn ($row) => [
                'date' => $row->date,
                'count' => (int) $row->count,
                'total' => (float) $row->total,
                'paid' => (float) $row->paid,
                'outstanding' => (float) $row->total - (float) $row->paid,
            ])->values(),
            'totals' => [
                'total_purchases' => (float) $rows->sum('total'),
                'total_paid' => (float) $rows->sum('paid'),
                'total_outstanding' => (float) $rows->sum(fn ($r) => (float) $r->total - (float) $r->paid),
            ],
        ], $export, $start, $end);
    }

    public function customerReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $customers = DB::table('customers')
            ->leftJoin('sales', function ($join) use ($start, $end, $businessId) {
                $join->on('sales.customer_id', '=', 'customers.id')
                    ->where('sales.business_id', $businessId)
                    ->where('sales.status', 'completed')
                    ->whereBetween('sales.sale_date', $this->dateBounds($start, $end));
            })
            ->selectRaw('customers.id, customers.name, customers.email, customers.phone, COUNT(sales.id) as purchase_count, COALESCE(SUM(sales.total), 0) as total_spent, COALESCE(SUM(sales.gross_profit), 0) as profit')
            ->where('customers.business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('customers.branch_id', $branchId))
            ->groupBy('customers.id', 'customers.name', 'customers.email', 'customers.phone')
            ->orderByDesc('total_spent')
            ->get();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Customer Report',
            'sections' => [
                [
                    'heading' => 'Customers by spend',
                    'columns' => ['Name', 'Email', 'Phone', 'Purchases', 'Total spent', 'Profit'],
                    'rows' => $customers->map(fn ($c) => [
                        $c->name,
                        $c->email ?: '—',
                        $c->phone ?: '—',
                        (int) $c->purchase_count,
                        $currency.number_format((float) $c->total_spent, 2),
                        $currency.number_format((float) $c->profit, 2),
                    ])->all(),
                    'totals' => [
                        'Total', '', '',
                        (int) $customers->sum('purchase_count'),
                        $currency.number_format((float) $customers->sum('total_spent'), 2),
                        $currency.number_format((float) $customers->sum('profit'), 2),
                    ],
                ],
            ],
        ];

        return $this->respond($request, [
            'customers' => $customers,
            'summaries' => [
                'total_customers' => $customers->where('purchase_count', '>', 0)->count(),
                'total_spent' => (float) $customers->sum('total_spent'),
                'total_profit' => (float) $customers->sum('profit'),
            ],
        ], $export, $start, $end);
    }

    public function supplierReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $suppliers = DB::table('suppliers')
            ->leftJoin('purchases', function ($join) use ($start, $end, $businessId) {
                $join->on('purchases.supplier_id', '=', 'suppliers.id')
                    ->where('purchases.business_id', $businessId)
                    ->whereBetween('purchases.purchase_date', $this->dateBounds($start, $end));
            })
            ->selectRaw('suppliers.id, suppliers.name, suppliers.email, COUNT(purchases.id) as purchase_count, COALESCE(SUM(purchases.total), 0) as total_purchased, COALESCE(SUM(purchases.amount_paid), 0) as total_paid')
            ->where('suppliers.business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('suppliers.branch_id', $branchId))
            ->groupBy('suppliers.id', 'suppliers.name', 'suppliers.email')
            ->orderByDesc('total_purchased')
            ->get();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Supplier Report',
            'sections' => [
                [
                    'heading' => 'Suppliers by spend',
                    'columns' => ['Supplier', 'Email', 'Purchases', 'Total purchased', 'Total paid', 'Outstanding'],
                    'rows' => $suppliers->map(fn ($s) => [
                        $s->name,
                        $s->email ?: '—',
                        (int) $s->purchase_count,
                        $currency.number_format((float) $s->total_purchased, 2),
                        $currency.number_format((float) $s->total_paid, 2),
                        $currency.number_format((float) $s->total_purchased - (float) $s->total_paid, 2),
                    ])->all(),
                    'totals' => [
                        'Total', '',
                        (int) $suppliers->sum('purchase_count'),
                        $currency.number_format((float) $suppliers->sum('total_purchased'), 2),
                        $currency.number_format((float) $suppliers->sum('total_paid'), 2),
                        $currency.number_format((float) $suppliers->sum(fn ($s) => (float) $s->total_purchased - (float) $s->total_paid), 2),
                    ],
                ],
            ],
        ];

        return $this->respond($request, [
            'suppliers' => $suppliers,
            'totals' => [
                'total_purchased' => (float) $suppliers->sum('total_purchased'),
                'total_paid' => (float) $suppliers->sum('total_paid'),
                'outstanding' => (float) $suppliers->sum(fn ($s) => (float) $s->total_purchased - (float) $s->total_paid),
            ],
        ], $export, $start, $end);
    }

    public function expenseReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $byCategory = DB::table('expenses')
            ->leftJoin('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
            ->selectRaw('COALESCE(expense_categories.name, "Uncategorised") as category, SUM(expenses.amount) as amount, COUNT(*) as count')
            ->where('expenses.business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('expenses.branch_id', $branchId))
            ->whereBetween('expenses.expense_date', $this->dateBounds($start, $end))
            ->groupBy('category')
            ->orderByDesc('amount')
            ->get();

        $byPaymentMethod = DB::table('expenses')
            ->selectRaw('payment_method, SUM(amount) as amount, COUNT(*) as count')
            ->where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('expense_date', $this->dateBounds($start, $end))
            ->groupBy('payment_method')
            ->orderByDesc('amount')
            ->get();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Expense Report',
            'sections' => [
                [
                    'heading' => 'Expenses by category',
                    'columns' => ['Category', 'Entries', 'Amount'],
                    'rows' => $byCategory->map(fn ($row) => [
                        $row->category,
                        (int) $row->count,
                        $currency.number_format((float) $row->amount, 2),
                    ])->all(),
                    'totals' => [
                        'Total',
                        (int) $byCategory->sum('count'),
                        $currency.number_format((float) $byCategory->sum('amount'), 2),
                    ],
                ],
                [
                    'heading' => 'Expenses by payment method',
                    'columns' => ['Payment method', 'Entries', 'Amount'],
                    'rows' => $byPaymentMethod->map(fn ($row) => [
                        $row->payment_method ?: '—',
                        (int) $row->count,
                        $currency.number_format((float) $row->amount, 2),
                    ])->all(),
                ],
            ],
        ];

        return $this->respond($request, [
            'by_category' => $byCategory,
            'by_payment_method' => $byPaymentMethod,
            'totals' => [
                'total_expenses' => (float) $byCategory->sum('amount'),
                'total_transactions' => (int) $byCategory->sum('count'),
            ],
        ], $export, $start, $end);
    }

    public function cashReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $incomeByPayment = DB::table('sale_payments')
            ->join('sales', 'sale_payments.sale_id', '=', 'sales.id')
            ->selectRaw('sale_payments.payment_method, SUM(sale_payments.amount) as amount, COUNT(*) as count')
            ->where('sales.business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.sale_date', $this->dateBounds($start, $end))
            ->groupBy('sale_payments.payment_method')
            ->get();

        $expenseByPayment = DB::table('expenses')
            ->selectRaw('payment_method, SUM(amount) as amount, COUNT(*) as count')
            ->where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('expense_date', $this->dateBounds($start, $end))
            ->groupBy('payment_method')
            ->get();

        $income = (float) $incomeByPayment->sum('amount');
        $expense = (float) $expenseByPayment->sum('amount');

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Cash Report',
            'sections' => [
                [
                    'heading' => 'Income by payment method',
                    'columns' => ['Payment method', 'Entries', 'Amount'],
                    'rows' => $incomeByPayment->map(fn ($row) => [
                        $row->payment_method ?: '—',
                        (int) $row->count,
                        $currency.number_format((float) $row->amount, 2),
                    ])->all(),
                    'totals' => ['Total', (int) $incomeByPayment->sum('count'), $currency.number_format($income, 2)],
                ],
                [
                    'heading' => 'Expenses by payment method',
                    'columns' => ['Payment method', 'Entries', 'Amount'],
                    'rows' => $expenseByPayment->map(fn ($row) => [
                        $row->payment_method ?: '—',
                        (int) $row->count,
                        $currency.number_format((float) $row->amount, 2),
                    ])->all(),
                    'totals' => ['Total', (int) $expenseByPayment->sum('count'), $currency.number_format($expense, 2)],
                ],
                [
                    'heading' => 'Net cash flow',
                    'columns' => ['Item', 'Amount'],
                    'rows' => [
                        ['Total income', $currency.number_format($income, 2)],
                        ['Total expenses', $currency.number_format($expense, 2)],
                        ['Net cash flow', $currency.number_format($income - $expense, 2)],
                    ],
                ],
            ],
        ];

        return $this->respond($request, [
            'income_by_payment' => $incomeByPayment,
            'expense_by_payment' => $expenseByPayment,
            'totals' => [
                'total_income' => $income,
                'total_expense' => $expense,
                'net_cash_flow' => $income - $expense,
            ],
        ], $export, $start, $end);
    }

    public function profitAndLoss(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $sales = DB::table('sales')
            ->where('business_id', $businessId)
            ->where('status', 'completed')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('sale_date', $this->dateBounds($start, $end))
            ->selectRaw('COALESCE(SUM(total), 0) as total_sales, COALESCE(SUM(gross_profit), 0) as gross_profit, COALESCE(SUM(cost_of_goods), 0) as cost_of_goods, COALESCE(SUM(tax), 0) as tax')
            ->first();

        $expenses = DB::table('expenses')
            ->where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('expense_date', $this->dateBounds($start, $end))
            ->selectRaw('COALESCE(SUM(amount), 0) as total')
            ->first();

        $grossProfit = (float) ($sales->gross_profit ?? 0);
        $otherExpenses = (float) ($expenses->total ?? 0);

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Profit & Loss',
            'sections' => [
                [
                    'heading' => 'Profit and loss statement',
                    'columns' => ['Line', 'Amount'],
                    'rows' => [
                        ['Total sales', $currency.number_format((float) ($sales->total_sales ?? 0), 2)],
                        ['Cost of goods sold', $currency.number_format((float) ($sales->cost_of_goods ?? 0), 2)],
                        ['Tax collected', $currency.number_format((float) ($sales->tax ?? 0), 2)],
                        ['Gross profit', $currency.number_format($grossProfit, 2)],
                        ['Other expenses', $currency.number_format($otherExpenses, 2)],
                        ['Net profit', $currency.number_format($grossProfit - $otherExpenses, 2)],
                    ],
                ],
            ],
        ];

        return $this->respond($request, [
            'sales' => [
                'total_sales' => (float) ($sales->total_sales ?? 0),
                'gross_profit' => $grossProfit,
                'cost_of_goods' => (float) ($sales->cost_of_goods ?? 0),
                'tax' => (float) ($sales->tax ?? 0),
            ],
            'expenses' => ['total' => $otherExpenses],
            'profit' => [
                'gross_profit' => $grossProfit,
                'other_expenses' => $otherExpenses,
                'net_profit' => $grossProfit - $otherExpenses,
            ],
        ], $export, $start, $end);
    }

    public function productMonthlyReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);
        [$start, $end] = $this->period($request);

        $rows = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
            ->selectRaw("DATE_FORMAT(sales.sale_date, '%Y-%m') as month")
            ->selectRaw('sale_items.product_id')
            ->selectRaw('sale_items.product_name')
            ->selectRaw('products.sku')
            ->selectRaw('SUM(sale_items.quantity) as quantity')
            ->selectRaw('SUM(sale_items.total) as revenue')
            ->selectRaw('SUM(sale_items.profit) as profit')
            ->selectRaw('COUNT(DISTINCT sales.id) as transactions')
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.sale_date', $this->dateBounds($start, $end))
            ->groupBy('month', 'sale_items.product_id', 'sale_items.product_name', 'products.sku')
            ->orderByDesc('month')
            ->orderByDesc('revenue')
            ->get();

        $monthlyTotals = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->selectRaw("DATE_FORMAT(sales.sale_date, '%Y-%m') as month")
            ->selectRaw('SUM(sale_items.quantity) as quantity')
            ->selectRaw('SUM(sale_items.total) as revenue')
            ->selectRaw('SUM(sale_items.profit) as profit')
            ->selectRaw('COUNT(DISTINCT sales.id) as transactions')
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.sale_date', $this->dateBounds($start, $end))
            ->groupBy('month')
            ->orderByDesc('month')
            ->get();

        $currency = $this->currencySymbol($request);

        $export = [
            'title' => 'Product Sales by Month',
            'sections' => [
                [
                    'heading' => 'Monthly totals',
                    'columns' => ['Month', 'Transactions', 'Quantity', 'Revenue', 'Profit'],
                    'rows' => $monthlyTotals->map(fn ($row) => [
                        $row->month,
                        (int) $row->transactions,
                        (float) $row->quantity,
                        $currency.number_format((float) $row->revenue, 2),
                        $currency.number_format((float) $row->profit, 2),
                    ])->all(),
                    'totals' => [
                        'Total',
                        (int) $monthlyTotals->sum('transactions'),
                        (float) $monthlyTotals->sum('quantity'),
                        $currency.number_format((float) $monthlyTotals->sum('revenue'), 2),
                        $currency.number_format((float) $monthlyTotals->sum('profit'), 2),
                    ],
                ],
                [
                    'heading' => 'Product sales by month',
                    'columns' => ['Month', 'SKU', 'Product', 'Transactions', 'Quantity', 'Revenue', 'Profit'],
                    'rows' => $rows->map(fn ($row) => [
                        $row->month,
                        $row->sku ?: '—',
                        $row->product_name,
                        (int) $row->transactions,
                        (float) $row->quantity,
                        $currency.number_format((float) $row->revenue, 2),
                        $currency.number_format((float) $row->profit, 2),
                    ])->all(),
                ],
            ],
        ];

        return $this->respond($request, [
            'monthly_totals' => $monthlyTotals->map(fn ($row) => [
                'month' => $row->month,
                'transactions' => (int) $row->transactions,
                'quantity' => (float) $row->quantity,
                'revenue' => (float) $row->revenue,
                'profit' => (float) $row->profit,
            ])->values(),
            'products' => $rows->map(fn ($row) => [
                'month' => $row->month,
                'product_id' => $row->product_id,
                'product_name' => $row->product_name,
                'sku' => $row->sku,
                'transactions' => (int) $row->transactions,
                'quantity' => (float) $row->quantity,
                'revenue' => (float) $row->revenue,
                'profit' => (float) $row->profit,
            ])->values(),
            'totals' => [
                'total_transactions' => (int) $monthlyTotals->sum('transactions'),
                'total_quantity' => (float) $monthlyTotals->sum('quantity'),
                'total_revenue' => (float) $monthlyTotals->sum('revenue'),
                'total_profit' => (float) $monthlyTotals->sum('profit'),
            ],
        ], $export, $start, $end);
    }

    public function comparisonReport(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->scope($request);

        $metrics = function (Carbon $start, Carbon $end) use ($businessId, $branchId): array {
            $row = DB::table('sales')
                ->where('business_id', $businessId)
                ->where('status', 'completed')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->whereBetween('sale_date', $this->dateBounds($start, $end))
                ->selectRaw('COALESCE(SUM(total), 0) as total_sales, COUNT(*) as total_transactions, COALESCE(SUM(gross_profit), 0) as gross_profit')
                ->first();

            $expenses = (float) DB::table('expenses')
                ->where('business_id', $businessId)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->whereBetween('expense_date', $this->dateBounds($start, $end))
                ->sum('amount');

            $transactions = (int) ($row->total_transactions ?? 0);
            $totalSales = (float) ($row->total_sales ?? 0);
            $grossProfit = (float) ($row->gross_profit ?? 0);

            return [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'total_sales' => $totalSales,
                'total_transactions' => $transactions,
                'gross_profit' => $grossProfit,
                'expenses' => $expenses,
                'net_profit' => $grossProfit - $expenses,
                'avg_order_value' => $transactions > 0 ? round($totalSales / $transactions, 2) : 0.0,
            ];
        };

        $growth = function (array $current, array $previous): array {
            $change = fn (float $now, float $before): float => $before > 0
                ? round((($now - $before) / $before) * 100, 1)
                : ($now > 0 ? 100.0 : 0.0);

            return [
                'sales' => $change($current['total_sales'], $previous['total_sales']),
                'transactions' => $change((float) $current['total_transactions'], (float) $previous['total_transactions']),
                'gross_profit' => $change($current['gross_profit'], $previous['gross_profit']),
                'expenses' => $change($current['expenses'], $previous['expenses']),
                'net_profit' => $change($current['net_profit'], $previous['net_profit']),
                'avg_order_value' => $change($current['avg_order_value'], $previous['avg_order_value']),
            ];
        };

        // Daily: today against yesterday.
        $today = $metrics(now()->startOfDay(), now()->endOfDay());
        $yesterday = $metrics(now()->subDay()->startOfDay(), now()->subDay()->endOfDay());

        // Weekly: this week so far against the same days last week.
        $thisWeek = $metrics(now()->startOfWeek(), now()->endOfDay());
        $lastWeek = $metrics(now()->subWeek()->startOfWeek(), now()->subWeek()->endOfDay());

        // Monthly: this month so far against the same days last month.
        $thisMonth = $metrics(now()->startOfMonth(), now()->endOfDay());
        $lastMonth = $metrics(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfDay());

        // Rolling three months against the three months before that.
        $lastThreeMonths = $metrics(now()->subMonthsNoOverflow(3)->startOfDay(), now()->endOfDay());
        $previousThreeMonths = $metrics(
            now()->subMonthsNoOverflow(6)->startOfDay(),
            now()->subMonthsNoOverflow(3)->subDay()->endOfDay(),
        );

        $dodGrowth = $growth($today, $yesterday);
        $wowGrowth = $growth($thisWeek, $lastWeek);
        $momGrowth = $growth($thisMonth, $lastMonth);
        $threeMonthGrowth = $growth($lastThreeMonths, $previousThreeMonths);

        $currency = $this->currencySymbol($request);

        $comparisons = [
            'daily' => [
                'label' => 'Today vs yesterday',
                'current' => $today,
                'previous' => $yesterday,
                'growth' => $dodGrowth,
            ],
            'weekly' => [
                'label' => 'This week vs last week',
                'current' => $thisWeek,
                'previous' => $lastWeek,
                'growth' => $wowGrowth,
            ],
            'monthly' => [
                'label' => 'This month vs last month',
                'current' => $thisMonth,
                'previous' => $lastMonth,
                'growth' => $momGrowth,
            ],
            'three_months' => [
                'label' => 'Last 3 months vs previous 3 months',
                'current' => $lastThreeMonths,
                'previous' => $previousThreeMonths,
                'growth' => $threeMonthGrowth,
            ],
        ];

        $sections = [];
        foreach ($comparisons as $comparison) {
            $current = $comparison['current'];
            $previous = $comparison['previous'];
            $changes = $comparison['growth'];

            $sections[] = [
                'heading' => $comparison['label'].' ('.$current['start_date'].' to '.$current['end_date'].')',
                'columns' => ['Metric', 'Current period', 'Previous period', 'Change'],
                'rows' => [
                    [
                        'Total sales',
                        $currency.number_format($current['total_sales'], 2),
                        $currency.number_format($previous['total_sales'], 2),
                        $changes['sales'].'%',
                    ],
                    [
                        'Transactions',
                        $current['total_transactions'],
                        $previous['total_transactions'],
                        $changes['transactions'].'%',
                    ],
                    [
                        'Gross profit',
                        $currency.number_format($current['gross_profit'], 2),
                        $currency.number_format($previous['gross_profit'], 2),
                        $changes['gross_profit'].'%',
                    ],
                    [
                        'Expenses',
                        $currency.number_format($current['expenses'], 2),
                        $currency.number_format($previous['expenses'], 2),
                        $changes['expenses'].'%',
                    ],
                    [
                        'Net profit',
                        $currency.number_format($current['net_profit'], 2),
                        $currency.number_format($previous['net_profit'], 2),
                        $changes['net_profit'].'%',
                    ],
                    [
                        'Average order value',
                        $currency.number_format($current['avg_order_value'], 2),
                        $currency.number_format($previous['avg_order_value'], 2),
                        $changes['avg_order_value'].'%',
                    ],
                ],
            ];
        }

        $export = [
            'title' => 'Period Comparison',
            'sections' => $sections,
        ];

        return $this->respond($request, [
            'comparisons' => $comparisons,
            // Flat keys kept for older clients of this endpoint.
            'today' => $today,
            'yesterday' => $yesterday,
            'dod_growth' => $dodGrowth,
            'this_week' => $thisWeek,
            'last_week' => $lastWeek,
            'wow_growth' => $wowGrowth,
            'this_month' => $thisMonth,
            'last_month' => $lastMonth,
            'mom_growth' => $momGrowth,
            'last_three_months' => $lastThreeMonths,
            'previous_three_months' => $previousThreeMonths,
            'three_month_growth' => $threeMonthGrowth,
        ], $export);
    }
}

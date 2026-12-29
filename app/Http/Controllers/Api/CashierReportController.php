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

class CashierReportController extends Controller
{
    public function __construct(private readonly ReportExporter $exporter) {}

    public function index(Request $request): JsonResponse|Response|StreamedResponse
    {
        [$businessId, $branchId] = $this->resolveScope($request);

        $start = Carbon::parse($request->input('start_date', now()->subDays(30)->toDateString()))->startOfDay();
        $end = Carbon::parse($request->input('end_date', now()->toDateString()))->endOfDay();

        $rows = DB::table('sales')
            ->selectRaw(
                'COALESCE(users.name, sales.cashier_name) as cashier_name, '.
                'COUNT(*) as total_transactions, '.
                'SUM(sales.total) as total_sales, '.
                'COALESCE(SUM(sales.total) / NULLIF(COUNT(*), 0), 0) as avg_sales'
            )
            ->join('users', 'sales.user_id', '=', 'users.id', 'left')
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.sale_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->groupBy('users.name', 'sales.cashier_name')
            ->orderByDesc('total_sales')
            ->get();

        $format = strtolower((string) $request->query('format', ''));

        if ($format === 'csv' || $format === 'pdf') {
            $currency = $request->user()->business?->currency_symbol ?: '₦';

            $report = [
                'title' => 'Cashier Performance Report',
                'sections' => [
                    [
                        'heading' => 'Sales by cashier',
                        'columns' => ['Cashier', 'Transactions', 'Total sales', 'Average sale'],
                        'rows' => $rows->map(fn ($row) => [
                            $row->cashier_name ?: 'Unknown',
                            (int) $row->total_transactions,
                            $currency.number_format((float) $row->total_sales, 2),
                            $currency.number_format((float) $row->avg_sales, 2),
                        ])->all(),
                        'totals' => [
                            'Total',
                            (int) $rows->sum('total_transactions'),
                            $currency.number_format((float) $rows->sum('total_sales'), 2),
                            '',
                        ],
                    ],
                ],
            ];

            $business = Business::findOrFail($request->user()->business_id);

            $branchName = $branchId
                ? Branch::where('business_id', $businessId)->find($branchId)?->name
                : null;

            $meta = $this->exporter->meta($business, $start, $end, $branchName);

            return $format === 'csv'
                ? $this->exporter->csv($report, $meta)
                : $this->exporter->pdf($report, $business, $meta);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'cashier_performance' => $rows,
                'total_cashiers' => $rows->count(),
                'totals' => [
                    'total_sales' => (float) $rows->sum('total_sales'),
                    'total_transactions' => (int) $rows->sum('total_transactions'),
                ],
            ],
        ]);
    }

    /**
     * @return array{0: int, 1: int|null}
     */
    private function resolveScope(Request $request): array
    {
        $user = $request->user();
        $businessId = (int) $user->business_id;

        $branchId = $user->canViewAllBranches()
            ? ($request->filled('branch_id') ? (int) $request->branch_id : null)
            : $user->branch_id;

        return [$businessId, $branchId ? (int) $branchId : null];
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Business;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ComputeCashierPerformance extends Command
{
    protected $signature = 'reports:cashier-performance
                            {--start= : Start date for the report window}
                            {--end= : End date for the report window}
                            {--business= : Business ID to report on}';

    protected $description = 'Compute cashier performance totals from sales rows.';

    public function handle(): int
    {
        $businessId = $this->option('business') !== null
            ? (int) $this->option('business')
            : null;

        if ($businessId === null) {
            $this->error('Please pass --business=<id>. Without a business scope the command is ambiguous.');

            return self::FAILURE;
        }

        $business = Business::find($businessId);

        if ($business === null) {
            $this->error("No business found for id {$businessId}.");

            return self::FAILURE;
        }

        $start = $this->parseDate($this->option('start'), now()->subDays(30)->toDateString());
        $end = $this->parseDate($this->option('end'), now()->toDateString());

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
            ->whereBetween('sales.sale_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('users.name', 'sales.cashier_name')
            ->orderByDesc('total_sales')
            ->get();

        if ($rows->isEmpty()) {
            $this->info("No completed sales for business #{$businessId} between {$start->toDateString()} and {$end->toDateString()}.");

            return self::SUCCESS;
        }

        $this->table(
            ['Cashier', 'Transactions', 'Total sales', 'Avg sales'],
            $rows->map(fn (array $row) => [
                $row['cashier_name'],
                (int) $row['total_transactions'],
                number_format((float) $row['total_sales'], 2),
                number_format((float) $row['avg_sales'], 2),
            ])
        );

        $this->info(sprintf(
            'Cashiers: %d. Total transactions: %d. Total sales: %s.',
            $rows->count(),
            (int) $rows->sum('total_transactions'),
            number_format((float) $rows->sum('total_sales'), 2)
        ));

        return self::SUCCESS;
    }

    private function parseDate(?string $value, string $default): Carbon
    {
        if ($value === null || $value === '') {
            return Carbon::parse($default);
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            $this->error("Invalid date '{$value}'. Using default {$default}.");

            return Carbon::parse($default);
        }
    }
}

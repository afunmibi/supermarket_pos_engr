<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InitializeStats extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stats:initialize';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Initialize and reset all stats cards by clearing historical test transactions';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->warn('Initializing all stats cards to start fresh from the beginning...');

        $tablesToClear = [
            'sale_items',
            'sale_payments',
            'sales_return_items',
            'sales_returns',
            'customer_payments',
            'sales',
            'expenses',
            'purchase_items',
            'purchases',
            'supplier_payments',
            'stock_transfer_items',
            'stock_transfers',
            'stock_adjustments',
            'inventory_movements',
            'cash_transactions',
            'cash_sessions',
            'branch_messages',
        ];

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        $cleared = [];
        foreach ($tablesToClear as $table) {
            if (Schema::hasTable($table)) {
                $count = DB::table($table)->count();
                DB::table($table)->truncate();
                $cleared[] = [$table, $count];
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        // Reset opening balances on customers and suppliers to zero
        $updatedCustomers = Customer::where('opening_balance', '!=', 0)->update(['opening_balance' => 0]);
        $updatedSuppliers = Supplier::where('opening_balance', '!=', 0)->update(['opening_balance' => 0]);

        // Flush application cache so stats reflect immediately
        Cache::flush();

        $this->info('Transaction tables cleared:');
        $this->table(['Table', 'Rows Cleared'], $cleared);

        $this->info("Reset opening balances for {$updatedCustomers} customer(s) and {$updatedSuppliers} supplier(s).");
        $this->info('Application cache flushed successfully.');
        $this->info('All stats cards are now initialized for a clean start!');

        return self::SUCCESS;
    }
}

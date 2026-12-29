<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Every branch office gets its Moniepoint account straight away, so money
     * has somewhere to land from the day the branch opens.
     */
    public function up(): void
    {
        $branches = DB::table('branches')->orderByDesc('is_default')->get();
        $now = now();

        foreach ($branches as $branch) {
            $exists = DB::table('bank_accounts')
                ->where('branch_id', $branch->id)
                ->where('bank_name', 'Moniepoint')
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('bank_accounts')->insert([
                'business_id' => $branch->business_id,
                'branch_id' => $branch->id,
                'bank_name' => 'Moniepoint',
                'account_name' => $branch->name,
                'account_number' => null,
                'is_primary' => ! $branch->is_default,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Branch offices are paid into Moniepoint only.
        $branchIds = DB::table('branches')->where('is_default', false)->pluck('id');

        DB::table('bank_accounts')
            ->whereIn('branch_id', $branchIds)
            ->where('bank_name', '!=', 'Moniepoint')
            ->delete();
    }

    /**
     * The accounts are business data, so nothing to undo.
     */
    public function down(): void
    {
        //
    }
};

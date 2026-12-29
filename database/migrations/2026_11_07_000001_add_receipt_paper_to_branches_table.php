<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('branches', 'receipt_paper')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->string('receipt_paper', 10)->default('58')->after('is_active');
            });
        }

        // Set Main Office / Head Office to permanent 58mm printer
        DB::table('branches')
            ->where('is_default', true)
            ->update(['receipt_paper' => '58']);

        // Set D'Wine Affairs and all branch outlets to permanent 80mm printer
        DB::table('branches')
            ->where('is_default', false)
            ->update(['receipt_paper' => '80']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('receipt_paper');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('debtor_name')->nullable()->after('payment_status');
            $table->string('debtor_phone')->nullable()->after('debtor_name');
            $table->text('credit_reason')->nullable()->after('debtor_phone');
            $table->date('promised_payment_date')->nullable()->after('credit_reason');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn([
                'debtor_name',
                'debtor_phone',
                'credit_reason',
                'promised_payment_date',
            ]);
        });
    }
};

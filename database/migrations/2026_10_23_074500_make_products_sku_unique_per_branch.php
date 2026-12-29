<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SKUs are branch-local: receiving a stock transfer must be able to
     * register the sender's product in its own outlet using the same SKU,
     * which the old table-global unique index forbade.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique('products_sku_unique');
            $table->unique(['business_id', 'branch_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique(['business_id', 'branch_id', 'sku']);
            $table->unique('sku');
        });
    }
};

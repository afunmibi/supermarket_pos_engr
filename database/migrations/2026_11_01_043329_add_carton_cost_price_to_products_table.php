<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Head Office buys a product by the carton and sells it as a carton, a
     * three-piece pack or a single piece. The carton cost is the figure the
     * administrator types; the per-piece and three-piece costs are derived
     * from it. Keeping it beside `cost_price` means existing reports that read
     * the per-piece cost keep working unchanged.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('carton_cost_price', 15, 2)
                ->nullable()
                ->after('cost_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('carton_cost_price');
        });
    }
};

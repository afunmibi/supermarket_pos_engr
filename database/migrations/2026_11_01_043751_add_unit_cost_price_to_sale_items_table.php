<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The cost of the unit that was actually sold (one piece, a three-piece
     * pack or a carton). `cost_price` stays the per-piece cost so existing
     * reports keep working, while this snapshot answers "what did that carton
     * cost us?" even after the carton cost or size changes.
     */
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('unit_cost_price', 15, 2)
                ->nullable()
                ->after('cost_price');
        });

        // Historical rows were sold in the product's stock unit, so one sold
        // unit carried one piece's cost.
        DB::table('sale_items')->update([
            'unit_cost_price' => DB::raw('cost_price'),
        ]);
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('unit_cost_price');
        });
    }
};

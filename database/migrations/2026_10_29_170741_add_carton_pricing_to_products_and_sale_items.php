<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drinks can be sold as one piece, a three-piece pack or a full carton.
     *
     * Stock is always counted in pieces. `pieces_per_carton` says how many
     * pieces make a carton; the two prices are the explicit prices for the
     * three-piece pack and the carton. A product without these columns keeps
     * the old behaviour where its unit is its stock unit.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('pieces_per_carton')->nullable()->after('unit');
            $table->decimal('three_piece_price', 15, 2)->nullable()->after('wholesale_price');
            $table->decimal('carton_price', 15, 2)->nullable()->after('three_piece_price');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('sell_unit', 20)->default('piece')->after('quantity');
            $table->unsignedInteger('pieces_per_unit')->default(1)->after('sell_unit');
            $table->unsignedInteger('stock_quantity')->default(0)->after('pieces_per_unit');
        });

        // Existing sales were made in the product's own stock unit, so one
        // sold unit was one stock unit. Backfill that before anything reads
        // the new column, otherwise old sales would look like zero pieces.
        DB::table('sale_items')->update([
            'stock_quantity' => DB::raw('quantity'),
        ]);
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['sell_unit', 'pieces_per_unit', 'stock_quantity']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['pieces_per_carton', 'three_piece_price', 'carton_price']);
        });
    }
};

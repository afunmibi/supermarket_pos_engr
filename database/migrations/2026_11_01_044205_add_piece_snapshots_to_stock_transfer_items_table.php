<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A transfer line records how the product was packed when it left the
     * sending branch. `quantity` is always pieces, but keeping the carton size
     * and the carton cost on the line means a later price edit or a change to
     * `pieces_per_carton` cannot rewrite what was actually moved.
     */
    public function up(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->unsignedInteger('pieces_per_carton')->nullable()->after('quantity');
            $table->unsignedInteger('total_pieces')->default(0)->after('pieces_per_carton');
            $table->decimal('carton_cost_price', 15, 2)->nullable()->after('cost_price');
        });

        DB::table('stock_transfer_items')->update([
            'total_pieces' => DB::raw('quantity'),
        ]);
    }

    public function down(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn(['pieces_per_carton', 'total_pieces', 'carton_cost_price']);
        });
    }
};

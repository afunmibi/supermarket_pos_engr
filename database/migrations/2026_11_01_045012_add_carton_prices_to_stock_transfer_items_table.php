<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The 3-piece and carton prices at the moment the stock left the sending
     * branch. The receiving branch uses these snapshots to set up its own
     * catalogue, so a later head-office price change cannot alter a transfer
     * that has already happened.
     */
    public function up(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->decimal('three_piece_price', 15, 2)->nullable()->after('selling_price');
            $table->decimal('carton_price', 15, 2)->nullable()->after('three_piece_price');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn(['three_piece_price', 'carton_price']);
        });
    }
};

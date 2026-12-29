<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'six_piece_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('six_piece_price', 15, 2)->nullable()->after('three_piece_price');
            });
        }

        if (!Schema::hasColumn('stock_transfer_items', 'six_piece_price')) {
            Schema::table('stock_transfer_items', function (Blueprint $table) {
                $table->decimal('six_piece_price', 15, 2)->nullable()->after('three_piece_price');
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('six_piece_price');
        });

        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn('six_piece_price');
        });
    }
};

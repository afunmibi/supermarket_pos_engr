<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('payment_method', 50)->default('cash')->change();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->string('payment_method', 50)->nullable()->default(null)->change();
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->string('payment_method', 50)->default('cash')->change();
        });

        Schema::table('customer_payments', function (Blueprint $table) {
            $table->string('payment_method', 50)->default('cash')->change();
        });

        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->string('payment_method', 50)->default('cash')->change();
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('type', 50)->default('adjustment')->change();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'pos', 'card'])->default('cash')->change();
        });
        Schema::table('purchases', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'pos', 'card', 'credit', 'mixed'])->default('cash')->change();
        });
        Schema::table('sale_payments', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'pos', 'card', 'credit', 'mixed'])->default('cash')->change();
        });
        Schema::table('customer_payments', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'pos', 'card'])->default('cash')->change();
        });
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'pos', 'card'])->default('cash')->change();
        });
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->enum('type', ['purchase', 'sale', 'return', 'adjustment', 'transfer_in', 'transfer_out', 'damaged', 'opening', 'write_off'])->default('adjustment')->change();
        });
    }
};

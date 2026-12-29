<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('logo')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('currency')->default('NGN');
            $table->string('currency_symbol')->default('₦');
            $table->string('tax_name')->nullable();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('tax_enabled')->default(false);
            $table->string('receipt_footer')->nullable();
            $table->string('invoice_prefix')->default('INV-');
            $table->string('receipt_prefix')->default('RCP-');
            $table->integer('low_stock_threshold')->default(10);
            $table->boolean('allow_negative_stock')->default(false);
            $table->string('default_price_mode')->default('selling');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};

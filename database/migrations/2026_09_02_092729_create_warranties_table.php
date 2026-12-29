<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained()->onDelete('cascade');
            $table->foreignId('branch_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('product_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('customer_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('sale_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('sale_item_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('product_serial_number_id')->nullable()->constrained()->onDelete('set null');
            $table->string('serial_number')->nullable();
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_expiry_date')->nullable();
            $table->integer('warranty_months')->nullable();
            $table->string('status')->default('active'); // active, expired, claimed
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['serial_number', 'warranty_expiry_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranties');
    }
};

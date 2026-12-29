<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stock transfer is a two step movement: the sending branch reserves the
 * stock when it dispatches, and the receiving branch settles it when the
 * delivery arrives. Until the receiver confirms, the transfer stays in
 * `pending_receiver` and the goods are not yet part of the branch's stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->onDelete('cascade');
            $table->string('reference')->unique();
            $table->foreignId('sending_branch_id')->constrained('branches')->onDelete('cascade');
            $table->foreignId('receiving_branch_id')->constrained('branches')->onDelete('cascade');
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('pending_receiver')->index();
            $table->decimal('total_value', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('receiver_note')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['receiving_branch_id', 'status']);
            $table->index(['sending_branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};

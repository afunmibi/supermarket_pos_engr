<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            // The conversation is identified by the branch it belongs to: the
            // head office and a branch office share one thread.
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'branch_id', 'created_at']);
            $table->index(['branch_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_messages');
    }
};

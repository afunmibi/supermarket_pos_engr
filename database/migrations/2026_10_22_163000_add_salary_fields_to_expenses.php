<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->boolean('is_salary')->after('reference')->default(false);
            $table->string('employee_name')->after('is_salary')->nullable();
            $table->text('salary_notes')->after('employee_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['is_salary', 'employee_name', 'salary_notes']);
        });
    }
};

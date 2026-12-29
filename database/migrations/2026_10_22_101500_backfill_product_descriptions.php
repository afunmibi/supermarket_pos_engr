<?php

use App\CatalogueDescriptions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fill the blank descriptions on products that were created before the
     * catalogue copy existed.
     */
    public function up(): void
    {
        foreach (CatalogueDescriptions::products() as $name => $description) {
            DB::table('products')
                ->where('name', $name)
                ->where(function ($query) {
                    $query->whereNull('description')->orWhere('description', '');
                })
                ->update(['description' => $description]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};

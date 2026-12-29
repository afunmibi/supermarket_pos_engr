<?php

use App\CatalogueDescriptions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fill the blank descriptions on categories and brands that were created before the
     * catalogue copy existed.
     */
    public function up(): void
    {
        $this->applyDescriptions('categories', CatalogueDescriptions::categories());
        $this->applyDescriptions('brands', CatalogueDescriptions::brands());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  array<string, string>  $descriptions
     */
    private function applyDescriptions(string $table, array $descriptions): void
    {
        foreach ($descriptions as $name => $description) {
            DB::table($table)
                ->where('name', $name)
                ->where(function ($query) {
                    $query->whereNull('description')->orWhere('description', '');
                })
                ->update(['description' => $description]);
        }
    }
};

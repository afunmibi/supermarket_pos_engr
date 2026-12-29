<?php

use App\CatalogueDescriptions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Give every catalogue row a description so no table shows a blank cell.
     *
     * The seeded groups keep their hand written copy. Anything the user added
     * later is described from its own name, category and brand.
     */
    public function up(): void
    {
        $this->fillExpenseCategories();
        $this->fillCategories();
        $this->fillBrands();
        $this->fillProducts();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }

    private function fillExpenseCategories(): void
    {
        foreach (CatalogueDescriptions::expenseCategories() as $name => $description) {
            DB::table('expense_categories')
                ->where('name', $name)
                ->where(fn ($query) => $query->whereNull('description')->orWhere('description', ''))
                ->update(['description' => $description]);
        }
    }

    private function fillCategories(): void
    {
        $categories = DB::table('categories')
            ->whereNull('deleted_at')
            ->where(fn ($query) => $query->whereNull('description')->orWhere('description', ''))
            ->get(['id', 'name']);

        foreach ($categories as $category) {
            DB::table('categories')
                ->where('id', $category->id)
                ->update(['description' => CatalogueDescriptions::forCategory($category->name)]);
        }
    }

    private function fillBrands(): void
    {
        $brands = DB::table('brands')
            ->whereNull('deleted_at')
            ->where(fn ($query) => $query->whereNull('description')->orWhere('description', ''))
            ->get(['id', 'name']);

        foreach ($brands as $brand) {
            DB::table('brands')
                ->where('id', $brand->id)
                ->update(['description' => CatalogueDescriptions::forBrand($brand->name)]);
        }
    }

    private function fillProducts(): void
    {
        $products = DB::table('products')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
            ->whereNull('products.deleted_at')
            ->where(fn ($query) => $query->whereNull('products.description')->orWhere('products.description', ''))
            ->get([
                'products.id',
                'products.name',
                'categories.name as category_name',
                'brands.name as brand_name',
            ]);

        foreach ($products as $product) {
            DB::table('products')
                ->where('id', $product->id)
                ->update([
                    'description' => CatalogueDescriptions::forProduct(
                        $product->name,
                        $product->category_name,
                        $product->brand_name,
                    ),
                ]);
        }
    }
};

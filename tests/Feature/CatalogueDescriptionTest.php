<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Business;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class CatalogueDescriptionTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::firstOrCreate(
            ['name' => 'Catalogue Description Shop'],
            [
                'currency' => 'NGN',
                'currency_symbol' => '₦',
                'low_stock_threshold' => 5,
            ]
        );

        $this->user = User::create([
            'name' => 'Catalogue Admin',
            'email' => 'catalogue.admin@test.com',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'is_active' => true,
        ]);

        $this->user->assignRole('admin');

        $this->actingAs($this->user, 'sanctum');
    }

    public function test_a_category_saved_without_a_description_gets_one(): void
    {
        $response = $this->postJson('/api/categories', ['name' => 'Cider']);

        $response->assertStatus(201);
        $response->assertJsonPath('data.description', 'Products in the Cider group.');
    }

    public function test_a_known_category_keeps_its_catalogue_wording(): void
    {
        $response = $this->postJson('/api/categories', ['name' => 'Beer']);

        $response->assertStatus(201);
        $this->assertSame(
            'Lager, stout and premium ales sold chilled or by the crate.',
            $response->json('data.description'),
        );
    }

    public function test_clearing_a_category_description_restores_the_wording(): void
    {
        $category = Category::create([
            'business_id' => $this->business->id,
            'name' => 'Water',
            'slug' => 'water',
            'description' => 'A description the user typed.',
        ]);

        $response = $this->putJson("/api/categories/{$category->id}", [
            'description' => '',
        ]);

        $response->assertStatus(200);
        $this->assertSame(
            'Eva, Swan, Ragolis and 19 litre dispenser refill water.',
            $category->fresh()->description,
        );
    }

    public function test_a_brand_saved_without_a_description_gets_one(): void
    {
        $response = $this->postJson('/api/brands', ['name' => 'Chelsea']);

        $response->assertStatus(201);
        $response->assertJsonPath('data.description', 'Chelsea Dry Gin, a value-for-money dry gin brand.');
    }

    public function test_an_unknown_brand_gets_a_generated_description(): void
    {
        $response = $this->postJson('/api/brands', ['name' => 'Fayrouz']);

        $response->assertStatus(201);
        $response->assertJsonPath('data.description', 'Products supplied under the Fayrouz brand.');
    }

    public function test_a_product_saved_without_a_description_gets_one(): void
    {
        $category = Category::create([
            'business_id' => $this->business->id,
            'name' => 'Wine & Spirits',
            'slug' => 'wine-spirits',
            'description' => 'Gin, wine and other spirits sold by the bottle to retailers and hotels.',
        ]);

        $brand = Brand::create([
            'business_id' => $this->business->id,
            'name' => 'Chelsea',
            'slug' => 'chelsea',
            'description' => 'Chelsea Dry Gin, a value-for-money dry gin brand.',
        ]);

        $response = $this->postJson('/api/products', [
            'name' => 'Chelsea Gin Reserve 70cl',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'cost_price' => 8500,
            'selling_price' => 11000,
            'current_stock' => 10,
            'unit' => 'bottle',
            'status' => 'active',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath(
            'data.description',
            'Chelsea Gin Reserve 70cl in the Wine & Spirits range.',
        );
    }

    public function test_a_known_product_keeps_its_catalogue_wording(): void
    {
        $response = $this->postJson('/api/products', [
            'name' => 'Guinness Foreign Extra Stout 60cl',
            'cost_price' => 2300,
            'selling_price' => 3000,
            'current_stock' => 10,
            'unit' => 'bottle',
            'status' => 'active',
        ]);

        $response->assertStatus(201);
        $this->assertSame(
            'The original Irish dry stout, 60cl bottle — slow moving but high value.',
            $response->json('data.description'),
        );
    }

    public function test_expense_categories_carry_a_description(): void
    {
        $expenseCategory = ExpenseCategory::create([
            'business_id' => $this->business->id,
            'name' => 'Shop Rent',
            'description' => 'Monthly rent paid for the shop premises.',
        ]);

        $this->assertNotEmpty($expenseCategory->description);
    }

    public function test_the_catalogue_holds_no_blank_descriptions(): void
    {
        $category = Category::create([
            'business_id' => $this->business->id,
            'name' => 'Water',
            'slug' => 'water',
            'description' => 'Eva, Swan, Ragolis and 19 litre dispenser refill water.',
        ]);

        $brand = Brand::create([
            'business_id' => $this->business->id,
            'name' => 'Chelsea',
            'slug' => 'chelsea',
            'description' => 'Chelsea Dry Gin, a value-for-money dry gin brand.',
        ]);

        Product::create([
            'business_id' => $this->business->id,
            'name' => 'Cider Bottle',
            'sku' => 'CID-0001',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'description' => 'Dry cider in a 60cl bottle.',
            'cost_price' => 1000,
            'selling_price' => 1500,
            'current_stock' => 5,
        ]);

        foreach ([Category::class, Brand::class, Product::class] as $model) {
            $this->assertSame(
                0,
                $model::where(function ($query) {
                    $query->whereNull('description')->orWhere('description', '');
                })->count(),
                "{$model} rows must not have a blank description.",
            );
        }
    }
}

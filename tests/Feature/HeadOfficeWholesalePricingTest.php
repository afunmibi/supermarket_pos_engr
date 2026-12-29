<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The head office sells wholesale; the branch offices sell in pieces at the
 * retail price. The outlet's own price is used when the till does not send one,
 * and stock is never sold below it.
 */
class HeadOfficeWholesalePricingTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $branchOffice;

    protected Product $mainProduct;

    protected Product $branchProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Wholesale Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->branchOffice = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Lekki Branch',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->mainProduct = $this->makeProduct($this->mainStore, 'HO-001');
        $this->branchProduct = $this->makeProduct($this->branchOffice, 'BR-001');
    }

    public function test_the_head_office_sells_at_the_wholesale_price(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $this->mainProduct->id, 'quantity' => 2],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 340],
                ],
            ])
            ->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertEquals(340.0, (float) $sale->total);
        $this->assertEquals(170.0, (float) SaleItem::firstOrFail()->selling_price);
    }

    public function test_a_branch_sells_at_the_retail_price(): void
    {
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $this->branchProduct->id, 'quantity' => 2],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 400],
                ],
            ])
            ->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertEquals(400.0, (float) $sale->total);
        $this->assertEquals(200.0, (float) SaleItem::firstOrFail()->selling_price);
    }

    public function test_the_head_office_cannot_sell_below_the_wholesale_price(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $this->mainProduct->id, 'quantity' => 1, 'selling_price' => 150],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 150],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_branch_cannot_sell_below_the_retail_price(): void
    {
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $this->branchProduct->id, 'quantity' => 1, 'selling_price' => 150],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 150],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_the_head_office_may_still_sell_at_retail_for_a_single_item(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $this->mainProduct->id, 'quantity' => 1, 'selling_price' => 200],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 200],
                ],
            ])
            ->assertStatus(201);

        $this->assertEquals(200.0, (float) Sale::firstOrFail()->total);
    }

    public function test_a_product_without_a_wholesale_price_sells_at_retail_everywhere(): void
    {
        $product = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Single Price Drink',
            'sku' => 'HO-002',
            'cost_price' => 100,
            'selling_price' => 250,
            'wholesale_price' => null,
            'current_stock' => 10,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 250],
                ],
            ])
            ->assertStatus(201);

        $this->assertEquals(250.0, (float) Sale::firstOrFail()->total);
    }

    private function makeProduct(Branch $branch, string $sku): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Test Lager',
            'sku' => $sku,
            'cost_price' => 100,
            'selling_price' => 200,
            'wholesale_price' => 170,
            'current_stock' => 20,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function makeUser(string $role, Branch $branch): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@pricing.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

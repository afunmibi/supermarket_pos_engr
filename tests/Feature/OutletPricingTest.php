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
 * The head office sells wholesale or retail, whichever the till is set to, and
 * a branch office always sells in pieces at its own retail price. Every outlet
 * keeps its own price list, which the administrator may set branch by branch.
 */
class OutletPricingTest extends TestCase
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
            'name' => 'Outlet Pricing Business',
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

    public function test_the_head_office_can_sell_at_retail_when_the_till_asks_for_retail(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'price_mode' => 'retail',
                'items' => [['product_id' => $this->mainProduct->id, 'quantity' => 2]],
                'payments' => [['payment_method' => 'cash', 'amount' => 400]],
            ])
            ->assertStatus(201);

        $this->assertEquals(200.0, (float) SaleItem::firstOrFail()->selling_price);
        $this->assertEquals(400.0, (float) Sale::firstOrFail()->total);
    }

    public function test_the_head_office_can_sell_at_wholesale_when_the_till_asks_for_wholesale(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'price_mode' => 'wholesale',
                'items' => [['product_id' => $this->mainProduct->id, 'quantity' => 2]],
                'payments' => [['payment_method' => 'cash', 'amount' => 340]],
            ])
            ->assertStatus(201);

        $this->assertEquals(170.0, (float) SaleItem::firstOrFail()->selling_price);
        $this->assertEquals(340.0, (float) Sale::firstOrFail()->total);
    }

    public function test_a_branch_rejects_a_wholesale_request(): void
    {
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'price_mode' => 'wholesale',
                'items' => [['product_id' => $this->branchProduct->id, 'quantity' => 1]],
                'payments' => [['payment_method' => 'cash', 'amount' => 200]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price_mode']);

        $this->assertSame(0, Sale::count());
    }

    public function test_a_branch_cannot_sell_below_its_retail_price(): void
    {
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'retail',
                'items' => [['product_id' => $this->branchProduct->id, 'quantity' => 1, 'selling_price' => 170]],
                'payments' => [['payment_method' => 'cash', 'amount' => 170]],
            ])
            ->assertStatus(422);

        $this->assertSame(0, Sale::count());
    }

    public function test_an_unknown_price_mode_is_refused(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'price_mode' => 'discount',
                'items' => [['product_id' => $this->mainProduct->id, 'quantity' => 1]],
                'payments' => [['payment_method' => 'cash', 'amount' => 200]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price_mode']);
    }

    public function test_the_administrator_sets_a_different_price_for_each_outlet(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/products/{$this->mainProduct->id}/branch-prices")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.outlets');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/products/{$this->mainProduct->id}/branch-prices", [
                'prices' => [
                    [
                        'product_id' => $this->mainProduct->id,
                        'selling_price' => 220,
                        'wholesale_price' => 180,
                    ],
                    [
                        'product_id' => $this->branchProduct->id,
                        'selling_price' => 240,
                        'wholesale_price' => 0,
                    ],
                ],
            ])
            ->assertStatus(200);

        $this->assertEquals(220.0, (float) $this->mainProduct->fresh()->selling_price);
        $this->assertEquals(180.0, (float) $this->mainProduct->fresh()->wholesale_price);

        // The branch carries its own prices, independently of the head office.
        $this->assertEquals(240.0, (float) $this->branchProduct->fresh()->selling_price);
        $this->assertNull($this->branchProduct->fresh()->wholesale_price);
    }

    public function test_a_branch_manager_cannot_set_prices_for_every_outlet(): void
    {
        $manager = $this->makeUser('manager', $this->branchOffice);

        $this->actingAs($manager, 'sanctum')
            ->getJson("/api/products/{$this->branchProduct->id}/branch-prices")
            ->assertStatus(403);

        $this->actingAs($manager, 'sanctum')
            ->putJson("/api/products/{$this->branchProduct->id}/branch-prices", [
                'prices' => [
                    ['product_id' => $this->branchProduct->id, 'selling_price' => 999],
                ],
            ])
            ->assertStatus(403);
    }

    public function test_a_branch_cannot_reprice_another_outlets_product(): void
    {
        $manager = $this->makeUser('manager', $this->branchOffice);

        $this->actingAs($manager, 'sanctum')
            ->putJson("/api/products/{$this->mainProduct->id}", ['selling_price' => 50])
            ->assertStatus(404);

        $this->assertEquals(200.0, (float) $this->mainProduct->fresh()->selling_price);

        // The branch can still price its own copy.
        $this->actingAs($manager, 'sanctum')
            ->putJson("/api/products/{$this->branchProduct->id}", ['selling_price' => 260])
            ->assertStatus(200);

        $this->assertEquals(260.0, (float) $this->branchProduct->fresh()->selling_price);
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
            'email' => $role.'.'.uniqid().'@outlet.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

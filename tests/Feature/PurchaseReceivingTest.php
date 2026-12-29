<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Stock arrives under names the catalogue may not know yet, and it often
 * arrives in dribs and drabs. A purchase therefore accepts a typed product
 * name and can be topped up after it was recorded.
 */
class PurchaseReceivingTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $branch;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Purchase Receiving Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->user = User::create([
            'name' => 'Store Keeper',
            'email' => 'storekeeper@receiving.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->user->assignRole('admin');

        $this->actingAs($this->user, 'sanctum');
    }

    public function test_a_typed_product_name_is_added_to_the_catalogue(): void
    {
        $this->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [
                [
                    'product_name' => 'Fresh Palm Wine 5L',
                    'quantity' => 12,
                    'cost_price' => 800,
                    'selling_price' => 1200,
                ],
            ],
            'amount_paid' => 0,
        ])->assertStatus(201);

        $product = Product::where('name', 'Fresh Palm Wine 5L')->firstOrFail();

        $this->assertSame($this->branch->id, $product->branch_id);
        $this->assertEquals(800.0, (float) $product->cost_price);
        $this->assertEquals(1200.0, (float) $product->selling_price);
        $this->assertSame(12, $product->current_stock);
        $this->assertNotEmpty($product->sku);
        $this->assertNotEmpty($product->description);

        $purchase = Purchase::firstOrFail();
        $this->assertEquals(9600.0, (float) $purchase->total);
        $this->assertSame('pending', $purchase->status);
        $this->assertCount(1, $purchase->items);
    }

    public function test_typing_the_name_of_a_known_product_reuses_it(): void
    {
        $existing = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Trophy Lager 60cl Bottle',
            'sku' => 'TRP-001',
            'description' => 'Smooth Nigerian pale lager in a 60cl returnable bottle.',
            'cost_price' => 1500,
            'selling_price' => 2200,
            'current_stock' => 4,
            'unit' => 'bottle',
            'status' => 'active',
        ]);

        $this->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [
                ['product_name' => 'trophy lager 60cl bottle', 'quantity' => 6, 'cost_price' => 1600],
            ],
            'amount_paid' => 9600,
        ])->assertStatus(201);

        $this->assertSame(1, Product::where('name', 'like', '%Trophy Lager%')->count());
        $this->assertSame(10, $existing->fresh()->current_stock);
        $this->assertEquals(1600.0, (float) $existing->fresh()->cost_price);
    }

    public function test_more_items_can_be_added_to_a_recorded_purchase(): void
    {
        $this->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [
                ['product_name' => 'Fresh Palm Wine 5L', 'quantity' => 12, 'cost_price' => 800, 'selling_price' => 1200],
            ],
            'amount_paid' => 9600,
        ])->assertStatus(201);

        $purchase = Purchase::firstOrFail();
        $product = Product::where('name', 'Fresh Palm Wine 5L')->firstOrFail();

        $this->assertSame('completed', $purchase->status);

        $this->postJson("/api/purchases/{$purchase->id}/items", [
            'items' => [
                ['product_name' => 'Fresh Palm Wine 5L', 'quantity' => 3, 'cost_price' => 800],
            ],
        ])->assertStatus(200);

        $product->refresh();
        $purchase->refresh();

        $this->assertSame(15, $product->current_stock);
        $this->assertCount(2, $purchase->items);
        $this->assertEquals(12000.0, (float) $purchase->subtotal);
        $this->assertEquals(12000.0, (float) $purchase->total);
        $this->assertEquals(2400.0, (float) $purchase->balance);
        $this->assertSame('partially_paid', $purchase->status);
    }

    public function test_an_existing_product_can_be_received_again_on_the_same_purchase(): void
    {
        $product = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Bottled Water 75cl',
            'sku' => 'WTR-001',
            'cost_price' => 200,
            'selling_price' => 400,
            'current_stock' => 10,
            'unit' => 'bottle',
            'status' => 'active',
        ]);

        $this->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 20, 'cost_price' => 200],
            ],
            'amount_paid' => 4000,
        ])->assertStatus(201);

        $purchase = Purchase::firstOrFail();

        $this->postJson("/api/purchases/{$purchase->id}/items", [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5, 'cost_price' => 210],
            ],
        ])->assertStatus(200);

        $product->refresh();

        $this->assertSame(35, $product->current_stock);
        $this->assertEquals(210.0, (float) $product->cost_price);
        $this->assertCount(2, $purchase->fresh()->items);
    }

    public function test_a_purchase_needs_a_product_for_every_line(): void
    {
        $this->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [
                ['quantity' => 2, 'cost_price' => 500],
            ],
            'amount_paid' => 0,
        ])->assertStatus(422);

        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('products', 0);
    }
}

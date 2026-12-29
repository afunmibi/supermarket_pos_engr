<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Stock adjustments.
 *
 * This is the "I already have 20 and found 10 more" path: an adjustment adds
 * to the quantity on hand rather than replacing it.
 */
class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected User $storekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Adjustment Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->storekeeper = User::create([
            'name' => 'Musa Bello',
            'email' => 'adjust.storekeeper@stock.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $this->storekeeper->assignRole('storekeeper');
    }

    public function test_stock_is_added_to_what_is_already_there(): void
    {
        $product = $this->makeProduct(20);

        $this->actingAs($this->storekeeper, 'sanctum')
            ->postJson('/api/inventory/adjust', [
                'product_id' => $product->id,
                'quantity_change' => 10,
                'type' => 'found',
                'reason' => 'Ten crates found behind the shelf during the stock count.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        // 20 already on the shelf, 10 more found: 30 in total.
        $this->assertSame(30, $product->fresh()->current_stock);
    }

    public function test_each_adjustment_type_can_be_recorded(): void
    {
        foreach (['found', 'lost', 'damaged', 'correction'] as $type) {
            $product = $this->makeProduct(50);

            $this->actingAs($this->storekeeper, 'sanctum')
                ->postJson('/api/inventory/adjust', [
                    'product_id' => $product->id,
                    'quantity_change' => $type === 'found' ? 5 : -5,
                    'type' => $type,
                    'reason' => "Recorded as {$type}.",
                ])
                ->assertStatus(201);

            $expected = $type === 'found' ? 55 : 45;
            $this->assertSame($expected, $product->fresh()->current_stock);

            // The movement is recorded with the same type.
            $this->assertDatabaseHas('inventory_movements', [
                'product_id' => $product->id,
                'type' => $type,
            ]);
        }
    }

    public function test_a_negative_result_is_refused(): void
    {
        $product = $this->makeProduct(5);

        $this->actingAs($this->storekeeper, 'sanctum')
            ->postJson('/api/inventory/adjust', [
                'product_id' => $product->id,
                'quantity_change' => -10,
                'type' => 'lost',
                'reason' => 'More than we had.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity_change');

        $this->assertSame(5, $product->fresh()->current_stock);
    }

    public function test_a_reason_is_required(): void
    {
        $product = $this->makeProduct(20);

        $this->actingAs($this->storekeeper, 'sanctum')
            ->postJson('/api/inventory/adjust', [
                'product_id' => $product->id,
                'quantity_change' => 10,
                'type' => 'found',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_the_movement_history_shows_the_adjustment(): void
    {
        $product = $this->makeProduct(20);

        $this->actingAs($this->storekeeper, 'sanctum')
            ->postJson('/api/inventory/adjust', [
                'product_id' => $product->id,
                'quantity_change' => 10,
                'type' => 'found',
                'reason' => 'Ten crates found behind the shelf.',
            ])
            ->assertStatus(201);

        $movements = $this->actingAs($this->storekeeper, 'sanctum')
            ->getJson('/api/inventory/movements')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertCount(1, $movements);
        $this->assertSame('found', $movements[0]['type']);
        $this->assertSame(10, (int) $movements[0]['quantity']);
        $this->assertSame(30, (int) $movements[0]['new_stock']);
    }

    public function test_a_cashier_cannot_adjust_stock(): void
    {
        $product = $this->makeProduct(20);

        $cashier = User::create([
            'name' => 'Grace Uche',
            'email' => 'adjust.cashier@stock.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $cashier->assignRole('cashier');

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/inventory/adjust', [
                'product_id' => $product->id,
                'quantity_change' => 10,
                'type' => 'found',
                'reason' => 'Not allowed.',
            ])
            ->assertStatus(403);

        $this->assertSame(20, $product->fresh()->current_stock);
    }

    public function test_user_with_products_edit_permission_can_adjust_stock(): void
    {
        $product = $this->makeProduct(25);

        $productEditor = User::create([
            'name' => 'Editor Person',
            'email' => 'editor@stock.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $productEditor->givePermissionTo('products.edit');

        $this->actingAs($productEditor, 'sanctum')
            ->postJson('/api/inventory/adjust', [
                'product_id' => $product->id,
                'quantity_change' => 5,
                'type' => 'correction',
                'reason' => 'Adjusted from product edit page.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertSame(30, $product->fresh()->current_stock);
    }

    private function makeProduct(int $stock): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Test Drink',
            'sku' => 'TST-'.uniqid(),
            'cost_price' => 100,
            'selling_price' => 150,
            'current_stock' => $stock,
            'minimum_stock' => 5,
            'unit' => 'bottle',
            'status' => 'active',
        ]);
    }
}

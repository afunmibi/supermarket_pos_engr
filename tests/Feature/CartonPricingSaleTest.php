<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * A drink set up with carton pricing stores pieces but sells by one piece,
 * a three-piece pack or a full carton. Each unit has its own explicit price and
 * every sale removes the pieces that actually left the shelf.
 */
class CartonPricingSaleTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $branch;

    protected User $admin;

    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Carton Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
            'allow_negative_stock' => false,
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Leme Branch 1',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('Carton Admin', 'carton.admin@test.local', 'admin', $this->mainStore);
        $this->cashier = $this->makeUser('Carton Cashier', 'carton.cashier@test.local', 'cashier', $this->mainStore);
    }

    public function test_creating_a_carton_product_stores_explicit_prices_and_counts_stock_in_pieces(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', $this->cartonPayload())
            ->assertStatus(201)
            ->assertJsonPath('data.unit', 'pcs')
            ->assertJsonPath('data.pieces_per_carton', 12);

        $this->assertDatabaseHas('products', [
            'name' => '33 Export Lager 60cl',
            'unit' => 'pcs',
            'pieces_per_carton' => 12,
            'selling_price' => 500,
            'three_piece_price' => 1400,
            'six_piece_price' => 2700,
            'carton_price' => 5400,
            'current_stock' => 24,
        ]);
    }

    public function test_a_carton_sale_charges_the_carton_price_and_removes_pieces(): void
    {
        $product = $this->makeCartonProduct(30);

        $sale = $this->sell($product, 'carton', 2, 5400);

        $this->assertSame(6, $product->fresh()->current_stock);
        $this->assertSame(10800.0, (float) $sale->total);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'sell_unit' => 'carton',
            'pieces_per_unit' => 12,
            'stock_quantity' => 24,
            'selling_price' => 5400,
        ]);
    }

    public function test_a_three_piece_and_piece_sale_each_use_their_own_price(): void
    {
        $product = $this->makeCartonProduct(20);

        $threePieceSale = $this->sell($product, 'three_piece', 2, 1400);
        $pieceSale = $this->sell($product->fresh(), 'piece', 3, 500);

        $this->assertSame(11, $product->fresh()->current_stock);
        $this->assertSame(2800.0, (float) $threePieceSale->total);
        $this->assertSame(1500.0, (float) $pieceSale->total);
    }

    public function test_a_six_piece_sale_uses_its_own_price_and_deducts_six_pieces(): void
    {
        $product = $this->makeCartonProduct(20);

        $response = $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'semi_wholesale',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'sell_unit' => 'six_piece',
                    'selling_price' => 2700,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 5400,
                ]],
            ])
            ->assertStatus(201);

        $sale = Sale::findOrFail($response->json('data.id'));

        $this->assertSame(8, $product->fresh()->current_stock);
        $this->assertSame('semi_wholesale', $sale->sale_type);
        $this->assertSame(5400.0, (float) $sale->total);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'sell_unit' => 'six_piece',
            'pieces_per_unit' => 6,
            'stock_quantity' => 12,
            'selling_price' => 2700,
            'unit_cost_price' => 2280,
        ]);
    }

    public function test_a_carton_sale_is_refused_when_there_are_not_enough_pieces(): void
    {
        $product = $this->makeCartonProduct(5);

        $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'sell_unit' => 'carton',
                    'selling_price' => 5400,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 5400,
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed.');

        $this->assertSame(5, $product->fresh()->current_stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_legacy_product_cannot_be_sold_as_a_carton(): void
    {
        $product = $this->makeLegacyProduct(20);

        $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'sell_unit' => 'carton',
                    'selling_price' => (float) $product->selling_price,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => (float) $product->selling_price,
                ]],
            ])
            ->assertStatus(422);
    }

    public function test_voiding_a_carton_sale_returns_every_piece_to_stock(): void
    {
        $product = $this->makeCartonProduct(30);
        $sale = $this->sell($product, 'carton', 1, 5400);

        $this->assertSame(18, $product->fresh()->current_stock);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/sales/{$sale->id}/void")
            ->assertStatus(200);

        $this->assertSame(30, $product->fresh()->current_stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'sale_void',
            'quantity' => 12,
        ]);
    }

    public function test_returning_one_carton_restores_the_pieces_that_were_sold(): void
    {
        $product = $this->makeCartonProduct(30);
        $sale = $this->sell($product, 'carton', 2, 5400);

        $saleItem = $sale->items()->firstOrFail();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/sales/{$sale->id}/return", [
                'items' => [[
                    'sale_item_id' => $saleItem->id,
                    'quantity' => 1,
                ]],
                'reason' => 'One carton was damaged in transit.',
            ])
            ->assertStatus(201);

        $this->assertSame(18, $product->fresh()->current_stock);
    }

    public function test_branch_prices_keep_the_three_piece_and_carton_prices(): void
    {
        $product = $this->makeCartonProduct(30);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/products/{$product->id}/branch-prices", [
                'prices' => [[
                    'product_id' => $product->id,
                    'selling_price' => 550,
                    'three_piece_price' => 1500,
                    'six_piece_price' => 2900,
                    'carton_price' => 5800,
                    'wholesale_price' => 9999,
                ]],
            ])
            ->assertStatus(200);

        $product->refresh();

        $this->assertSame(550.0, (float) $product->selling_price);
        $this->assertSame(1500.0, (float) $product->three_piece_price);
        $this->assertSame(2900.0, (float) $product->six_piece_price);
        $this->assertSame(5800.0, (float) $product->carton_price);
        $this->assertNull($product->wholesale_price);
    }

    public function test_updating_carton_pricing_recalculates_the_piece_cost(): void
    {
        $product = $this->makeCartonProduct(30);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/products/{$product->id}", [
                'name' => $product->name,
                'carton_cost_price' => 6000,
                'pieces_per_carton' => 24,
                'selling_price' => 600,
                'three_piece_price' => 1700,
                'six_piece_price' => 3200,
                'carton_price' => 7000,
            ])
            ->assertStatus(200);

        $product->refresh();

        $this->assertSame(6000.0, (float) $product->carton_cost_price);
        $this->assertSame(24, (int) $product->pieces_per_carton);
        $this->assertSame(250.0, (float) $product->cost_price);
        $this->assertSame(600.0, (float) $product->selling_price);
        $this->assertSame(1700.0, (float) $product->three_piece_price);
        $this->assertSame(3200.0, (float) $product->six_piece_price);
        $this->assertSame(7000.0, (float) $product->carton_price);
        $this->assertNull($product->wholesale_price);
    }

    public function test_updating_only_the_retail_price_keeps_the_carton_setup(): void
    {
        $product = $this->makeCartonProduct(30);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/products/{$product->id}", [
                'name' => $product->name,
                'selling_price' => 550,
            ])
            ->assertStatus(200);

        $product->refresh();

        $this->assertSame(12, (int) $product->pieces_per_carton);
        $this->assertSame(1400.0, (float) $product->three_piece_price);
        $this->assertSame(2700.0, (float) $product->six_piece_price);
        $this->assertSame(5400.0, (float) $product->carton_price);
        $this->assertSame(550.0, (float) $product->selling_price);
        $this->assertSame(380.0, (float) $product->cost_price);
    }

    public function test_branch_manager_can_fill_carton_price_and_branch_cashier_can_sell_cartons(): void
    {
        $branchManager = $this->makeUser('Branch Manager', 'branch.manager@test.local', 'manager', $this->branch);
        $branchCashier = $this->makeUser('Branch Cashier', 'branch.cashier@test.local', 'cashier', $this->branch);

        // Starts as a plain retail-only product at the branch.
        $branchProduct = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Branch Malt Drink',
            'sku' => 'BR-MALT-001',
            'cost_price' => 400,
            'selling_price' => 500,
            'current_stock' => 24,
            'minimum_stock' => 6,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // Before the manager fills carton pricing, the cashier cannot sell it as a carton.
        $this->actingAs($branchCashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'wholesale',
                'items' => [[
                    'product_id' => $branchProduct->id,
                    'quantity' => 1,
                    'sell_unit' => 'carton',
                    'selling_price' => 5500,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 5500,
                ]],
            ])
            ->assertStatus(422);

        // The branch manager fills carton size and carton price (without needing 3-piece or 6-piece prices).
        $this->actingAs($branchManager, 'sanctum')
            ->putJson("/api/products/{$branchProduct->id}", [
                'name' => $branchProduct->name,
                'pieces_per_carton' => 12,
                'selling_price' => 500,
                'carton_price' => 5500,
                'three_piece_price' => null,
                'six_piece_price' => null,
            ])
            ->assertStatus(200);

        $branchProduct->refresh();
        $this->assertTrue($branchProduct->hasCartonPricing());
        $this->assertSame(5500.0, (float) $branchProduct->carton_price);
        $this->assertNull($branchProduct->three_piece_price);
        $this->assertNull($branchProduct->six_piece_price);

        // Now the branch cashier can sell a carton of that item.
        $response = $this->actingAs($branchCashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'wholesale',
                'items' => [[
                    'product_id' => $branchProduct->id,
                    'quantity' => 1,
                    'sell_unit' => 'carton',
                    'selling_price' => 5500,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 5500,
                ]],
            ])
            ->assertStatus(201);

        $sale = Sale::findOrFail($response->json('data.id'));
        $this->assertSame(12, $branchProduct->fresh()->current_stock);
        $this->assertSame(5500.0, (float) $sale->total);

        // Unpriced units (e.g. 3-piece pack not filled by the manager) are still refused.
        $this->actingAs($branchCashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'semi_wholesale',
                'items' => [[
                    'product_id' => $branchProduct->id,
                    'quantity' => 1,
                    'sell_unit' => 'three_piece',
                    'selling_price' => 1400,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 1400,
                ]],
            ])
            ->assertStatus(422);

        $this->assertSame(12, $branchProduct->fresh()->current_stock);
    }

    public function test_branch_manager_can_skip_wholesale_and_carton_prices_or_sell_wholesale_when_set(): void
    {
        $branchManager = $this->makeUser('Branch Manager 2', 'branch.manager2@test.local', 'manager', $this->branch);

        // Manager creates a product skipping wholesale/carton prices completely.
        $retailOnly = $this->actingAs($branchManager, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Branch Retail Only Water',
                'sku' => 'BR-WAT-001',
                'cost_price' => 150,
                'selling_price' => 250,
                'wholesale_price' => null,
                'pieces_per_carton' => 12,
                'carton_price' => null,
                'three_piece_price' => null,
                'six_piece_price' => null,
                'current_stock' => 24,
                'minimum_stock' => 6,
                'unit' => 'pcs',
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertNull($retailOnly['wholesale_price']);
        $this->assertNull($retailOnly['carton_price']);

        // Manager creates a product with wholesale price filled and sells it wholesale.
        $withWholesale = $this->actingAs($branchManager, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Branch Wholesale Soda',
                'sku' => 'BR-SODA-001',
                'cost_price' => 200,
                'selling_price' => 300,
                'wholesale_price' => 260,
                'current_stock' => 20,
                'minimum_stock' => 4,
                'unit' => 'pcs',
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAs($branchManager, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'wholesale',
                'items' => [[
                    'product_id' => $withWholesale['id'],
                    'quantity' => 5,
                    'sell_unit' => 'piece',
                    'selling_price' => 260,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 1300,
                ]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.sale_type', 'wholesale');

        $this->assertSame(15, Product::findOrFail($withWholesale['id'])->current_stock);
    }

    public function test_cashier_can_enter_a_new_customer_name_directly_at_checkout(): void
    {
        $product = $this->makeCartonProduct(10);

        $response = $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'customer_name' => 'Mrs. Adeyemi',
                'customer_phone' => '08031234567',
                'sale_type' => 'retail',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'sell_unit' => 'piece',
                    'selling_price' => 500,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 1000,
                ]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.customer.name', 'Mrs. Adeyemi')
            ->assertJsonPath('data.customer.phone', '08031234567');

        $this->assertDatabaseHas('customers', [
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Mrs. Adeyemi',
            'phone' => '08031234567',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function cartonPayload(): array
    {
        return [
            'name' => '33 Export Lager 60cl',
            'sku' => 'EXP-60-CARTON',
            'cost_price' => 380,
            'carton_cost_price' => 4560,
            'selling_price' => 500,
            'three_piece_price' => 1400,
            'six_piece_price' => 2700,
            'carton_price' => 5400,
            'pieces_per_carton' => 12,
            'current_stock' => 24,
            'minimum_stock' => 6,
            'unit' => 'carton',
        ];
    }

    private function makeCartonProduct(int $pieces): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => '33 Export Lager 60cl',
            'sku' => 'EXP-60-'.uniqid(),
            'cost_price' => 380,
            'selling_price' => 500,
            'three_piece_price' => 1400,
            'six_piece_price' => 2700,
            'carton_price' => 5400,
            'pieces_per_carton' => 12,
            'current_stock' => $pieces,
            'minimum_stock' => 6,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function makeLegacyProduct(int $pieces): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Legacy Bottle Water',
            'sku' => 'LEG-'.uniqid(),
            'cost_price' => 100,
            'selling_price' => 200,
            'current_stock' => $pieces,
            'minimum_stock' => 2,
            'unit' => 'bottle',
            'status' => 'active',
        ]);
    }

    private function sell(Product $product, string $sellUnit, int $quantity, float $price): Sale
    {
        $total = $price * $quantity;

        $response = $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'sell_unit' => $sellUnit,
                    'selling_price' => $price,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => $total,
                ]],
            ])
            ->assertStatus(201);

        return Sale::findOrFail($response->json('data.id'));
    }

    private function makeUser(string $name, string $email, string $role, Branch $branch): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

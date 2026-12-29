<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The head office sells a carton product in three modes: wholesale (a full
 * carton), semi-wholesale (three pieces) and retail (one piece). Every mode
 * uses its own price, removes the pieces that actually left the shelf and
 * stores enough on the sale line to survive later price changes.
 */
class HeadOfficeSaleModeTest extends TestCase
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
            'name' => 'Sale Mode Test Business',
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

        $this->admin = $this->makeUser('Sale Mode Admin', 'sale.mode.admin@test.local', 'admin', $this->mainStore);
        $this->cashier = $this->makeUser('Sale Mode Cashier', 'sale.mode.cashier@test.local', 'cashier', $this->mainStore);
    }

    public function test_wholesale_sells_full_cartons_at_the_carton_price(): void
    {
        $product = $this->makeCartonProduct($this->mainStore, 24);

        $sale = $this->sell($this->cashier, $product, 'wholesale', 'carton', 2, 5400);

        $this->assertSame('wholesale', $sale->sale_type);
        $this->assertSame(0, $product->fresh()->current_stock);
        $this->assertSame(10800.0, (float) $sale->total);
        $this->assertSame(9120.0, (float) $sale->cost_of_goods);

        $item = $sale->items()->firstOrFail();

        $this->assertSame('carton', $item->sell_unit);
        $this->assertSame(12, (int) $item->pieces_per_unit);
        $this->assertSame(24, (int) $item->stock_quantity);
        $this->assertSame(5400.0, (float) $item->selling_price);
        $this->assertSame(4560.0, (float) $item->unit_cost_price);
    }

    public function test_semi_wholesale_sells_three_piece_packs(): void
    {
        $product = $this->makeCartonProduct($this->mainStore, 20);

        $sale = $this->sell($this->cashier, $product, 'semi_wholesale', 'three_piece', 2, 1400);

        $this->assertSame('semi_wholesale', $sale->sale_type);
        $this->assertSame(14, $product->fresh()->current_stock);
        $this->assertSame(2800.0, (float) $sale->total);

        $item = $sale->items()->firstOrFail();

        $this->assertSame(3, (int) $item->pieces_per_unit);
        $this->assertSame(6, (int) $item->stock_quantity);
        $this->assertSame(1140.0, (float) $item->unit_cost_price);
    }

    public function test_retail_sells_one_piece_at_the_piece_price(): void
    {
        $product = $this->makeCartonProduct($this->mainStore, 10);

        $sale = $this->sell($this->cashier, $product, 'retail', 'piece', 3, 500);

        $this->assertSame('retail', $sale->sale_type);
        $this->assertSame(7, $product->fresh()->current_stock);
        $this->assertSame(1500.0, (float) $sale->total);

        $item = $sale->items()->firstOrFail();

        $this->assertSame(1, (int) $item->pieces_per_unit);
        $this->assertSame(3, (int) $item->stock_quantity);
        $this->assertSame(380.0, (float) $item->unit_cost_price);
    }

    public function test_a_sale_mode_cannot_be_mixed_with_a_different_unit(): void
    {
        $product = $this->makeCartonProduct($this->mainStore, 24);

        $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'wholesale',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'sell_unit' => 'piece',
                    'selling_price' => 500,
                ]],
                'payments' => [['payment_method' => 'cash', 'amount' => 500]],
            ])
            ->assertStatus(422);

        $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'retail',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'sell_unit' => 'carton',
                    'selling_price' => 5400,
                ]],
                'payments' => [['payment_method' => 'cash', 'amount' => 5400]],
            ])
            ->assertStatus(422);

        $this->assertSame(24, $product->fresh()->current_stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_branch_rejects_wholesale_and_semi_wholesale_sales(): void
    {
        $branchProduct = $this->makeCartonProduct($this->branch, 24);
        $branchCashier = $this->makeUser('Branch Cashier', 'branch.cashier@test.local', 'cashier', $this->branch);

        foreach (['wholesale', 'semi_wholesale'] as $saleType) {
            $this->actingAs($branchCashier, 'sanctum')
                ->postJson('/api/sales', [
                    'sale_type' => $saleType,
                    'items' => [[
                        'product_id' => $branchProduct->id,
                        'quantity' => 1,
                        'sell_unit' => $saleType === 'wholesale' ? 'carton' : 'three_piece',
                        'selling_price' => $saleType === 'wholesale' ? 5400 : 1400,
                    ]],
                    'payments' => [['payment_method' => 'cash', 'amount' => 5400]],
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['sale_type']);
        }

        // An old till that sends no sale_type must not slip a carton through.
        $this->actingAs($branchCashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [[
                    'product_id' => $branchProduct->id,
                    'quantity' => 1,
                    'sell_unit' => 'carton',
                    'selling_price' => 5400,
                ]],
                'payments' => [['payment_method' => 'cash', 'amount' => 5400]],
            ])
            ->assertStatus(422);

        $this->actingAs($branchCashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'retail',
                'items' => [[
                    'product_id' => $branchProduct->id,
                    'quantity' => 2,
                    'sell_unit' => 'piece',
                    'selling_price' => 500,
                ]],
                'payments' => [['payment_method' => 'cash', 'amount' => 1000]],
            ])
            ->assertStatus(201);

        $this->assertSame(22, $branchProduct->fresh()->current_stock);
        $this->assertSame('retail', Sale::firstOrFail()->sale_type);
    }

    public function test_a_completed_sale_keeps_its_prices_after_the_product_changes(): void
    {
        $product = $this->makeCartonProduct($this->mainStore, 10);
        $sale = $this->sell($this->cashier, $product, 'retail', 'piece', 1, 500);

        $product->update([
            'selling_price' => 700,
            'three_piece_price' => 1900,
            'six_piece_price' => 3500,
            'carton_price' => 7000,
            'carton_cost_price' => 6000,
            'cost_price' => 500,
            'pieces_per_carton' => 24,
        ]);

        $item = $sale->items()->firstOrFail();

        $this->assertSame(500.0, (float) $item->selling_price);
        $this->assertSame(380.0, (float) $item->cost_price);
        $this->assertSame(380.0, (float) $item->unit_cost_price);
        $this->assertSame(1, (int) $item->stock_quantity);
        $this->assertSame(500.0, (float) $sale->fresh()->total);
    }

    public function test_carton_pricing_requires_a_carton_cost_size_and_every_price(): void
    {
        $payload = $this->productPayload();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', array_merge($payload, ['carton_cost_price' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['carton_cost_price']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', array_merge($payload, ['pieces_per_carton' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pieces_per_carton']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', array_merge($payload, ['six_piece_price' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['six_piece_price']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', array_merge($payload, ['carton_price' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['carton_price']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', array_merge($payload, ['selling_price' => -1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['selling_price']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/products', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.pieces_per_carton', 12)
            ->assertJsonPath('data.carton_cost_price', '4560.00');

        $this->assertDatabaseHas('products', [
            'sku' => 'MODE-TEST-12',
            'cost_price' => 380,
            'carton_cost_price' => 4560,
            'pieces_per_carton' => 12,
        ]);
    }

    public function test_a_transfer_records_the_packing_snapshot_and_confirm_is_idempotent(): void
    {
        $product = $this->makeCartonProduct($this->mainStore, 24);
        $branchManager = $this->makeUser('Receiving Manager', 'receiving.manager@test.local', 'manager', $this->branch);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/stock-transfers', [
                'receiving_branch_id' => $this->branch->id,
                'notes' => 'Packed as one carton.',
                'items' => [[
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'quantity' => 12,
                    'cost_price' => 380,
                    'selling_price' => 500,
                    'unit' => 'pcs',
                ]],
            ])
            ->assertStatus(200);

        $transfer = StockTransfer::findOrFail($response->json('data.id'));
        $line = $transfer->items()->firstOrFail();

        $this->assertSame(12, (int) $line->pieces_per_carton);
        $this->assertSame(12, (int) $line->total_pieces);
        $this->assertSame(4560.0, (float) $line->carton_cost_price);
        $this->assertSame(1400.0, (float) $line->three_piece_price);
        $this->assertSame(2700.0, (float) $line->six_piece_price);
        $this->assertSame(5400.0, (float) $line->carton_price);

        // Editing the product after dispatch must not rewrite the transfer or
        // the catalogue the receiving branch is set up with.
        $product->update([
            'pieces_per_carton' => 24,
            'carton_cost_price' => 6000,
            'cost_price' => 250,
            'selling_price' => 700,
            'three_piece_price' => 1900,
            'six_piece_price' => 3500,
            'carton_price' => 7000,
        ]);

        $this->actingAs($branchManager, 'sanctum')
            ->postJson("/api/stock-transfers/{$transfer->id}/confirm")
            ->assertStatus(200);

        $received = Product::where('branch_id', $this->branch->id)
            ->where('sku', $product->sku)
            ->firstOrFail();

        $this->assertSame(12, (int) $received->current_stock);
        $this->assertSame(12, (int) $received->pieces_per_carton);
        $this->assertSame(500.0, (float) $received->selling_price);
        $this->assertSame(1400.0, (float) $received->three_piece_price);
        $this->assertSame(2700.0, (float) $received->six_piece_price);
        $this->assertSame(5400.0, (float) $received->carton_price);
        $this->assertSame(4560.0, (float) $received->carton_cost_price);

        // A second tap must not add the stock again.
        $this->actingAs($branchManager, 'sanctum')
            ->postJson("/api/stock-transfers/{$transfer->id}/confirm")
            ->assertStatus(200);

        $this->assertSame(12, (int) $received->fresh()->current_stock);
    }

    public function test_a_zero_priced_product_cannot_be_sold_at_the_main_store(): void
    {
        $product = $this->makePlainProduct($this->mainStore, 0);

        $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'retail',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'sell_unit' => 'piece',
                    'selling_price' => 500,
                ]],
                'payments' => [['payment_method' => 'cash', 'amount' => 500]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $this->assertSame(10, $product->fresh()->current_stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_zero_priced_product_cannot_be_sold_at_a_branch(): void
    {
        $product = $this->makePlainProduct($this->branch, 0);
        $branchCashier = $this->makeUser('Zero Price Branch Cashier', 'zero.price.branch@test.local', 'cashier', $this->branch);

        $this->actingAs($branchCashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'retail',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'sell_unit' => 'piece',
                    'selling_price' => 500,
                ]],
                'payments' => [['payment_method' => 'cash', 'amount' => 500]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $this->assertSame(10, $product->fresh()->current_stock);
        $this->assertDatabaseCount('sales', 0);
    }

    private function productPayload(): array
    {
        return [
            'name' => 'Mode Test Lager',
            'sku' => 'MODE-TEST-12',
            'cost_price' => 380,
            'carton_cost_price' => 4560,
            'selling_price' => 500,
            'three_piece_price' => 1400,
            'six_piece_price' => 2700,
            'carton_price' => 5400,
            'pieces_per_carton' => 12,
            'current_stock' => 24,
            'minimum_stock' => 6,
            'unit' => 'pcs',
        ];
    }

    private function makePlainProduct(Branch $branch, float $price): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Unpriced Test Item',
            'sku' => 'UNPRICED-'.uniqid(),
            'cost_price' => 100,
            'selling_price' => $price,
            'current_stock' => 10,
            'minimum_stock' => 1,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function makeCartonProduct(Branch $branch, int $pieces): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Mode Test Lager',
            'sku' => 'MODE-'.uniqid(),
            'cost_price' => 380,
            'carton_cost_price' => 4560,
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

    public function test_head_office_allows_mixed_units_in_one_sale(): void
    {
        $product1 = $this->makeCartonProduct($this->mainStore, 24);
        $product2 = $this->makeCartonProduct($this->mainStore, 20);

        $response = $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => 'mixed',
                'items' => [
                    [
                        'product_id' => $product1->id,
                        'quantity' => 1,
                        'sell_unit' => 'six_piece',
                        'selling_price' => 2800,
                    ],
                    [
                        'product_id' => $product2->id,
                        'quantity' => 2,
                        'sell_unit' => 'piece',
                        'selling_price' => 500,
                    ],
                ],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 3800,
                ]],
            ])
            ->assertStatus(201);

        $sale = Sale::findOrFail($response->json('data.id'));

        $this->assertSame('mixed', $sale->sale_type);
        $this->assertSame(3800.0, (float) $sale->total);
        $this->assertSame(18, $product1->fresh()->current_stock);
        $this->assertSame(18, $product2->fresh()->current_stock);
        $this->assertCount(2, $sale->items);

        $item1 = $sale->items()->where('product_id', $product1->id)->firstOrFail();
        $this->assertSame('six_piece', $item1->sell_unit);
        $this->assertSame(6, (int) $item1->pieces_per_unit);
        $this->assertSame(6, (int) $item1->stock_quantity);

        $item2 = $sale->items()->where('product_id', $product2->id)->firstOrFail();
        $this->assertSame('piece', $item2->sell_unit);
        $this->assertSame(1, (int) $item2->pieces_per_unit);
        $this->assertSame(2, (int) $item2->stock_quantity);
    }

    private function sell(
        User $cashier,
        Product $product,
        string $saleType,
        string $sellUnit,
        int $quantity,
        float $price,
    ): Sale {
        $response = $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'sale_type' => $saleType,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'sell_unit' => $sellUnit,
                    'selling_price' => $price,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => $price * $quantity,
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

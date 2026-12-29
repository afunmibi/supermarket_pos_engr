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
 * Stock transfers are a head-office operation.
 *
 * Only administrators may arrange one, and stock moves strictly between the
 * main store and a branch office: the head office sends stock out, or a branch
 * sends stock back. Branch-to-branch transfers are refused.
 */
class StockTransferTest extends TestCase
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
            'name' => 'Transfer Test Business',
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

        $this->mainProduct = $this->makeProduct($this->mainStore, 'DRK-HO-001', 100);
        $this->branchProduct = $this->makeProduct($this->branchOffice, 'DRK-BR-001', 10);
    }

    public function test_an_administrator_can_send_stock_from_the_head_office_to_a_branch(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->mainStore->id,
                'to_branch_id' => $this->branchOffice->id,
                'product_id' => $this->mainProduct->id,
                'quantity' => 30,
                'reason' => 'Weekend restock',
            ])
            ->assertStatus(201);

        $this->assertSame(70, $this->mainProduct->fresh()->current_stock);
        $this->assertSame(40, $this->branchProduct->fresh()->current_stock);
    }

    public function test_a_branch_can_send_stock_back_to_the_head_office(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->branchOffice->id,
                'to_branch_id' => $this->mainStore->id,
                'product_id' => $this->branchProduct->id,
                'quantity' => 4,
                'reason' => 'Returning unsold stock',
            ])
            ->assertStatus(201);

        $this->assertSame(6, $this->branchProduct->fresh()->current_stock);
        $this->assertSame(104, $this->mainProduct->fresh()->current_stock);
    }

    public function test_stock_cannot_move_directly_between_two_branch_offices(): void
    {
        $otherBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Ikeja Branch',
            'is_default' => false,
            'is_active' => true,
        ]);

        $otherProduct = $this->makeProduct($otherBranch, 'DRK-BR2-001', 5);

        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->branchOffice->id,
                'to_branch_id' => $otherBranch->id,
                'product_id' => $this->branchProduct->id,
                'quantity' => 2,
                'reason' => 'Trying to skip the head office',
            ])
            ->assertStatus(422);

        // Nothing moved.
        $this->assertSame(10, $this->branchProduct->fresh()->current_stock);
        $this->assertSame(5, $otherProduct->fresh()->current_stock);
    }

    public function test_a_branch_cashier_cannot_transfer_stock(): void
    {
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->mainStore->id,
                'to_branch_id' => $this->branchOffice->id,
                'product_id' => $this->mainProduct->id,
                'quantity' => 5,
                'reason' => 'Unauthorised',
            ])
            ->assertStatus(403);

        $this->assertSame(100, $this->mainProduct->fresh()->current_stock);
    }

    public function test_only_administrators_are_told_they_can_arrange_a_transfer(): void
    {
        // The flag drives the "New Transfer" button, so it must match the
        // server-side rule exactly. Managers and storekeepers hold
        // `inventory.adjust` but the API still refuses them.
        $admin = $this->makeUser('admin', $this->mainStore);
        $manager = $this->makeUser('manager', $this->mainStore);
        $storekeeper = $this->makeUser('storekeeper', $this->mainStore);
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/auth/user')
            ->assertStatus(200)
            ->assertJsonPath('data.user.can_transfer_stock', true);

        foreach ([$manager, $storekeeper, $cashier] as $user) {
            $this->actingAs($user, 'sanctum')
                ->getJson('/api/auth/user')
                ->assertStatus(200)
                ->assertJsonPath('data.user.can_transfer_stock', false);
        }
    }

    public function test_a_manager_cannot_transfer_stock(): void
    {
        $manager = $this->makeUser('manager', $this->mainStore);

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->mainStore->id,
                'to_branch_id' => $this->branchOffice->id,
                'product_id' => $this->mainProduct->id,
                'quantity' => 5,
                'reason' => 'Manager trying to move stock',
            ])
            ->assertStatus(403);
    }

    public function test_a_transfer_is_refused_when_the_source_lacks_stock(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->branchOffice->id,
                'to_branch_id' => $this->mainStore->id,
                'product_id' => $this->branchProduct->id,
                'quantity' => 50,
                'reason' => 'More than the branch holds',
            ])
            ->assertStatus(400);

        $this->assertSame(10, $this->branchProduct->fresh()->current_stock);
    }

    public function test_the_transfer_history_pairs_origin_with_destination(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->mainStore->id,
                'to_branch_id' => $this->branchOffice->id,
                'product_id' => $this->mainProduct->id,
                'quantity' => 12,
                'reason' => 'Restock',
            ])
            ->assertStatus(201);

        $rows = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/inventory/transfers')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertCount(1, $rows);
        $this->assertSame('Main Store', $rows[0]['from_branch_name']);
        $this->assertSame('Lekki Branch', $rows[0]['to_branch_name']);
        $this->assertSame(12, $rows[0]['quantity']);
        $this->assertSame($admin->name, $rows[0]['transferred_by']);
    }

    public function test_a_transfer_can_carry_several_products_each_spelled_out(): void
    {
        $secondProduct = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Second Drink',
            'sku' => 'DRK-HO-002',
            'cost_price' => 100,
            'selling_price' => 150,
            'current_stock' => 30,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $admin = $this->makeUser('admin', $this->mainStore);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->mainStore->id,
                'to_branch_id' => $this->branchOffice->id,
                'items' => [
                    ['product_id' => $this->mainProduct->id, 'quantity' => 10],
                    ['product_id' => $secondProduct->id, 'quantity' => 5],
                ],
                'reason' => 'Weekend restock',
            ])
            ->assertStatus(201);

        $response->assertJsonCount(2, 'data.items');
        $response->assertJsonPath('data.items.0.product_name', 'Test Drink');
        $response->assertJsonPath('data.items.1.product_name', 'Second Drink');
        $response->assertJsonPath('data.items.1.quantity', 5);

        $this->assertSame(90, $this->mainProduct->fresh()->current_stock);
        $this->assertSame(25, $secondProduct->fresh()->current_stock);
        $this->assertSame(20, $this->branchProduct->fresh()->current_stock);

        // The branch did not stock the second drink, so the catalogue entry is
        // mirrored there with the transferred stock.
        $mirrored = Product::where('branch_id', $this->branchOffice->id)
            ->where('name', 'Second Drink')
            ->firstOrFail();

        $this->assertSame(5, $mirrored->current_stock);

        $rows = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/inventory/transfers')
            ->assertStatus(200)
            ->json('data.data');

        // One transfer, one row: every product that moved shares the
        // reference and is listed on the row that carries it.
        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['line_count']);
        $this->assertSame(15, $rows[0]['quantity']);
        $this->assertEqualsCanonicalizing(
            ['Test Drink', 'Second Drink'],
            array_column($rows[0]['items'], 'product_name'),
        );

        // The details behind the row carry the stock each side ended on.
        $items = collect($rows[0]['items'])->keyBy('product_name');

        $this->assertSame(10, $items['Test Drink']['quantity']);
        $this->assertSame(90, $items['Test Drink']['from_after_stock']);
        $this->assertSame(5, $items['Second Drink']['quantity']);
        $this->assertSame(25, $items['Second Drink']['from_after_stock']);
        $this->assertSame(5, $items['Second Drink']['to_after_stock']);
    }

    public function test_a_transfer_needs_at_least_one_product(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->mainStore->id,
                'to_branch_id' => $this->branchOffice->id,
                'items' => [],
                'reason' => 'Nothing to send',
            ])
            ->assertStatus(422);

        $this->assertSame(100, $this->mainProduct->fresh()->current_stock);
    }

    public function test_a_branch_storekeeper_can_list_the_outlets_a_transfer_moves_between(): void
    {
        $storekeeper = $this->makeUser('storekeeper', $this->branchOffice);

        $this->actingAs($storekeeper, 'sanctum')
            ->getJson('/api/branches/options')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $this->mainStore->id, 'name' => 'Main Store', 'is_default' => true])
            ->assertJsonFragment(['id' => $this->branchOffice->id, 'name' => 'Lekki Branch', 'is_default' => false]);

        // A cashier cannot move stock, so they cannot read the transfer list either.
        $cashier = $this->makeUser('cashier', $this->branchOffice);

        $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/branches/options')
            ->assertStatus(403);
    }

    private function makeProduct(Branch $branch, string $sku, int $stock): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Test Drink',
            'sku' => $sku,
            'cost_price' => 100,
            'selling_price' => 150,
            'current_stock' => $stock,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function makeUser(string $role, Branch $branch): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@transfer.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

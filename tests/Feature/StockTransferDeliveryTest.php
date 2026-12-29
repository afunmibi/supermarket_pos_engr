<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * A dispatched transfer stays in `pending_receiver` until the receiving branch
 * confirms the delivery; only then does the stock become part of its catalogue.
 */
class StockTransferDeliveryTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $receivingBranch;

    protected Branch $otherBranch;

    protected StockTransfer $transfer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Delivery Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->receivingBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Leme Branch 1',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->otherBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Leme Branch 2',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->transfer = StockTransfer::create([
            'business_id' => $this->business->id,
            'reference' => 'TS-'.now()->format('Ymd').'-00001',
            'sending_branch_id' => $this->mainStore->id,
            'receiving_branch_id' => $this->receivingBranch->id,
            'status' => 'pending_receiver',
            'total_value' => 6000,
            'created_by_id' => $this->makeUser('admin', $this->mainStore)->id,
        ]);

        StockTransferItem::create([
            'stock_transfer_id' => $this->transfer->id,
            'sku' => 'EXP-60B-1',
            'product_name' => 'Export Lager 60cl Bottle',
            'quantity' => 4,
            'unit' => 'unit',
            'cost_price' => 1500,
            'selling_price' => 2000,
            'total_value' => 6000,
            'branch_id' => $this->mainStore->id,
        ]);
    }

    public function test_the_receiving_branch_confirms_the_delivery_into_its_stock(): void
    {
        $storekeeper = $this->makeUser('storekeeper', $this->receivingBranch);

        $this->actingAs($storekeeper, 'sanctum')
            ->postJson("/api/stock-transfers/{$this->transfer->id}/confirm", [
                'note' => '4 bottles received in good condition.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.receiver_note', '4 bottles received in good condition.');

        $this->transfer->refresh();

        $this->assertSame('completed', $this->transfer->status);
        $this->assertSame($storekeeper->id, $this->transfer->confirmed_by);
        $this->assertNotNull($this->transfer->confirmed_at);

        $received = Product::where('branch_id', $this->receivingBranch->id)
            ->where('sku', 'EXP-60B-1')
            ->firstOrFail();

        $this->assertSame('Export Lager 60cl Bottle', $received->name);
        $this->assertSame(4, $received->current_stock);

        $movement = InventoryMovement::where('product_id', $received->id)
            ->where('type', 'transfer_in')
            ->firstOrFail();

        $this->assertSame($this->receivingBranch->id, $movement->branch_id);
        $this->assertSame(4, $movement->quantity);
        $this->assertSame(0, $movement->previous_stock);
        $this->assertSame(4, $movement->new_stock);
    }

    public function test_a_head_office_administrator_at_the_sending_branch_cannot_confirm_the_delivery(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/stock-transfers/{$this->transfer->id}/confirm", [
                'note' => 'Checked against the packing list.',
            ])
            ->assertStatus(404);

        $this->assertSame('pending_receiver', $this->transfer->fresh()->status);
        $this->assertFalse(Product::where('branch_id', $this->receivingBranch->id)
            ->where('sku', 'EXP-60B-1')
            ->exists());
    }

    public function test_an_administrator_at_the_receiving_branch_can_confirm_the_delivery(): void
    {
        $admin = $this->makeUser('admin', $this->receivingBranch);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/stock-transfers/{$this->transfer->id}/confirm", [
                'note' => 'Received by the branch administrator.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame('completed', $this->transfer->fresh()->status);
        $this->assertSame(4, Product::where('branch_id', $this->receivingBranch->id)
            ->where('sku', 'EXP-60B-1')
            ->value('current_stock'));
    }

    public function test_the_main_store_can_send_stock_to_a_branch(): void
    {
        $admin = $this->makeUser('admin', $this->mainStore);
        $product = $this->makeProduct($this->mainStore, 'MAIN-001', 10);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/stock-transfers', [
                'sending_branch_id' => $this->mainStore->id,
                'receiving_branch_id' => $this->receivingBranch->id,
                'items' => [[
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'quantity' => 3,
                    'cost_price' => 1000,
                ]],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'pending_receiver')
            ->assertJsonPath('data.sending_branch.id', $this->mainStore->id)
            ->assertJsonPath('data.receiving_branch.id', $this->receivingBranch->id);

        $this->assertSame(7, $product->fresh()->current_stock);
        $this->assertDatabaseHas('stock_transfers', [
            'sending_branch_id' => $this->mainStore->id,
            'receiving_branch_id' => $this->receivingBranch->id,
            'status' => 'pending_receiver',
        ]);
    }

    public function test_a_branch_can_send_stock_to_another_branch(): void
    {
        $manager = $this->makeUser('manager', $this->receivingBranch);
        $product = $this->makeProduct($this->receivingBranch, 'BR-001', 8);

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/stock-transfers', [
                'sending_branch_id' => $this->receivingBranch->id,
                'receiving_branch_id' => $this->otherBranch->id,
                'items' => [[
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'quantity' => 2,
                    'cost_price' => 1200,
                ]],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'pending_receiver')
            ->assertJsonPath('data.sending_branch.id', $this->receivingBranch->id)
            ->assertJsonPath('data.receiving_branch.id', $this->otherBranch->id);

        $this->assertSame(6, $product->fresh()->current_stock);
    }

    public function test_staff_from_another_branch_cannot_confirm_the_delivery(): void
    {
        $outsider = $this->makeUser('storekeeper', $this->otherBranch);

        $this->actingAs($outsider, 'sanctum')
            ->postJson("/api/stock-transfers/{$this->transfer->id}/confirm")
            ->assertStatus(404);

        $this->assertSame('pending_receiver', $this->transfer->fresh()->status);
        $this->assertFalse(Product::where('branch_id', $this->receivingBranch->id)
            ->where('sku', 'EXP-60B-1')
            ->exists());
    }

    public function test_a_branch_cashier_can_accept_a_delivery_for_their_own_branch(): void
    {
        $cashier = $this->makeUser('cashier', $this->receivingBranch);

        $this->actingAs($cashier, 'sanctum')
            ->postJson("/api/stock-transfers/{$this->transfer->id}/confirm", [
                'note' => 'Offloaded by the cashier on duty.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame('completed', $this->transfer->fresh()->status);
        $this->assertSame(4, Product::where('branch_id', $this->receivingBranch->id)
            ->where('sku', 'EXP-60B-1')
            ->value('current_stock'));
    }

    public function test_a_cashier_cannot_raise_a_transfer(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/stock-transfers', [
                'sending_branch_id' => $this->mainStore->id,
                'receiving_branch_id' => $this->receivingBranch->id,
                'items' => [[
                    'product_id' => 1,
                    'sku' => 'EXP-60B-1',
                    'quantity' => 1,
                    'cost_price' => 1500,
                ]],
            ])
            ->assertStatus(403);
    }

    public function test_branch_staff_only_see_the_transfers_that_touch_their_branch(): void
    {
        $receivingCashier = $this->makeUser('cashier', $this->receivingBranch);

        $this->actingAs($receivingCashier, 'sanctum')
            ->getJson('/api/stock-transfers')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', $this->transfer->reference);

        $outsider = $this->makeUser('cashier', $this->otherBranch);

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/stock-transfers')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    private function makeProduct(Branch $branch, string $sku, int $stock): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Transfer Product '.$sku,
            'sku' => $sku,
            'cost_price' => 1000,
            'selling_price' => 1500,
            'current_stock' => $stock,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function makeUser(string $role, Branch $branch): User
    {
        $user = User::create([
            'name' => ucfirst($role).' '.$branch->name,
            'email' => $role.'.'.uniqid().'@delivery.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

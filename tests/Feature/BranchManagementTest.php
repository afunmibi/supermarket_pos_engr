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

class BranchManagementTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainBranch;

    protected Branch $ikejaBranch;

    protected User $admin;

    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Branch Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
            'allow_negative_stock' => false,
        ]);

        $this->mainBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->ikejaBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Ikeja Branch',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('Admin User', 'admin@branch.test', 'admin', $this->mainBranch);
        $this->cashier = $this->makeUser('Ikeja Cashier', 'cashier@branch.test', 'cashier', $this->ikejaBranch);
    }

    private function makeProduct(Branch $branch, string $sku): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Product '.$sku,
            'sku' => $sku,
            'cost_price' => 1000,
            'selling_price' => 1500,
            'current_stock' => 10,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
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

    public function test_admin_creates_a_branch_with_a_manager_cashier_and_storekeeper()
    {
        $this->actingAs($this->admin, 'sanctum');

        $response = $this->postJson('/api/branches', [
            'name' => 'Lekki Branch',
            'address' => '15 Admiralty Way, Lekki',
            'phone' => '+234 800 000 0001',
            'is_active' => true,
            'staff' => [
                ['role' => 'manager', 'name' => 'Lekki Manager', 'email' => 'lekki.manager@branch.test', 'password' => 'password123', 'phone' => '+234 800 000 0002'],
                ['role' => 'cashier', 'name' => 'Lekki Cashier', 'email' => 'lekki.cashier@branch.test', 'password' => 'password123'],
                ['role' => 'storekeeper', 'name' => 'Lekki Storekeeper', 'email' => 'lekki.storekeeper@branch.test', 'password' => 'password123'],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Lekki Branch')
            ->assertJsonPath('data.staff_count', 3)
            ->assertJsonPath('data.manager_name', 'Lekki Manager');

        $branch = Branch::where('name', 'Lekki Branch')->firstOrFail();

        $this->assertDatabaseHas('users', [
            'email' => 'lekki.cashier@branch.test',
            'branch_id' => $branch->id,
            'business_id' => $this->business->id,
        ]);

        $this->assertTrue(
            User::where('email', 'lekki.storekeeper@branch.test')->first()->hasRole('storekeeper')
        );
    }

    public function test_branch_creation_only_accepts_branch_staff_roles()
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/branches', [
            'name' => 'Invalid Staff Branch',
            'staff' => [
                ['role' => 'admin', 'name' => 'Sneaky Admin', 'email' => 'sneaky@branch.test', 'password' => 'password123'],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseMissing('branches', ['name' => 'Invalid Staff Branch']);
    }

    public function test_branch_creation_validates_staff_credentials()
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/branches', [
            'name' => 'Weak Staff Branch',
            'staff' => [
                ['role' => 'cashier', 'name' => 'Short Password', 'email' => 'cashier@branch.test', 'password' => 'short'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['staff.0.password', 'staff.0.email']);
    }

    public function test_non_admin_cannot_create_or_delete_branches()
    {
        $this->actingAs($this->cashier, 'sanctum');

        $this->postJson('/api/branches', ['name' => 'Cashier Branch'])->assertStatus(403);

        $this->deleteJson("/api/branches/{$this->ikejaBranch->id}")->assertStatus(403);
    }

    public function test_admin_sees_every_branch_while_branch_staff_see_only_their_own()
    {
        $this->actingAs($this->admin, 'sanctum');
        $this->getJson('/api/branches')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.can_manage', true)
            ->assertJsonPath('meta.business_wide', true);

        // A branch manager may view branches, but only their own.
        $manager = $this->makeUser('Ikeja Manager', 'manager@branch.test', 'manager', $this->ikejaBranch);

        $this->actingAs($manager, 'sanctum');
        $this->getJson('/api/branches')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Ikeja Branch')
            ->assertJsonPath('meta.can_manage', false);
    }

    public function test_admin_can_add_extra_staff_to_an_existing_branch()
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson("/api/branches/{$this->ikejaBranch->id}/staff", [
            'role' => 'storekeeper',
            'name' => 'New Storekeeper',
            'email' => 'new.storekeeper@branch.test',
            'password' => 'password123',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.role', 'storekeeper')
            ->assertJsonPath('data.branch_id', $this->ikejaBranch->id);

        $this->assertTrue(
            User::where('email', 'new.storekeeper@branch.test')->first()->hasRole('storekeeper')
        );
    }

    public function test_products_are_scoped_to_the_branch_that_holds_the_stock()
    {
        $mainProduct = $this->makeProduct($this->mainBranch, 'MAIN-SKU-1');
        $this->makeProduct($this->ikejaBranch, 'IKJ-SKU-1');

        $this->actingAs($this->admin, 'sanctum');
        $this->getJson('/api/products')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sku', 'MAIN-SKU-1');

        $this->getJson("/api/products?branch_id={$this->ikejaBranch->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sku', 'IKJ-SKU-1');

        $this->actingAs($this->cashier, 'sanctum');
        $this->getJson('/api/products')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sku', 'IKJ-SKU-1');

        $this->getJson("/api/products?branch_id={$this->mainBranch->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.data.0.sku', 'IKJ-SKU-1');

        $this->getJson('/api/products/search?q='.urlencode($mainProduct->name))
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_a_cashier_cannot_sell_stock_held_by_another_branch()
    {
        $mainProduct = $this->makeProduct($this->mainBranch, 'MAIN-SKU-9');

        $this->actingAs($this->cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [[
                    'product_id' => $mainProduct->id,
                    'quantity' => 1,
                    'selling_price' => (float) $mainProduct->selling_price,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => (float) $mainProduct->selling_price,
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(10, $mainProduct->fresh()->current_stock);
    }

    public function test_a_branch_with_sales_cannot_be_deleted()
    {
        Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->ikejaBranch->id,
            'user_id' => $this->cashier->id,
            'invoice_number' => 'INV-TEST-00001',
            'receipt_number' => 'RCT-TEST-00001',
            'sale_date' => now(),
            'subtotal' => 1000,
            'total' => 1000,
            'amount_paid' => 1000,
            'status' => 'completed',
            'payment_status' => 'paid',
            'cashier_name' => $this->cashier->name,
        ]);

        $this->actingAs($this->admin, 'sanctum');

        $this->deleteJson("/api/branches/{$this->ikejaBranch->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('branches', ['id' => $this->ikejaBranch->id]);
    }
}

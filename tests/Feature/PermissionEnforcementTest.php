<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The role matrix must be enforced on the API: a logged-in user may only reach
 * the endpoints their role grants, and every other request is rejected with 403.
 */
class PermissionEnforcementTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Permission Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function test_a_cashier_cannot_reach_the_staff_directory(): void
    {
        $cashier = $this->makeUser('cashier');

        $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/users')
            ->assertStatus(403);
    }

    public function test_a_cashier_cannot_delete_products(): void
    {
        $cashier = $this->makeUser('cashier');

        $this->actingAs($cashier, 'sanctum')
            ->deleteJson('/api/products/1')
            ->assertStatus(403);
    }

    public function test_a_cashier_cannot_read_reports_or_settings(): void
    {
        $cashier = $this->makeUser('cashier');

        $this->actingAs($cashier, 'sanctum')->getJson('/api/reports/sales')->assertStatus(403);
        $this->actingAs($cashier, 'sanctum')->getJson('/api/settings')->assertStatus(403);
    }

    public function test_a_storekeeper_cannot_process_a_sale(): void
    {
        $storekeeper = $this->makeUser('storekeeper');

        $this->actingAs($storekeeper, 'sanctum')
            ->postJson('/api/sales', [])
            ->assertStatus(403);
    }

    public function test_an_accountant_can_read_the_sales_report_but_cannot_manage_users(): void
    {
        $accountant = $this->makeUser('accountant');

        $this->actingAs($accountant, 'sanctum')
            ->getJson('/api/reports/sales')
            ->assertStatus(200);

        $this->actingAs($accountant, 'sanctum')
            ->getJson('/api/users')
            ->assertStatus(403);

        $this->actingAs($accountant, 'sanctum')
            ->postJson('/api/users', [])
            ->assertStatus(403);
    }

    public function test_a_manager_can_view_branches_but_cannot_create_them(): void
    {
        $manager = $this->makeUser('manager');

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/branches')
            ->assertStatus(200);

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/branches', ['name' => 'Another Branch'])
            ->assertStatus(403);
    }

    public function test_an_administrator_retains_full_access(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin, 'sanctum')->getJson('/api/users')->assertStatus(200);
        $this->actingAs($admin, 'sanctum')->getJson('/api/settings')->assertStatus(200);
        $this->actingAs($admin, 'sanctum')->getJson('/api/reports/sales')->assertStatus(200);
        $this->actingAs($admin, 'sanctum')->getJson('/api/branches')->assertStatus(200);
    }

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@perm.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

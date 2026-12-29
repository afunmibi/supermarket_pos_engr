<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The auth payload drives what the UI shows.
 *
 * The sidebar and the route guards read the permissions carried by the signed
 * in user's roles. If the payload omits them, non-admin staff appear to have
 * no access at all and every page bounces them back to the dashboard.
 */
class AuthPayloadTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Auth Payload Store',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function test_the_login_payload_lists_the_permissions_granted_by_each_role(): void
    {
        $cashier = $this->makeUser('cashier');

        $response = $this->postJson('/api/auth/login', [
            'email' => $cashier->email,
            'password' => 'password123',
        ])->assertStatus(200);

        $user = $response->json('data.user');

        $this->assertSame('cashier', $user['roles'][0]['name']);

        $rolePermissions = array_column($user['roles'][0]['permissions'], 'name');

        $this->assertContains('pos.access', $rolePermissions);
        $this->assertContains('pos.process_sale', $rolePermissions);
        $this->assertContains('dashboard.view', $rolePermissions);

        // A cashier must not be handed staff-management rights.
        $this->assertNotContains('users.view', $rolePermissions);
        $this->assertNotContains('settings.view', $rolePermissions);
    }

    public function test_the_authenticated_user_endpoint_returns_the_same_permissions(): void
    {
        $cashier = $this->makeUser('cashier');

        $token = $this->postJson('/api/auth/login', [
            'email' => $cashier->email,
            'password' => 'password123',
        ])->json('data.token');

        $user = $this->withToken($token)
            ->getJson('/api/auth/user')
            ->assertStatus(200)
            ->json('data.user');

        $rolePermissions = array_column($user['roles'][0]['permissions'], 'name');

        $this->assertContains('pos.access', $rolePermissions);
        $this->assertContains('products.view', $rolePermissions);
    }

    public function test_an_administrator_receives_every_permission(): void
    {
        $admin = $this->makeUser('admin');

        $user = $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertStatus(200)->json('data.user');

        $rolePermissions = array_column($user['roles'][0]['permissions'], 'name');

        $this->assertContains('users.view', $rolePermissions);
        $this->assertContains('settings.edit', $rolePermissions);
        $this->assertContains('sales.void', $rolePermissions);
    }

    public function test_the_payload_exposes_the_main_store_flag(): void
    {
        $cashier = $this->makeUser('cashier');

        $user = $this->postJson('/api/auth/login', [
            'email' => $cashier->email,
            'password' => 'password123',
        ])->assertStatus(200)->json('data.user');

        $this->assertTrue($user['is_main_store']);
    }

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@payload.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

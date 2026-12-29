<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Hiring, editing and firing a staff member.
 *
 * The owner can create an account for any outlet, move it between outlets,
 * reset its password, and deactivate it. Deactivation must take effect
 * immediately — a fired staff member cannot keep using the token that is still
 * sitting in their browser.
 */
class StaffLifecycleTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $outlet;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Staff Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->outlet = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Leme Branch 1',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Owner',
            'email' => 'owner@staff.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');
    }

    public function test_a_fired_staff_member_cannot_keep_using_their_existing_token(): void
    {
        $staff = $this->makeStaff('fired@staff.test');
        $token = $staff->createToken('pos-browser')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/user')
            ->assertOk();

        // The owner fires them.
        $staff->update(['is_active' => false]);
        $this->assertFalse((bool) $staff->fresh()->is_active);

        // Feature tests reuse the same application instance, so the auth guard
        // must forget the user it cached on the first request.
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/user')
            ->assertStatus(401);

        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_deactivating_through_the_api_revokes_existing_tokens(): void
    {
        $staff = $this->makeStaff('leaving@staff.test');
        $staff->createToken('pos-browser');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/users/{$staff->id}/status")
            ->assertOk();

        $this->assertFalse((bool) $staff->fresh()->is_active);
        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_a_cross_branch_staff_member_with_sales_cannot_be_deleted(): void
    {
        $cashier = $this->makeStaff('leme.cashier@staff.test');
        $this->makeSale($this->outlet, $cashier);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/users/{$cashier->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $cashier->id]);
    }

    public function test_a_branch_cannot_be_given_two_managers_through_the_users_page(): void
    {
        $this->makeStaff('manager.one@staff.test', 'manager');
        $cashier = $this->makeStaff('manager.two@staff.test');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$cashier->id}", [
                'role' => 'manager',
                'branch_id' => $this->outlet->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This branch already has a manager assigned.');
    }

    public function test_a_user_cannot_deactivate_their_own_account_through_the_edit_form(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$this->admin->id}", ['is_active' => false])
            ->assertStatus(422)
            ->assertJsonPath('message', 'You cannot deactivate your own account.');
    }

    public function test_a_staff_member_can_be_transferred_to_another_branch(): void
    {
        $cashier = $this->makeStaff('transfer@staff.test');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$cashier->id}", ['branch_id' => $this->mainStore->id])
            ->assertOk();

        $this->assertSame($this->mainStore->id, $cashier->fresh()->branch_id);
    }

    public function test_a_staff_member_cannot_be_assigned_to_another_business_branch(): void
    {
        $otherBusiness = Business::create([
            'name' => 'Other Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $otherBranch = Branch::create([
            'business_id' => $otherBusiness->id,
            'name' => 'Other Branch',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', [
                'name' => 'Cross Tenant',
                'email' => 'cross.tenant@staff.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'cashier',
                'branch_id' => $otherBranch->id,
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('users', ['email' => 'cross.tenant@staff.test']);
    }

    public function test_a_staff_member_is_hired_into_the_selected_branch(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', [
                'name' => 'New Cashier',
                'email' => 'new.cashier@staff.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'cashier',
                'branch_id' => $this->outlet->id,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'new.cashier@staff.test',
            'branch_id' => $this->outlet->id,
        ]);
    }

    private function makeStaff(string $email, string $role = 'cashier'): User
    {
        $staff = User::create([
            'name' => ucfirst(explode('@', $email)[0]),
            'email' => $email,
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->outlet->id,
            'is_active' => true,
        ]);

        $staff->assignRole($role);

        return $staff;
    }

    private function makeSale(Branch $branch, User $cashier): Sale
    {
        return Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'invoice_number' => 'INV-'.strtoupper(uniqid()),
            'receipt_number' => 'RCT-'.strtoupper(uniqid()),
            'sale_date' => now(),
            'subtotal' => 300,
            'total' => 300,
            'amount_paid' => 300,
            'balance' => 0,
            'cost_of_goods' => 200,
            'gross_profit' => 100,
            'status' => 'completed',
            'payment_status' => 'paid',
            'cashier_name' => $cashier->name,
        ]);
    }
}

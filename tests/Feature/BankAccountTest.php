<?php

namespace Tests\Feature;

use App\Banking\Banks;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The head office keeps money with any supported bank; every branch office is
 * paid into Moniepoint, permanently.
 */
class BankAccountTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $headOffice;

    protected Branch $branchOffice;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Banking Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->headOffice = Branch::create([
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

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@bank.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->headOffice->id,
            'is_active' => true,
        ]);

        $this->admin->assignRole('admin');
    }

    public function test_the_supported_banks_are_the_ones_the_business_uses(): void
    {
        $this->assertSame(
            ['Stanbic', 'OPay', 'Moniepoint', 'UBA', 'Zenith Bank', 'Wema', 'Sterling'],
            Banks::ALL,
        );
    }

    public function test_the_head_office_can_bank_with_any_supported_bank(): void
    {
        foreach (['Stanbic', 'UBA', 'Zenith Bank', 'Wema', 'Sterling', 'OPay'] as $bank) {
            $this->actingAs($this->admin, 'sanctum')
                ->postJson('/api/bank-accounts', [
                    'branch_id' => $this->headOffice->id,
                    'bank_name' => $bank,
                    'account_name' => 'Banking Test Business',
                    'account_number' => '0123456789',
                ])
                ->assertStatus(201);
        }

        $this->assertSame(6, BankAccount::where('branch_id', $this->headOffice->id)->count());
    }

    public function test_bank_names_are_stored_in_their_known_spelling(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->headOffice->id,
                'bank_name' => 'zenithbank',
                'account_name' => 'Banking Test Business',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.bank_name', 'Zenith Bank');
    }

    public function test_an_unknown_bank_is_refused(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->headOffice->id,
                'bank_name' => 'First Bank',
                'account_name' => 'Banking Test Business',
            ])
            ->assertStatus(422);
    }

    public function test_a_branch_office_can_only_be_paid_into_moniepoint(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->branchOffice->id,
                'bank_name' => 'UBA',
                'account_name' => 'Lekki Branch',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Branch offices are paid into Moniepoint only.');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->branchOffice->id,
                'bank_name' => 'Moniepoint',
                'account_name' => 'Lekki Branch',
                'account_number' => '5550001111',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.is_primary', true)
            ->assertJsonPath('data.is_locked', true);
    }

    public function test_a_branchs_moniepoint_account_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->branchOffice->id,
                'bank_name' => 'Moniepoint',
                'account_name' => 'Lekki Branch',
            ])
            ->assertStatus(201);

        $account = BankAccount::where('branch_id', $this->branchOffice->id)->firstOrFail();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/bank-accounts/{$account->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('bank_accounts', ['id' => $account->id]);
    }

    public function test_a_new_branch_opens_with_its_moniepoint_account(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/branches', [
                'name' => 'Ikeja Branch',
                'address' => '1 Allen Avenue',
            ])
            ->assertStatus(201);

        $branch = Branch::where('name', 'Ikeja Branch')->firstOrFail();

        $this->assertDatabaseHas('bank_accounts', [
            'branch_id' => $branch->id,
            'bank_name' => 'Moniepoint',
            'is_primary' => true,
        ]);
    }

    public function test_missing_branch_accounts_can_be_restored(): void
    {
        BankAccount::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->headOffice->id,
            'bank_name' => 'Moniepoint',
            'account_name' => 'Main Store',
        ]);

        BankAccount::where('branch_id', $this->branchOffice->id)->delete();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/bank-accounts/ensure')
            ->assertStatus(200)
            ->assertJsonPath('data.created', 1);

        $this->assertDatabaseHas('bank_accounts', [
            'branch_id' => $this->branchOffice->id,
            'bank_name' => 'Moniepoint',
        ]);
    }

    public function test_the_bank_list_tells_the_page_which_banks_each_outlet_may_use(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/bank-accounts')
            ->assertStatus(200);

        $this->assertSame(Banks::ALL, $response->json('meta.banks'));
        $this->assertSame(['Moniepoint'], $response->json('meta.branch_banks'));

        $branches = collect($response->json('meta.branches'))->keyBy('name');

        $this->assertSame(Banks::ALL, $branches['Main Store']['banks']);
        $this->assertSame(['Moniepoint'], $branches['Lekki Branch']['banks']);
    }

    public function test_a_cashier_cannot_read_the_business_bank_accounts(): void
    {
        $cashier = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier@bank.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branchOffice->id,
            'is_active' => true,
        ]);
        $cashier->assignRole('cashier');

        $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/bank-accounts')
            ->assertStatus(403);
    }

    public function test_a_branch_manager_can_create_a_bank_account_for_their_branch(): void
    {
        $manager = User::create([
            'name' => 'Branch Manager',
            'email' => 'manager@bank.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branchOffice->id,
            'is_active' => true,
        ]);
        $manager->assignRole('manager');

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->branchOffice->id,
                'bank_name' => 'Moniepoint',
                'account_name' => 'Lekki Branch',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.branch_id', $this->branchOffice->id)
            ->assertJsonPath('data.bank_name', 'Moniepoint')
            ->assertJsonPath('data.is_locked', true);

        $this->assertDatabaseHas('bank_accounts', [
            'branch_id' => $this->branchOffice->id,
            'bank_name' => 'Moniepoint',
            'account_name' => 'Lekki Branch',
        ]);
    }

    public function test_a_branch_manager_cannot_create_a_bank_account_for_another_outlet(): void
    {
        $manager = User::create([
            'name' => 'Branch Manager',
            'email' => 'manager@bank2.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branchOffice->id,
            'is_active' => true,
        ]);
        $manager->assignRole('manager');

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->headOffice->id,
                'bank_name' => 'Moniepoint',
                'account_name' => 'Should not land here',
            ])
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only manage the bank accounts of your own branch.');

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/bank-accounts', [
                'branch_id' => $this->branchOffice->id,
                'bank_name' => 'UBA',
                'account_name' => 'Branch cannot hold UBA',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Branch offices are paid into Moniepoint only.');
    }
}

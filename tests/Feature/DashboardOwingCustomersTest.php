<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The dashboard must name every customer still owing money, with enough detail
 * for the shop to follow the debt up: phone, branch, balance, age and promise.
 *
 * The balance calculation also has to survive part payments: a sale's balance
 * is reduced when a payment is applied, so subtracting the payment a second
 * time would make a debtor look settled too early.
 */
class DashboardOwingCustomersTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $branch;

    protected User $admin;

    protected Customer $mainDebtor;

    protected Customer $branchDebtor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Owing Customers Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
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
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('admin', $this->mainStore);

        $this->mainDebtor = Customer::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Oga Tunde Bar',
            'phone' => '08023456789',
            'email' => 'tunde@example.test',
            'address' => '12 Market Road, Leme',
            'type' => 'wholesale',
            'opening_balance' => 5000,
            'status' => 'active',
        ]);

        $this->branchDebtor = Customer::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Mama Ngozi Stores',
            'phone' => '08134567890',
            'email' => 'ngozi@example.test',
            'address' => 'Leme Market, Shop 4',
            'type' => 'retail',
            'opening_balance' => 0,
            'status' => 'active',
        ]);

        // A paid customer must never appear in the owing alert.
        Customer::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Settled Customer',
            'phone' => '08000000000',
            'type' => 'retail',
            'opening_balance' => 0,
            'status' => 'active',
        ]);

        $mainSale = $this->makeCreditSale(
            $this->mainStore,
            $this->mainDebtor,
            10000,
            4000,
            now()->subDays(12),
            now()->subDay(),
        );

        // A later part payment of 1,000: the sale balance drops from 6,000 to
        // 5,000 and the payment is linked to the sale. Only the opening balance
        // and the remaining sale balance should count as outstanding.
        $payment = CustomerPayment::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'customer_id' => $this->mainDebtor->id,
            'sale_id' => $mainSale->id,
            'created_by' => $this->admin->id,
            'amount' => 1000,
            'payment_method' => 'cash',
            'payment_date' => now()->subDays(2)->toDateString(),
        ]);

        SalePayment::create([
            'sale_id' => $mainSale->id,
            'customer_payment_id' => $payment->id,
            'payment_method' => 'cash',
            'amount' => 1000,
        ]);

        $mainSale->update([
            'amount_paid' => 5000,
            'balance' => 5000,
            'payment_status' => 'partial',
        ]);

        // A payment against the opening balance only, not linked to a sale.
        CustomerPayment::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'customer_id' => $this->mainDebtor->id,
            'sale_id' => null,
            'created_by' => $this->admin->id,
            'amount' => 2000,
            'payment_method' => 'cash',
            'payment_date' => now()->subDay()->toDateString(),
        ]);

        $this->makeCreditSale(
            $this->branch,
            $this->branchDebtor,
            7000,
            0,
            now()->subDays(4),
            null,
        );
    }

    public function test_the_dashboard_lists_every_owing_customer_with_their_details(): void
    {
        $data = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($data['can_view_customer_balances']);
        $this->assertSame(2, $data['owing_customers_count']);
        $this->assertCount(2, $data['owing_customers']);
        $this->assertSame(15000.0, (float) $data['owing_customers_total']);
        $this->assertSame(15000.0, (float) $data['amount_owed_by_customers']);

        $main = collect($data['owing_customers'])->firstWhere('id', $this->mainDebtor->id);

        $this->assertNotNull($main);
        $this->assertSame('Oga Tunde Bar', $main['name']);
        $this->assertSame('08023456789', $main['phone']);
        $this->assertSame('tunde@example.test', $main['email']);
        $this->assertSame('12 Market Road, Leme', $main['address']);
        $this->assertSame('wholesale', $main['type']);
        $this->assertSame('Main Store', $main['branch_name']);
        $this->assertSame(8000.0, (float) $main['outstanding_balance']);
        $this->assertSame(1, $main['credit_sales_count']);
        $this->assertGreaterThanOrEqual(12, $main['days_outstanding']);
        $this->assertTrue($main['is_overdue']);
        $this->assertNotNull($main['last_sale_date']);
        $this->assertNotNull($main['last_payment_date']);
        $this->assertNotNull($main['promised_payment_date']);

        $branch = collect($data['owing_customers'])->firstWhere('id', $this->branchDebtor->id);

        $this->assertNotNull($branch);
        $this->assertSame('Leme Branch 1', $branch['branch_name']);
        $this->assertSame(7000.0, (float) $branch['outstanding_balance']);
        $this->assertFalse($branch['is_overdue']);

        // The settled customer is not in the alert at all.
        $this->assertNull(collect($data['owing_customers'])->firstWhere('name', 'Settled Customer'));
    }

    public function test_the_model_balance_does_not_double_count_an_applied_payment(): void
    {
        $this->assertSame(8000.0, $this->mainDebtor->outstandingBalance());
        $this->assertSame(7000.0, $this->branchDebtor->outstandingBalance());
    }

    public function test_a_branch_manager_only_sees_their_own_outlet_debtors(): void
    {
        $manager = $this->makeUser('manager', $this->branch);

        $data = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($data['can_view_customer_balances']);
        $this->assertSame(1, $data['owing_customers_count']);
        $this->assertCount(1, $data['owing_customers']);
        $this->assertSame($this->branchDebtor->id, $data['owing_customers'][0]['id']);
        $this->assertSame(7000.0, (float) $data['owing_customers'][0]['outstanding_balance']);
        $this->assertSame(7000.0, (float) $data['amount_owed_by_customers']);
    }

    public function test_the_head_office_can_filter_the_alert_to_one_branch(): void
    {
        $data = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/dashboard?branch_id='.$this->branch->id)
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $data['owing_customers']);
        $this->assertSame($this->branchDebtor->id, $data['owing_customers'][0]['id']);
        $this->assertSame(7000.0, (float) $data['owing_customers_total']);
    }

    public function test_a_cashier_is_not_sent_the_owing_customer_list(): void
    {
        $cashier = $this->makeUser('cashier', $this->mainStore);

        $data = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertFalse($data['can_view_customer_balances']);
        $this->assertSame([], $data['owing_customers']);
        $this->assertSame(0, $data['owing_customers_count']);
        $this->assertSame(0.0, (float) $data['owing_customers_total']);
    }

    private function makeCreditSale(
        Branch $branch,
        Customer $customer,
        float $total,
        float $paid,
        $saleDate,
        $promisedDate,
    ): Sale {
        return Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'user_id' => $this->admin->id,
            'invoice_number' => 'INV-'.uniqid(),
            'receipt_number' => 'RCP-'.uniqid(),
            'sale_date' => $saleDate,
            'subtotal' => $total,
            'discount' => 0,
            'tax' => 0,
            'total' => $total,
            'amount_paid' => $paid,
            'balance' => max(0, $total - $paid),
            'cost_of_goods' => 0,
            'gross_profit' => $total,
            'status' => 'completed',
            'payment_status' => $paid > 0 ? 'partial' : 'credit',
            'debtor_name' => $customer->name,
            'debtor_phone' => $customer->phone,
            'promised_payment_date' => $promisedDate,
            'cashier_name' => $this->admin->name,
        ]);
    }

    private function makeUser(string $role, Branch $branch): User
    {
        $user = User::create([
            'name' => ucfirst($role).' '.$branch->name,
            'email' => $role.'.'.uniqid().'@owing.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

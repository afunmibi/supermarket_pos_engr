<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Financial figures on the dashboard must be scoped to the viewer's role.
 *
 * Hiding a card in the browser is not access control: the API response itself
 * must withhold the shop's worth, profit and supplier balances from staff who
 * have no business seeing them (for example a cashier).
 */
class DashboardVisibilityTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Dashboard Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Test Drink',
            'sku' => 'DRK-001',
            'cost_price' => 100,
            'selling_price' => 150,
            'current_stock' => 40,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        ExpenseCategory::firstOrCreate(
            ['business_id' => $this->business->id, 'name' => 'Utilities'],
        );

        Expense::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'expense_category_id' => ExpenseCategory::where('business_id', $this->business->id)->value('id'),
            'description' => 'Shop rent',
            'amount' => 5000,
            'expense_date' => now()->toDateString(),
        ]);
    }

    public function test_a_cashier_is_not_sent_the_shop_worth_profit_or_supplier_balances(): void
    {
        $cashier = $this->makeUser('cashier');

        $data = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertFalse($data['can_view_stock_value']);
        $this->assertFalse($data['can_view_profit']);
        $this->assertFalse($data['can_view_supplier_balances']);

        // The figures are reported as zero rather than the real business totals.
        $this->assertSame(0.0, (float) $data['total_stock_value']);
        $this->assertSame(0.0, (float) $data['today_profit']);
        $this->assertSame(0.0, (float) $data['amount_owed_to_suppliers']);
    }

    public function test_a_cashier_can_still_see_today_sales_and_transactions(): void
    {
        $cashier = $this->makeUser('cashier');

        $data = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($data['can_view_sales']);
        $this->assertSame(0, (int) $data['today_transactions']);
    }

    public function test_an_administrator_receives_the_full_financial_picture(): void
    {
        $admin = $this->makeUser('admin');

        $data = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($data['can_view_stock_value']);
        $this->assertTrue($data['can_view_profit']);
        $this->assertTrue($data['can_view_supplier_balances']);
        $this->assertTrue($data['can_view_expenses']);

        // 40 units at a cost of 100 each.
        $this->assertSame(4000.0, (float) $data['total_stock_value']);
        $this->assertSame(5000.0, (float) $data['today_expenses']);
    }

    public function test_an_accountant_sees_money_but_not_stock_alerts(): void
    {
        $accountant = $this->makeUser('accountant');

        $data = $this->actingAs($accountant, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($data['can_view_profit']);
        $this->assertTrue($data['can_view_customer_balances']);
        $this->assertFalse($data['can_view_stock_alerts']);
        $this->assertEmpty($data['low_stock_products']);
    }

    public function test_admin_dashboard_keeps_branch_sales_and_inventory_separate_from_main_office(): void
    {
        $branchOutlet = Branch::create([
            'business_id' => $this->business->id,
            'name' => "D'Wine Affairs Leme",
            'is_default' => false,
            'is_active' => true,
        ]);

        // Separate inventory at the branch outlet (30 units * 300 = 9,000)
        Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branchOutlet->id,
            'name' => 'Branch Only Wine',
            'sku' => 'BR-WINE-001',
            'cost_price' => 300,
            'selling_price' => 500,
            'current_stock' => 30,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $admin = $this->makeUser('admin');
        $branchCashier = User::create([
            'name' => 'Branch Cashier',
            'email' => 'branch.cashier@dashboard.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branchOutlet->id,
            'is_active' => true,
        ]);
        $branchCashier->assignRole('cashier');

        // Main office sale: ₦1,000
        Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'user_id' => $admin->id,
            'invoice_number' => 'INV-MAIN-001',
            'receipt_number' => 'RCT-MAIN-001',
            'sale_date' => now(),
            'subtotal' => 1000,
            'discount' => 0,
            'tax' => 0,
            'total' => 1000,
            'amount_paid' => 1000,
            'balance' => 0,
            'cost_of_goods' => 600,
            'gross_profit' => 400,
            'status' => 'completed',
            'payment_status' => 'paid',
            'cashier_name' => $admin->name,
        ]);

        // Branch outlet sale: ₦2,500
        Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $branchOutlet->id,
            'user_id' => $branchCashier->id,
            'invoice_number' => 'INV-BR-001',
            'receipt_number' => 'RCT-BR-001',
            'sale_date' => now(),
            'subtotal' => 2500,
            'discount' => 0,
            'tax' => 0,
            'total' => 2500,
            'amount_paid' => 2500,
            'balance' => 0,
            'cost_of_goods' => 1500,
            'gross_profit' => 1000,
            'status' => 'completed',
            'payment_status' => 'paid',
            'cashier_name' => $branchCashier->name,
        ]);

        $data = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        // Main office totals MUST NOT include branch outlet sales or stock!
        $this->assertSame(1000.0, (float) $data['today_sales']);
        $this->assertSame(400.0, (float) $data['today_profit']);
        $this->assertSame(1000.0, (float) $data['month_sales']);
        $this->assertSame(1000.0, (float) $data['all_time_sales']);
        $this->assertSame(4000.0, (float) $data['total_stock_value']);
        $this->assertSame(1, (int) $data['total_products']);

        // Branch outlet stands completely separate in branch_performance!
        $this->assertCount(1, $data['branch_performance']);
        $branchRow = $data['branch_performance'][0];
        $this->assertSame($branchOutlet->id, $branchRow['branch_id']);
        $this->assertSame(2500.0, (float) $branchRow['sales']);
        $this->assertSame(1000.0, (float) $branchRow['profit']);
        $this->assertSame(2500.0, (float) $branchRow['month_sales']);
        $this->assertSame(2500.0, (float) $branchRow['all_time_sales']);
        $this->assertSame(9000.0, (float) $branchRow['stock_value']);
        $this->assertSame(1, (int) $branchRow['total_products']);
    }

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@dashboard.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

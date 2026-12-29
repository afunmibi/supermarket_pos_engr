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
 * Daily, weekly, monthly and three-month comparisons, for the head office and
 * for a single outlet.
 */
class ReportComparisonTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $outlet;

    protected User $admin;

    protected User $outletManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Comparison Test Business',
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
            'email' => 'owner@comparison.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->outletManager = User::create([
            'name' => 'Outlet Manager',
            'email' => 'manager@comparison.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->outlet->id,
            'is_active' => true,
        ]);
        $this->outletManager->assignRole('manager');
    }

    public function test_the_comparison_report_returns_daily_weekly_monthly_and_three_month_groups(): void
    {
        $cashier = $this->makeCashier($this->mainStore);
        $this->makeSale($this->mainStore, $cashier, now(), 1000);
        $this->makeSale($this->mainStore, $cashier, now()->subDay(), 500);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/comparison');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'comparisons' => [
                        'daily' => ['label', 'current', 'previous', 'growth'],
                        'weekly' => ['label', 'current', 'previous', 'growth'],
                        'monthly' => ['label', 'current', 'previous', 'growth'],
                        'three_months' => ['label', 'current', 'previous', 'growth'],
                    ],
                ],
            ]);

        $this->assertSame(1000.0, (float) $response->json('data.comparisons.daily.current.total_sales'));
        $this->assertSame(500.0, (float) $response->json('data.comparisons.daily.previous.total_sales'));
        $this->assertSame('Today vs yesterday', $response->json('data.comparisons.daily.label'));
        $this->assertSame('Last 3 months vs previous 3 months', $response->json('data.comparisons.three_months.label'));
    }

    public function test_an_outlet_manager_only_compares_their_own_branch(): void
    {
        $mainCashier = $this->makeCashier($this->mainStore);
        $outletCashier = $this->makeCashier($this->outlet);

        $this->makeSale($this->mainStore, $mainCashier, now(), 1000);
        $this->makeSale($this->outlet, $outletCashier, now(), 200);

        $response = $this->actingAs($this->outletManager, 'sanctum')
            ->getJson('/api/reports/comparison');

        $response->assertOk();

        $this->assertSame(200.0, (float) $response->json('data.comparisons.daily.current.total_sales'));
    }

    public function test_the_head_office_can_compare_a_single_selected_branch(): void
    {
        $mainCashier = $this->makeCashier($this->mainStore);
        $outletCashier = $this->makeCashier($this->outlet);

        $this->makeSale($this->mainStore, $mainCashier, now(), 1000);
        $this->makeSale($this->outlet, $outletCashier, now(), 200);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/comparison?branch_id='.$this->outlet->id);

        $response->assertOk();
        $this->assertSame(200.0, (float) $response->json('data.comparisons.daily.current.total_sales'));
    }

    public function test_the_comparison_report_can_be_downloaded_as_csv(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/reports/comparison?format=csv');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Today vs yesterday', $csv);
        $this->assertStringContainsString('This week vs last week', $csv);
        $this->assertStringContainsString('This month vs last month', $csv);
        $this->assertStringContainsString('Last 3 months vs previous 3 months', $csv);
    }

    public function test_the_cashier_report_can_be_downloaded_as_csv_and_pdf(): void
    {
        $cashier = $this->makeCashier($this->mainStore);
        $this->makeSale($this->mainStore, $cashier, now(), 1000);

        $csv = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/reports/cashier?format=csv');

        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Cashier Performance Report', $csv->streamedContent());

        $pdf = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/reports/cashier?format=pdf');

        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    private function makeCashier(Branch $branch): User
    {
        $cashier = User::create([
            'name' => 'Cashier '.$branch->id,
            'email' => 'cashier'.$branch->id.'@comparison.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $cashier->assignRole('cashier');

        return $cashier;
    }

    private function makeSale(Branch $branch, User $cashier, $date, float $total): Sale
    {
        return Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'invoice_number' => 'INV-'.strtoupper(uniqid()),
            'receipt_number' => 'RCT-'.strtoupper(uniqid()),
            'cashier_name' => $cashier->name,
            'sale_date' => $date,
            'subtotal' => $total,
            'total' => $total,
            'amount_paid' => $total,
            'cost_of_goods' => $total * 0.7,
            'gross_profit' => $total * 0.3,
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);
    }
}

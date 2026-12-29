<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Reports can be downloaded as CSV or PDF.
 *
 * The export goes through the same endpoint as the on-screen report, so the
 * same permission middleware applies and nobody can download data they are
 * not allowed to view.
 */
class ReportExportTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Export Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Export Admin',
            'email' => 'export.admin@reports.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $this->admin->assignRole('admin');
    }

    public function test_a_report_can_be_downloaded_as_csv(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/sales?format=csv');

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Sales Report', $csv);
        $this->assertStringContainsString('Daily breakdown', $csv);
        $this->assertStringContainsString('Date,Transactions,Sales,Profit', $csv);
        $this->assertStringContainsString('Export Test Business', $csv);
    }

    public function test_a_report_can_be_downloaded_as_pdf(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/reports/sales?format=pdf');

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_json_report_is_unchanged_when_no_format_is_requested(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/sales')
            ->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => ['daily_breakdown', 'sales_by_category', 'top_products', 'totals'],
            ]);
    }

    public function test_an_unsupported_format_is_rejected(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/sales?format=docx')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_a_branch_users_export_is_labelled_with_their_branch(): void
    {
        $outlet = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Leme Branch 1',
            'is_active' => true,
        ]);

        $manager = User::create([
            'name' => 'Outlet Manager',
            'email' => 'outlet.manager@reports.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $outlet->id,
            'is_active' => true,
        ]);
        $manager->assignRole('manager');

        $response = $this->actingAs($manager, 'sanctum')
            ->get('/api/reports/sales?format=csv');

        $response->assertOk();
        $this->assertStringContainsString('Branch:,"Leme Branch 1"', $response->streamedContent());
    }

    public function test_a_user_without_the_report_permission_cannot_export(): void
    {
        $cashier = User::create([
            'name' => 'Export Cashier',
            'email' => 'export.cashier@reports.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $cashier->assignRole('cashier');

        $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/reports/sales?format=csv')
            ->assertStatus(403);
    }
}

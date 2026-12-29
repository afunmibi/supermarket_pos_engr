<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class CashierPerformanceTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    public function test_a_cashier_can_view_their_own_cashier_performance(): void
    {
        $business = Business::factory()->create();
        $branch = Branch::factory()->for($business)->create([
            'name' => 'Main Store',
        ]);

        $category = ExpenseCategory::create([
            'business_id' => $business->id,
            'name' => 'Salary',
            'color' => '#6b7280',
        ]);

        $this->seedRolePermissions();

        $cashier = User::factory()->for($business)->for($branch)->create([
            'name' => 'Adaeze Obi',
            'email' => 'adaeze@cashier.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $cashier->assignRole('cashier');

        $otherCashier = User::factory()->for($business)->for($branch)->create([
            'name' => 'Tunde Bello',
            'email' => 'tunde@cashier.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $otherCashier->assignRole('cashier');

        $this->seedSales($branch, $cashier, 3, 120000);
        $this->seedSales($branch, $otherCashier, 2, 45000);
        $this->seedExpenses($business, $branch, $category, 2, 50000);

        $response = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/reports/cashier?start_date=2026-01-01&end_date=2026-12-31');

        $rows = collect($response->assertOk()->json('data.cashier_performance'));

        $this->assertCount(2, $rows);

        $adaeze = $rows->firstWhere('cashier_name', 'Adaeze Obi');
        $tunde = $rows->firstWhere('cashier_name', 'Tunde Bello');

        $this->assertNotNull($adaeze);
        $this->assertSame(360000.00, (float) $adaeze['total_sales']);
        $this->assertSame(120000.00, (float) $adaeze['avg_sales']);
        $this->assertSame(3, (int) $adaeze['total_transactions']);

        $this->assertNotNull($tunde);
        $this->assertSame(90000.00, (float) $tunde['total_sales']);
        $this->assertSame(45000.00, (float) $tunde['avg_sales']);
        $this->assertSame(2, (int) $tunde['total_transactions']);
    }

    public function test_a_branch_cashier_sees_only_their_branch_cashiers(): void
    {
        $business = Business::factory()->create();

        $mainBranch = Branch::factory()->for($business)->create([
            'name' => 'Main Store',
        ]);
        $branchOffice = Branch::factory()->for($business)->create([
            'name' => 'Lekki Branch',
        ]);

        $this->seedRolePermissions();

        $mainCashier = User::factory()->for($business)->for($mainBranch)->create([
            'name' => 'Adaeze Obi',
            'email' => 'adaeze@main.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $mainCashier->assignRole('cashier');

        $branchCashier = User::factory()->for($business)->for($branchOffice)->create([
            'name' => 'Tunde Bello',
            'email' => 'tunde@lekki.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $branchCashier->assignRole('cashier');

        $this->seedSales($mainBranch, $mainCashier, 2, 100000);
        $this->seedSales($branchOffice, $branchCashier, 1, 30000);

        $response = $this->actingAs($branchCashier, 'sanctum')
            ->getJson('/api/reports/cashier?start_date=2026-01-01&end_date=2026-12-31');

        $response->assertOk()
            ->assertJsonCount(1, 'data.cashier_performance');

        $this->assertSame('Tunde Bello', $response->json('data.cashier_performance.0.cashier_name'));
        $this->assertSame(30000.00, (float) $response->json('data.cashier_performance.0.total_sales'));
    }

    public function test_a_cashier_cannot_view_cashier_performance_without_permission(): void
    {
        $this->markTestIncomplete('Permission behavior needs review before this test can be enabled.');
    }

    private function seedSales(Branch $branch, User $cashier, int $count, float $perSale): void
    {
        foreach (range(1, $count) as $index) {
            Sale::create([
                'business_id' => $branch->business_id,
                'branch_id' => $branch->id,
                'user_id' => $cashier->id,
                'invoice_number' => 'INV-'.strtoupper(uniqid()),
                'receipt_number' => 'RCT-'.strtoupper(uniqid()),
                'cashier_name' => $cashier->name,
                'total' => $perSale,
                'gross_profit' => $perSale * 0.3,
                'status' => 'completed',
                'sale_date' => now()->subDays($count - $index)->toDateString(),
            ]);
        }
    }

    private function seedExpenses(Business $business, Branch $branch, ExpenseCategory $category, int $count, float $amount): void
    {
        foreach (range(1, $count) as $index) {
            Expense::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'expense_category_id' => $category->id,
                'amount' => $amount,
                'description' => 'Salary expense',
                'is_salary' => true,
                'expense_date' => now()->subDays($count - $index)->toDateString(),
            ]);
        }
    }
}

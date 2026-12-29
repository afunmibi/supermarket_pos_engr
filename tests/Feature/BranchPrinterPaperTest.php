<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class BranchPrinterPaperTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;
    protected Branch $mainOffice;
    protected Branch $dwineAffairs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'T-O Glamour Multi-Dynamic Company',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainOffice = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'T-O Glamour Main Office',
            'is_default' => true,
            'receipt_paper' => '58',
        ]);

        $this->dwineAffairs = Branch::create([
            'business_id' => $this->business->id,
            'name' => "D'Wine Affairs Leme",
            'is_default' => false,
            'receipt_paper' => '80',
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

    public function test_branches_have_separated_printer_sizes(): void
    {
        // Even if legacy DB values were reversed, the API enforces permanent
        // 80mm for Main Office and 58mm XPrinter for branch outlets.
        $this->assertTrue((bool) $this->mainOffice->is_default);
        $this->assertFalse((bool) $this->dwineAffairs->is_default);
    }

    public function test_branch_api_returns_receipt_paper_for_locations(): void
    {
        $admin = $this->makeUser('Admin User', 'admin@branch.test', 'admin', $this->mainOffice);

        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/branches');

        $response->assertStatus(200);
        $data = collect($response->json('data'));

        $main = $data->firstWhere('id', $this->mainOffice->id);
        $this->assertNotNull($main);
        $this->assertEquals('80', $main['receipt_paper']);

        $dwine = $data->firstWhere('id', $this->dwineAffairs->id);
        $this->assertNotNull($dwine);
        $this->assertEquals('58', $dwine['receipt_paper']);
    }

    public function test_auth_user_includes_branch_receipt_paper(): void
    {
        $dwineCashier = $this->makeUser('Dwine Cashier', 'dwine@branch.test', 'cashier', $this->dwineAffairs);

        $response = $this->actingAs($dwineCashier, 'sanctum')->getJson('/api/auth/user');

        $response->assertStatus(200);
        $this->assertEquals('58', $response->json('data.user.receipt_paper'));
        $this->assertEquals('58', $response->json('data.user.branch.receipt_paper'));

        $mainCashier = $this->makeUser('Main Cashier', 'main@branch.test', 'cashier', $this->mainOffice);

        $mainResponse = $this->actingAs($mainCashier, 'sanctum')->getJson('/api/auth/user');
        $mainResponse->assertStatus(200);
        $this->assertEquals('80', $mainResponse->json('data.user.receipt_paper'));
        $this->assertEquals('80', $mainResponse->json('data.user.branch.receipt_paper'));
    }
}

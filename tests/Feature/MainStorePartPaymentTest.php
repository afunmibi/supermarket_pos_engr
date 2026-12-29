<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class MainStorePartPaymentTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::firstOrCreate(
            ['name' => 'Part Payment Test Shop'],
            [
                'currency' => 'NGN',
                'currency_symbol' => '₦',
                'low_stock_threshold' => 5,
            ]
        );

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Ikeja City Mall Branch',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_main_store_can_sell_on_part_payment_when_the_debtor_details_are_stated(): void
    {
        $user = $this->makeCashier($this->mainStore);
        $product = $this->makeProduct($this->mainStore);

        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/sales', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'selling_price' => 8000,
                ],
            ],
            'payments' => [
                [
                    'payment_method' => 'cash',
                    'amount' => 5000,
                ],
            ],
            'debtor_name' => 'Oga Tunde Bar',
            'debtor_phone' => '08023456789',
            'credit_reason' => 'Customer promised to settle the rest when the next stock arrives.',
            'promised_payment_date' => now()->addWeek()->toDateString(),
        ]);

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertSame('partial', $sale->payment_status);
        $this->assertEquals(16000.0, (float) $sale->total);
        $this->assertEquals(5000.0, (float) $sale->amount_paid);
        $this->assertEquals(11000.0, (float) $sale->balance);
        $this->assertSame('Oga Tunde Bar', $sale->debtor_name);
        $this->assertSame('08023456789', $sale->debtor_phone);
        $this->assertSame('Customer promised to settle the rest when the next stock arrives.', $sale->credit_reason);
        $this->assertNotNull($sale->promised_payment_date);
    }

    public function test_part_payment_is_refused_until_the_reason_and_the_debtor_are_stated(): void
    {
        $user = $this->makeCashier($this->mainStore);
        $product = $this->makeProduct($this->mainStore);

        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/sales', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'selling_price' => 8000,
                ],
            ],
            'payments' => [
                [
                    'payment_method' => 'cash',
                    'amount' => 5000,
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'debtor_name',
                'debtor_phone',
                'credit_reason',
                'promised_payment_date',
            ]);

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_branch_cannot_sell_on_part_payment(): void
    {
        $user = $this->makeCashier($this->branch);
        $product = $this->makeProduct($this->branch);

        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/sales', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'selling_price' => 8000,
                ],
            ],
            'payments' => [
                [
                    'payment_method' => 'cash',
                    'amount' => 5000,
                ],
            ],
            'debtor_name' => 'Oga Tunde Bar',
            'debtor_phone' => '08023456789',
            'credit_reason' => 'Customer promised to settle the rest later.',
            'promised_payment_date' => now()->addWeek()->toDateString(),
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('payment_status');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_branch_can_still_complete_a_fully_paid_sale(): void
    {
        $user = $this->makeCashier($this->branch);
        $product = $this->makeProduct($this->branch);

        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/sales', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'selling_price' => 8000,
                ],
            ],
            'payments' => [
                [
                    'payment_method' => 'cash',
                    'amount' => 16000,
                ],
            ],
        ]);

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertSame('paid', $sale->payment_status);
        $this->assertEquals(0.0, (float) $sale->balance);
        $this->assertNull($sale->debtor_name);
    }

    public function test_the_authenticated_user_knows_whether_it_operates_the_main_store(): void
    {
        $mainStoreUser = $this->makeCashier($this->mainStore);
        $branchUser = $this->makeCashier($this->branch);

        $this->actingAs($mainStoreUser, 'sanctum');
        $this->getJson('/api/auth/user')
            ->assertStatus(200)
            ->assertJsonPath('data.user.is_main_store', true);

        $this->actingAs($branchUser, 'sanctum');
        $this->getJson('/api/auth/user')
            ->assertStatus(200)
            ->assertJsonPath('data.user.is_main_store', false);
    }

    private function makeCashier(Branch $branch): User
    {
        $user = User::create([
            'name' => 'Branch Cashier',
            'email' => 'cashier'.uniqid().'@test.com',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole('cashier');

        return $user;
    }

    private function makeProduct(Branch $branch): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Test Lager '.uniqid(),
            'sku' => 'TST-'.uniqid(),
            'cost_price' => 5000,
            'selling_price' => 8000,
            'current_stock' => 20,
            'status' => 'active',
        ]);
    }
}

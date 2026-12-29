<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class EndToEndCrudTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::firstOrCreate(
            ['name' => 'E2E Test Mobile Shop'],
            [
                'currency' => 'NGN',
                'currency_symbol' => '₦',
                'low_stock_threshold' => 5,
            ]
        );

        $this->user = User::firstOrCreate(
            ['email' => 'e2e_tester@phonespos.test'],
            [
                'name' => 'E2E Tester',
                'password' => bcrypt('password123'),
                'business_id' => $this->business->id,
                'is_active' => true,
            ]
        );

        // Ensure roles exist for test environment
        $this->seedRolePermissions();

        $this->user->assignRole('admin');

        $this->actingAs($this->user, 'sanctum');
    }

    public function test_categories_crud()
    {
        // 1. Create
        $response = $this->postJson('/api/categories', [
            'name' => 'Test Accessories '.rand(100, 999),
            'description' => 'E2E test category description',
        ]);
        $response->assertStatus(201);
        $categoryId = $response->json('data.id');

        // 2. Read / Index
        $listResponse = $this->getJson('/api/categories?per_page=100');
        $listResponse->assertStatus(200);

        // 3. Update
        $updateResponse = $this->putJson("/api/categories/{$categoryId}", [
            'name' => 'Updated Accessories '.rand(100, 999),
            'description' => 'Updated E2E description',
        ]);
        $updateResponse->assertStatus(200);

        // 4. Delete
        $deleteResponse = $this->deleteJson("/api/categories/{$categoryId}");
        $deleteResponse->assertStatus(200);
    }

    public function test_brands_crud()
    {
        // 1. Create
        $response = $this->postJson('/api/brands', [
            'name' => 'Brand '.rand(100, 999),
            'description' => 'E2E brand test description',
        ]);
        $response->assertStatus(201);
        $brandId = $response->json('data.id');

        // 2. Read
        $listResponse = $this->getJson('/api/brands');
        $listResponse->assertStatus(200);

        // 3. Update
        $updateResponse = $this->putJson("/api/brands/{$brandId}", [
            'name' => 'Updated Brand '.rand(100, 999),
            'description' => 'Updated description',
        ]);
        $updateResponse->assertStatus(200);

        // 4. Delete
        $deleteResponse = $this->deleteJson("/api/brands/{$brandId}");
        $deleteResponse->assertStatus(200);
    }

    public function test_customers_crud()
    {
        // 1. Create
        $response = $this->postJson('/api/customers', [
            'name' => 'John Doe '.rand(100, 999),
            'phone' => '080'.rand(10000000, 99999999),
            'email' => 'john'.rand(100, 999).'@test.com',
            'type' => 'retail',
            'opening_balance' => 500,
        ]);
        $response->assertStatus(201);
        $customerId = $response->json('data.id');

        // 2. Read
        $detailResponse = $this->getJson("/api/customers/{$customerId}");
        $detailResponse->assertStatus(200);

        // 3. Update
        $updateResponse = $this->putJson("/api/customers/{$customerId}", [
            'name' => 'John Doe Updated',
            'type' => 'wholesale',
        ]);
        $updateResponse->assertStatus(200);

        // 4. Delete
        $deleteResponse = $this->deleteJson("/api/customers/{$customerId}");
        $deleteResponse->assertStatus(200);
    }

    public function test_suppliers_crud()
    {
        // 1. Create
        $response = $this->postJson('/api/suppliers', [
            'name' => 'Global Imports '.rand(100, 999),
            'company' => 'Global Mobile Ltd',
            'phone' => '070'.rand(10000000, 99999999),
            'email' => 'supplier'.rand(100, 999).'@supplier.com',
            'opening_balance' => 1000,
        ]);
        $response->assertStatus(201);
        $supplierId = $response->json('data.id');

        // 2. Read
        $listResponse = $this->getJson('/api/suppliers');
        $listResponse->assertStatus(200);

        // 3. Update
        $updateResponse = $this->putJson("/api/suppliers/{$supplierId}", [
            'name' => 'Global Imports Updated',
            'company' => 'Updated Mobile Ltd',
        ]);
        $updateResponse->assertStatus(200);

        // 4. Delete
        $deleteResponse = $this->deleteJson("/api/suppliers/{$supplierId}");
        $deleteResponse->assertStatus(200);
    }

    public function test_products_crud()
    {
        $category = Category::firstOrCreate(['business_id' => $this->business->id, 'name' => 'Smartphones']);
        $brand = Brand::firstOrCreate(['business_id' => $this->business->id, 'name' => 'Samsung']);

        // 1. Create
        $response = $this->postJson('/api/products', [
            'name' => 'Galaxy Note Test '.rand(100, 999),
            'sku' => 'GNT-'.rand(1000, 9999),
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'cost_price' => 150000,
            'selling_price' => 200000,
            'current_stock' => 15,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        $response->assertStatus(201);
        $productId = $response->json('data.id');

        // 2. Read
        $listResponse = $this->getJson('/api/products?per_page=50');
        $listResponse->assertStatus(200);

        // 3. Update
        $updateResponse = $this->putJson("/api/products/{$productId}", [
            'name' => 'Galaxy Note Test Updated',
            'selling_price' => 210000,
        ]);
        $updateResponse->assertStatus(200);

        // 4. Delete
        $deleteResponse = $this->deleteJson("/api/products/{$productId}");
        $deleteResponse->assertStatus(200);
    }

    public function test_sales_pos_transactions()
    {
        $customer = Customer::firstOrCreate(['business_id' => $this->business->id, 'name' => 'Walk-in Customer']);
        $product = Product::create([
            'business_id' => $this->business->id,
            'name' => 'POS Item '.rand(100, 999),
            'sku' => 'POS-'.rand(1000, 9999),
            'cost_price' => 5000,
            'selling_price' => 8000,
            'current_stock' => 20,
            'status' => 'active',
        ]);

        // Process POS Sale
        $saleData = [
            'customer_id' => $customer->id,
            'payment_status' => 'paid',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'selling_price' => 8000,
                    'total' => 16000,
                ],
            ],
            'payments' => [
                [
                    'payment_method' => 'cash',
                    'amount' => 16000,
                ],
            ],
            'subtotal' => 16000,
            'total_amount' => 16000,
            'paid_amount' => 16000,
        ];

        $response = $this->postJson('/api/sales', $saleData);
        $response->assertStatus(201);
        $saleId = $response->json('data.id');

        // Verify stock deducted
        $product->refresh();
        $this->assertEquals(18, $product->current_stock);

        // Fetch Sale Detail
        $detailResponse = $this->getJson("/api/sales/{$saleId}");
        $detailResponse->assertStatus(200);
    }

    public function test_expenses_crud()
    {
        $expCat = ExpenseCategory::firstOrCreate(
            ['business_id' => $this->business->id, 'name' => 'Utilities']
        );

        // 1. Create Expense
        $response = $this->postJson('/api/expenses', [
            'description' => 'Monthly Electricity Bill',
            'amount' => 15000,
            'expense_category_id' => $expCat->id,
            'payment_method' => 'bank_transfer',
            'expense_date' => date('Y-m-d'),
        ]);
        $response->assertStatus(201);
        $expenseId = $response->json('data.id');

        // 2. Read
        $listResponse = $this->getJson('/api/expenses');
        $listResponse->assertStatus(200);

        // 3. Update
        $updateResponse = $this->putJson("/api/expenses/{$expenseId}", [
            'description' => 'Updated Electricity Bill',
            'amount' => 16000,
        ]);
        $updateResponse->assertStatus(200);

        // 4. Delete
        $deleteResponse = $this->deleteJson("/api/expenses/{$expenseId}");
        $deleteResponse->assertStatus(200);
    }

    public function test_users_crud()
    {
        // 1. Create User
        $response = $this->postJson('/api/users', [
            'name' => 'Test Operator',
            'email' => 'operator'.rand(100, 999).'@test.com',
            'phone' => '081'.rand(10000000, 99999999),
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->assertTrue(in_array($response->status(), [200, 201]));

        // 2. Read Users
        $listResponse = $this->getJson('/api/users');
        $listResponse->assertStatus(200);
    }

    public function test_purchases_crud()
    {
        $supplier = Supplier::firstOrCreate(['business_id' => $this->business->id, 'name' => 'Test Supplier']);
        $product = Product::create([
            'business_id' => $this->business->id,
            'name' => 'Purchase Item '.rand(100, 999),
            'sku' => 'PUR-'.rand(1000, 9999),
            'cost_price' => 10000,
            'selling_price' => 15000,
            'current_stock' => 5,
            'status' => 'active',
        ]);

        $purchaseData = [
            'supplier_id' => $supplier->id,
            'purchase_date' => date('Y-m-d'),
            'status' => 'received',
            'payment_status' => 'paid',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 10,
                    'cost_price' => 10000,
                    'total' => 100000,
                ],
            ],
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 100000,
        ];

        $response = $this->postJson('/api/purchases', $purchaseData);
        $response->assertStatus(201);
    }

    public function test_global_business_settings()
    {
        // 1. Fetch Business Settings
        $getResponse = $this->getJson('/api/settings/business');
        $getResponse->assertStatus(200);

        // 2. Update Business Settings
        $updateResponse = $this->putJson('/api/settings/business', [
            'name' => 'Phones POS Global Store',
            'phone' => '+2348000000000',
            'email' => 'admin@phonespos.test',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
            'tax_name' => 'VAT',
            'tax_rate' => 7.5,
            'tax_enabled' => true,
        ]);
        $updateResponse->assertStatus(200);
    }

    public function test_sales_period_comparison_report()
    {
        $response = $this->getJson('/api/reports/comparison');
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'this_month' => ['total_sales', 'total_transactions', 'gross_profit', 'avg_order_value'],
                    'last_month' => ['total_sales', 'total_transactions', 'gross_profit', 'avg_order_value'],
                    'this_week' => ['total_sales', 'total_transactions', 'gross_profit', 'avg_order_value'],
                    'last_week' => ['total_sales', 'total_transactions', 'gross_profit', 'avg_order_value'],
                    'mom_growth' => ['sales', 'transactions', 'gross_profit', 'avg_order_value'],
                    'wow_growth' => ['sales', 'transactions', 'gross_profit', 'avg_order_value'],
                ],
            ]);
    }
}

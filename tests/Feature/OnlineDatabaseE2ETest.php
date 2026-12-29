<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnlineDatabaseE2ETest extends TestCase
{
    protected User $admin;
    protected Branch $headOffice;
    protected Branch $branchOutlet;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'supermarket_pos_engr',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
        ]);
        DB::purge();
        DB::reconnect('mysql');

        // Find the imported admin user or fallback to first active user
        $this->admin = User::where('email', 'admin@toglamourmultidynamiccompany.com')->first()
            ?? User::first();

        $this->assertNotNull($this->admin, 'Admin user must exist in the imported online database.');

        $this->headOffice = Branch::where('is_default', true)->first()
            ?? Branch::first();
        $this->branchOutlet = Branch::where('is_default', false)->first()
            ?? Branch::orderBy('id', 'desc')->first();

        $this->actingAs($this->admin, 'sanctum');
    }

    public function test_1_database_core_entities_and_relationships_integrity()
    {
        $business = Business::find(1);
        $this->assertNotNull($business, 'Business with ID 1 should exist.');
        $this->assertNotEmpty($business->name);

        $branches = Branch::all();
        $this->assertGreaterThanOrEqual(1, $branches->count(), 'At least one branch must exist.');

        // Test branch receipt paper configurations
        $defaultBranch = Branch::where('is_default', true)->first();
        $this->assertNotNull($defaultBranch, 'A default head office branch must exist.');
        $this->assertEquals('58', $defaultBranch->receipt_paper, 'Head office default printer paper must be 58mm.');

        $productsCount = Product::count();
        $this->assertGreaterThan(100, $productsCount, 'Imported online DB should have products loaded.');

        // Verify foreign key integrity for products
        $orphanedCategories = Product::whereNotNull('category_id')
            ->whereNotIn('category_id', Category::pluck('id'))
            ->count();
        $this->assertEquals(0, $orphanedCategories, 'Products should not reference missing categories.');

        $orphanedBranches = Product::whereNotNull('branch_id')
            ->whereNotIn('branch_id', Branch::pluck('id'))
            ->count();
        $this->assertEquals(0, $orphanedBranches, 'Products should not reference missing branches.');
    }

    public function test_2_dashboard_api_flows()
    {
        $response = $this->getJson('/api/dashboard');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data',
        ]);
    }

    public function test_3_products_listing_and_filtering()
    {
        $response = $this->getJson('/api/products?per_page=20');
        $response->assertStatus(200);
        $data = $response->json('data.data') ?? $response->json('data');
        $this->assertNotEmpty($data);

        // Test filtering by branch
        $branchResponse = $this->getJson('/api/products?branch_id=' . $this->headOffice->id);
        $branchResponse->assertStatus(200);

        // Test searching for known product
        $sample = Product::first();
        $searchResponse = $this->getJson('/api/products?search=' . urlencode(substr($sample->name, 0, 5)));
        $searchResponse->assertStatus(200);
    }

    public function test_4_pos_mixed_units_and_custom_pricing_flow()
    {
        $product = Product::where('status', 'active')
            ->where('branch_id', $this->headOffice->id)
            ->where('current_stock', '>=', 10)
            ->first() ?? Product::first();

        // Ensure stock is sufficient for the test
        if ($product->current_stock < 10) {
            $product->update(['current_stock' => 50]);
        }

        $payload = [
            'branch_id' => $this->headOffice->id,
            'customer_id' => null,
            'sale_type' => 'retail',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'sell_unit' => 'piece',
                    'selling_price' => 1850.00, // Custom negotiated owner price
                ]
            ],
            'payment_status' => 'paid',
            'amount_paid' => 3700.00,
            'payments' => [
                [
                    'payment_method' => 'cash',
                    'amount' => 3700.00,
                ]
            ],
        ];

        $response = $this->postJson('/api/sales', $payload);
        $response->assertStatus(201);
        $saleId = $response->json('data.id') ?? $response->json('id');
        $this->assertNotNull($saleId);

        // Verify show sale details
        $saleDetail = $this->getJson("/api/sales/{$saleId}");
        $saleDetail->assertStatus(200);
    }

    public function test_5_part_payment_and_debtor_recording_flow()
    {
        $product = Product::where('status', 'active')
            ->where('branch_id', $this->headOffice->id)
            ->where('current_stock', '>=', 10)
            ->first() ?? Product::first();

        if ($product->current_stock < 10) {
            $product->update(['current_stock' => 50]);
        }

        $payload = [
            'branch_id' => $this->headOffice->id,
            'customer_id' => null,
            'sale_type' => 'retail',
            'debtor_name' => 'Chief Oladele',
            'debtor_phone' => '08099887766',
            'credit_reason' => 'Celebration supplies, promised to balance next week',
            'promised_payment_date' => now()->addDays(7)->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 5,
                    'sell_unit' => 'piece',
                    'selling_price' => 2000.00,
                ]
            ],
            'payment_status' => 'partial',
            'amount_paid' => 4000.00,
            'balance' => 6000.00,
            'payments' => [
                [
                    'payment_method' => 'bank_transfer',
                    'amount' => 4000.00,
                ]
            ],
        ];

        $response = $this->postJson('/api/sales', $payload);
        $response->assertStatus(201);
        $sale = $response->json('data') ?? $response->json();

        $this->assertEquals(6000.00, (float) $sale['balance']);
        $this->assertEquals('Chief Oladele', $sale['debtor_name']);

        // Verify it shows up in Sales with payment_status=owing filter
        $owingResponse = $this->getJson('/api/sales?payment_status=owing');
        $owingResponse->assertStatus(200);
        $owingSales = $owingResponse->json('data.data') ?? $owingResponse->json('data');
        $found = collect($owingSales)->firstWhere('id', $sale['id']);
        $this->assertNotNull($found, 'The part-paid sale must appear in ?payment_status=owing');

        // Verify search by debtor name works
        $searchResponse = $this->getJson('/api/sales?search=Oladele');
        $searchResponse->assertStatus(200);
        $searched = $searchResponse->json('data.data') ?? $searchResponse->json('data');
        $this->assertNotEmpty($searched, 'Searching for debtor name Oladele must return the sale');
    }

    public function test_6_customers_and_debt_management_flow()
    {
        // Create customer
        $createRes = $this->postJson('/api/customers', [
            'name' => 'Alhaji Testing Debtor',
            'phone' => '08011223344',
            'type' => 'retail',
            'opening_balance' => 15000.00,
        ]);
        $createRes->assertStatus(201);
        $customerId = $createRes->json('data.id') ?? $createRes->json('id');

        // Check that customer list with ?owing=true includes them
        $owingRes = $this->getJson('/api/customers?owing=true');
        $owingRes->assertStatus(200);
        $owingCustomers = $owingRes->json('data.data') ?? $owingRes->json('data');
        $debtor = collect($owingCustomers)->firstWhere('id', $customerId);
        $this->assertNotNull($debtor, 'Customer with opening balance must appear in ?owing=true');

        // Customer details
        $detailRes = $this->getJson("/api/customers/{$customerId}");
        $detailRes->assertStatus(200);

        // Record a part payment to clear part of the debt
        $payRes = $this->postJson("/api/customers/{$customerId}/pay", [
            'amount' => 5000.00,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'notes' => 'Part deposit towards debt',
        ]);
        $this->assertTrue(in_array($payRes->status(), [200, 201]), 'Customer payment status must be 200 or 201');

        // Verify updated balance is 10,000
        $updatedRes = $this->getJson("/api/customers/{$customerId}");
        $updatedBal = (float) ($updatedRes->json('data.outstanding_balance') ?? $updatedRes->json('outstanding_balance'));
        $this->assertEquals(10000.00, $updatedBal);
    }

    public function test_7_stock_adjustment_physical_count_flow()
    {
        $product = Product::first();
        $initialStock = (int) $product->current_stock;

        $adjustRes = $this->postJson('/api/inventory/adjust', [
            'product_id' => $product->id,
            'quantity_change' => 5,
            'type' => 'correction',
            'reason' => 'E2E inventory reconciliation count',
        ]);

        $this->assertTrue(in_array($adjustRes->status(), [200, 201]), 'Adjust status must be 200 or 201');

        $product->refresh();
        $this->assertEquals($initialStock + 5, (int) $product->current_stock);
    }

    public function test_8_branches_and_printer_settings_flow()
    {
        $branchesRes = $this->getJson('/api/branches');
        $branchesRes->assertStatus(200);

        // Update branch printer paper
        $updateRes = $this->putJson("/api/branches/{$this->branchOutlet->id}", [
            'name' => $this->branchOutlet->name,
            'address' => $this->branchOutlet->address,
            'phone' => $this->branchOutlet->phone,
            'receipt_paper' => '80',
        ]);
        $updateRes->assertStatus(200);

        $this->branchOutlet->refresh();
        $this->assertEquals('80', $this->branchOutlet->receipt_paper);
    }

    public function test_9_reports_and_audit_logs()
    {
        $salesReport = $this->getJson('/api/reports/sales');
        $salesReport->assertStatus(200);

        $inventoryReport = $this->getJson('/api/reports/inventory');
        $inventoryReport->assertStatus(200);

        $auditLogs = $this->getJson('/api/audit-trail');
        $auditLogs->assertStatus(200);
    }

    public function test_10_purchases_and_suppliers_flow()
    {
        // 1. Create or retrieve a supplier for head office
        $supplierRes = $this->postJson('/api/suppliers', [
            'name' => 'Nigerian Breweries Plc (E2E Test)',
            'phone' => '08033334444',
            'email' => 'orders@nbplc.test',
            'opening_balance' => 0,
        ]);
        $this->assertTrue(in_array($supplierRes->status(), [200, 201]));
        $supplierId = $supplierRes->json('data.id') ?? $supplierRes->json('id');

        $product = Product::where('branch_id', $this->headOffice->id)->first();
        $this->assertNotNull($product);

        // 2. Create purchase order
        $purchaseRes = $this->postJson('/api/purchases', [
            'supplier_id' => $supplierId,
            'branch_id' => $this->headOffice->id,
            'purchase_date' => now()->toDateString(),
            'status' => 'received',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 20,
                    'cost_price' => 1500.00,
                ]
            ],
            'amount_paid' => 15000.00, // Part-payment on purchase
            'payment_method' => 'bank_transfer',
        ]);

        if (!in_array($purchaseRes->status(), [200, 201])) {
            dump('purchaseRes error:', $purchaseRes->status(), $purchaseRes->json());
        }
        $this->assertTrue(in_array($purchaseRes->status(), [200, 201]), 'Purchase creation status');
        $purchaseId = $purchaseRes->json('data.id') ?? $purchaseRes->json('id');
        $this->assertNotNull($purchaseId);

        // 3. Verify supplier balance updated
        $supplierDetail = $this->getJson("/api/suppliers/{$supplierId}");
        $supplierDetail->assertStatus(200);

        // 4. Record supplier payment
        $payRes = $this->postJson("/api/suppliers/{$supplierId}/pay", [
            'amount' => 15000.00,
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
            'notes' => 'Settlement for purchase order',
        ]);
        $this->assertTrue(in_array($payRes->status(), [200, 201]), 'Supplier payment status');
    }

    public function test_11_stock_transfers_inter_branch_flow()
    {
        $product = Product::where('branch_id', $this->headOffice->id)->first();
        $this->assertNotNull($product);

        $initialSenderStock = (int) $product->current_stock;
        if ($initialSenderStock < 10) {
            $product->update(['current_stock' => 50]);
            $initialSenderStock = 50;
        }

        // 1. Dispatch transfer from Head Office to Branch Outlet
        $transferRes = $this->postJson('/api/inventory/transfer', [
            'from_branch_id' => $this->headOffice->id,
            'to_branch_id' => $this->branchOutlet->id,
            'reason' => 'E2E Inter-branch stock transfer',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 5,
                ]
            ],
        ]);

        if (!in_array($transferRes->status(), [200, 201])) {
            dump('transferRes error:', $transferRes->status(), $transferRes->json());
        }
        $this->assertTrue(in_array($transferRes->status(), [200, 201]), 'Transfer dispatch status');
    }

    public function test_12_expenses_and_salaries_flow()
    {
        // 1. Check expense categories
        $categoriesRes = $this->getJson('/api/expenses/categories');
        $categoriesRes->assertStatus(200);
        $categories = $categoriesRes->json('data') ?? [];
        $categoryId = !empty($categories) ? $categories[0]['id'] : 1;

        // 2. Record an operational expense
        $expenseRes = $this->postJson('/api/expenses', [
            'expense_category_id' => $categoryId,
            'amount' => 12500.00,
            'expense_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'description' => '50 Litres of diesel for head office generator',
        ]);

        if (!in_array($expenseRes->status(), [200, 201])) {
            dump('expenseRes error:', $expenseRes->status(), $expenseRes->json());
        }
        $this->assertTrue(in_array($expenseRes->status(), [200, 201]), 'Expense creation status');
    }

    public function test_13_catalogue_search_edge_cases()
    {
        // 1. Search for brand with apostrophe or special chars
        $searchRes = $this->getJson('/api/products?search=' . urlencode("33 Export"));
        $searchRes->assertStatus(200);

        // 2. Search for barcode
        $product = Product::whereNotNull('barcode')->first();
        if ($product) {
            $barcodeRes = $this->getJson('/api/products/search?q=' . urlencode($product->barcode));
            $barcodeRes->assertStatus(200);
        }
    }
}

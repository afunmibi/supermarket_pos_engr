<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Every outlet only ever works with its own book.
 *
 * A branch office must not see the head office's records, another branch's
 * records or another outlet's staff — in the listings, in the single-record
 * endpoints and in the audit trail.
 */
class BranchIsolationTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $headOffice;

    protected Branch $lekki;

    protected Branch $ikeja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Isolation Test Store',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->headOffice = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Head Office',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->lekki = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Lekki Branch',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->ikeja = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Ikeja Branch',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_a_branch_only_sees_its_own_customers(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $this->makeCustomer($this->headOffice, 'Head Office Buyer');
        $this->makeCustomer($this->lekki, 'Lekki Buyer');
        $this->makeCustomer($this->ikeja, 'Ikeja Buyer');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/customers')
            ->assertStatus(200)
            ->json('data.data');

        $names = array_column($rows, 'name');

        $this->assertContains('Lekki Buyer', $names);
        $this->assertNotContains('Head Office Buyer', $names);
        $this->assertNotContains('Ikeja Buyer', $names);
    }

    public function test_a_branch_cannot_open_another_branchs_customer(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $headOfficeCustomer = $this->makeCustomer($this->headOffice, 'Head Office Buyer');
        $ikejaCustomer = $this->makeCustomer($this->ikeja, 'Ikeja Buyer');

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/customers/'.$headOfficeCustomer->id)
            ->assertStatus(404);

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/customers/'.$ikejaCustomer->id)
            ->assertStatus(404);
    }

    public function test_a_customer_created_at_a_branch_belongs_to_that_branch(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $response = $this->actingAs($manager, 'sanctum')
            ->postJson('/api/customers', [
                'name' => 'New Lekki Customer',
                'type' => 'retail',
            ])
            ->assertStatus(201);

        $this->assertSame($this->lekki->id, $response->json('data.branch_id'));
    }

    public function test_a_branch_only_sees_its_own_suppliers(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $this->makeSupplier($this->headOffice, 'Head Office Supplier');
        $this->makeSupplier($this->lekki, 'Lekki Supplier');
        $this->makeSupplier($this->ikeja, 'Ikeja Supplier');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/suppliers')
            ->assertStatus(200)
            ->json('data.data');

        $names = array_column($rows, 'name');

        $this->assertContains('Lekki Supplier', $names);
        $this->assertNotContains('Head Office Supplier', $names);
        $this->assertNotContains('Ikeja Supplier', $names);
    }

    public function test_a_branch_cannot_open_another_branchs_supplier(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $headOfficeSupplier = $this->makeSupplier($this->headOffice, 'Head Office Supplier');

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/suppliers/'.$headOfficeSupplier->id)
            ->assertStatus(404);
    }

    public function test_a_supplier_created_at_a_branch_belongs_to_that_branch(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $response = $this->actingAs($manager, 'sanctum')
            ->postJson('/api/suppliers', ['name' => 'New Lekki Supplier'])
            ->assertStatus(201);

        $this->assertSame($this->lekki->id, $response->json('data.branch_id'));
    }

    public function test_a_branch_only_sees_its_own_products(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $this->makeProduct($this->headOffice, 'HO-001', 'Head Office Water');
        $this->makeProduct($this->lekki, 'LEK-001', 'Lekki Water');
        $this->makeProduct($this->ikeja, 'IKE-001', 'Ikeja Water');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/products')
            ->assertStatus(200)
            ->json('data.data');

        $names = array_column($rows, 'name');

        $this->assertContains('Lekki Water', $names);
        $this->assertNotContains('Head Office Water', $names);
        $this->assertNotContains('Ikeja Water', $names);
    }

    public function test_a_branch_only_sees_its_own_sales(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);
        $headOfficeCashier = $this->makeUser('cashier', $this->headOffice);
        $lekkiCashier = $this->makeUser('cashier', $this->lekki);

        $this->makeSale($this->headOffice, $headOfficeCashier, 'INV-HO-00001');
        $this->makeSale($this->lekki, $lekkiCashier, 'INV-LEK-00001');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/sales')
            ->assertStatus(200)
            ->json('data.data');

        $numbers = array_column($rows, 'invoice_number');

        $this->assertContains('INV-LEK-00001', $numbers);
        $this->assertNotContains('INV-HO-00001', $numbers);
    }

    public function test_a_branch_only_sees_its_own_purchases(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $this->makePurchase($this->headOffice, 'PUR-HO-00001');
        $this->makePurchase($this->lekki, 'PUR-LEK-00001');
        $this->makePurchase($this->ikeja, 'PUR-IKE-00001');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/purchases')
            ->assertStatus(200)
            ->json('data.data');

        $references = array_column($rows, 'reference');

        $this->assertContains('PUR-LEK-00001', $references);
        $this->assertNotContains('PUR-HO-00001', $references);
        $this->assertNotContains('PUR-IKE-00001', $references);
    }

    public function test_a_branch_only_sees_its_own_expenses(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);
        $category = ExpenseCategory::create([
            'business_id' => $this->business->id,
            'name' => 'Rent',
        ]);

        $this->makeExpense($this->headOffice, $category, 'Head Office Rent');
        $this->makeExpense($this->lekki, $category, 'Lekki Rent');
        $this->makeExpense($this->ikeja, $category, 'Ikeja Rent');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/expenses')
            ->assertStatus(200)
            ->json('data.data');

        $descriptions = array_column($rows, 'description');

        $this->assertContains('Lekki Rent', $descriptions);
        $this->assertNotContains('Head Office Rent', $descriptions);
        $this->assertNotContains('Ikeja Rent', $descriptions);
    }

    public function test_a_branch_only_sees_its_own_bank_accounts(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);

        $this->makeBankAccount($this->headOffice, 'Head Office Account');
        $this->makeBankAccount($this->lekki, 'Lekki Account');
        $this->makeBankAccount($this->ikeja, 'Ikeja Account');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/bank-accounts')
            ->assertStatus(200)
            ->json('data');

        $names = array_column($rows, 'account_name');

        $this->assertContains('Lekki Account', $names);
        $this->assertNotContains('Head Office Account', $names);
        $this->assertNotContains('Ikeja Account', $names);
    }

    public function test_a_branch_only_sees_its_own_staff(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);
        $manager->givePermissionTo('users.view');

        $this->makeUser('cashier', $this->headOffice, 'Head Office Cashier');
        $this->makeUser('cashier', $this->lekki, 'Lekki Cashier');

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/users')
            ->assertStatus(200)
            ->json('data.data');

        $names = array_column($rows, 'name');

        $this->assertContains('Lekki Cashier', $names);
        $this->assertNotContains('Head Office Cashier', $names);
    }

    public function test_a_branch_only_sees_the_audit_trail_of_its_own_staff(): void
    {
        $manager = $this->makeUser('manager', $this->lekki);
        $manager->givePermissionTo('settings.view');

        $headOfficeCashier = $this->makeUser('cashier', $this->headOffice);
        $lekkiCashier = $this->makeUser('cashier', $this->lekki);

        $this->actingAs($lekkiCashier, 'sanctum');
        Category::create([
            'business_id' => $this->business->id,
            'name' => 'Lekki Aisle',
        ]);

        $this->actingAs($headOfficeCashier, 'sanctum');
        Category::create([
            'business_id' => $this->business->id,
            'name' => 'Head Office Aisle',
        ]);

        $rows = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/audit-trail')
            ->assertStatus(200)
            ->json('data.data');

        $descriptions = array_column($rows, 'description');

        $this->assertContains('Created Category: Lekki Aisle', $descriptions);
        $this->assertNotContains('Created Category: Head Office Aisle', $descriptions);
    }

    public function test_a_branch_only_sees_the_transfers_it_took_part_in(): void
    {
        $admin = $this->makeUser('admin', $this->headOffice);
        $lekkiManager = $this->makeUser('manager', $this->lekki);
        $ikejaManager = $this->makeUser('manager', $this->ikeja);

        $headOfficeProduct = $this->makeProduct($this->headOffice, 'HO-001', 'Head Office Water');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->headOffice->id,
                'to_branch_id' => $this->lekki->id,
                'product_id' => $headOfficeProduct->id,
                'quantity' => 10,
                'reason' => 'Restock',
            ])
            ->assertStatus(201);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->headOffice->id,
                'to_branch_id' => $this->ikeja->id,
                'product_id' => $headOfficeProduct->id,
                'quantity' => 5,
                'reason' => 'Restock',
            ])
            ->assertStatus(201);

        $lekkiRows = $this->actingAs($lekkiManager, 'sanctum')
            ->getJson('/api/inventory/transfers')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertCount(1, $lekkiRows);
        $this->assertSame($this->lekki->id, $lekkiRows[0]['to_branch_id']);
        $this->assertSame('in', $lekkiRows[0]['direction']);

        $ikejaRows = $this->actingAs($ikejaManager, 'sanctum')
            ->getJson('/api/inventory/transfers')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertCount(1, $ikejaRows);
        $this->assertSame($this->ikeja->id, $ikejaRows[0]['to_branch_id']);
    }

    public function test_a_transfer_row_carries_the_products_that_moved(): void
    {
        $admin = $this->makeUser('admin', $this->headOffice);
        $lekkiManager = $this->makeUser('manager', $this->lekki);

        $first = $this->makeProduct($this->headOffice, 'HO-001', 'Head Office Water');
        $second = $this->makeProduct($this->headOffice, 'HO-002', 'Head Office Juice');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inventory/transfer', [
                'from_branch_id' => $this->headOffice->id,
                'to_branch_id' => $this->lekki->id,
                'items' => [
                    ['product_id' => $first->id, 'quantity' => 10],
                    ['product_id' => $second->id, 'quantity' => 4],
                ],
                'reason' => 'Weekend restock',
            ])
            ->assertStatus(201);

        $row = $this->actingAs($lekkiManager, 'sanctum')
            ->getJson('/api/inventory/transfers')
            ->assertStatus(200)
            ->json('data.data.0');

        // The details modal reads the items straight off the row, so every
        // product that moved has to be spelled out on it.
        $this->assertSame(2, $row['line_count']);
        $this->assertSame(14, $row['quantity']);
        $this->assertCount(2, $row['items']);
        $this->assertEqualsCanonicalizing(
            ['Head Office Water', 'Head Office Juice'],
            array_column($row['items'], 'product_name'),
        );

        $items = collect($row['items'])->keyBy('product_name');

        $this->assertSame(10, $items['Head Office Water']['quantity']);
        $this->assertSame(4, $items['Head Office Juice']['quantity']);
    }

    public function test_a_sale_carries_the_name_of_the_branch_that_made_it(): void
    {
        $cashier = $this->makeUser('cashier', $this->lekki);

        $product = $this->makeProduct($this->lekki, 'LEK-001', 'Lekki Water', 20);

        $response = $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 300],
                ],
            ])
            ->assertStatus(201);

        // The receipt prints the branch, so the sale has to name its outlet.
        $this->assertSame('Lekki Branch', $response->json('data.branch.name'));
        $this->assertSame($this->lekki->id, $response->json('data.branch_id'));
    }

    private function makeUser(string $role, Branch $branch, ?string $name = null): User
    {
        $user = User::create([
            'name' => $name ?? ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@isolation.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function makeCustomer(Branch $branch, string $name): Customer
    {
        return Customer::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => $name,
            'phone' => '+234 800 000 0000',
            'type' => 'retail',
            'opening_balance' => 0,
            'status' => 'active',
        ]);
    }

    private function makeSupplier(Branch $branch, string $name): Supplier
    {
        return Supplier::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => $name,
            'company' => $name.' Ltd',
            'phone' => '+234 800 111 2222',
            'opening_balance' => 0,
            'status' => 'active',
        ]);
    }

    private function makeProduct(Branch $branch, string $sku, string $name, int $stock = 50): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => $name,
            'sku' => $sku,
            'cost_price' => 100,
            'selling_price' => 150,
            'current_stock' => $stock,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function makePurchase(Branch $branch, string $reference): Purchase
    {
        return Purchase::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'reference' => $reference,
            'purchase_date' => now()->toDateString(),
            'subtotal' => 300,
            'total' => 300,
            'amount_paid' => 300,
            'balance' => 0,
            'payment_method' => 'cash',
            'status' => 'completed',
        ]);
    }

    private function makeExpense(Branch $branch, ExpenseCategory $category, string $description): Expense
    {
        return Expense::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'expense_category_id' => $category->id,
            'amount' => 5000,
            'description' => $description,
            'payment_method' => 'cash',
            'expense_date' => now()->toDateString(),
        ]);
    }

    private function makeBankAccount(Branch $branch, string $accountName): BankAccount
    {
        return BankAccount::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'bank_name' => 'Moniepoint',
            'account_name' => $accountName,
            'account_number' => '+234 800 '.substr(md5($accountName), 0, 6),
        ]);
    }

    private function makeSale(Branch $branch, User $cashier, string $invoiceNumber): Sale
    {
        return Sale::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'invoice_number' => $invoiceNumber,
            'receipt_number' => 'RCT-'.uniqid(),
            'sale_date' => now(),
            'subtotal' => 300,
            'total' => 300,
            'amount_paid' => 300,
            'balance' => 0,
            'cost_of_goods' => 200,
            'gross_profit' => 100,
            'status' => 'completed',
            'payment_status' => 'paid',
            'cashier_name' => $cashier->name,
        ]);
    }
}

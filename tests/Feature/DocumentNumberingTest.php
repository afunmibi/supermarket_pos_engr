<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Document numbers must never be reused.
 *
 * Sales and purchases use SoftDeletes, and the unique indexes on
 * invoice_number / receipt_number / reference count deleted rows too. A void
 * keeps its row (only its status changes), but if a row is ever soft-deleted —
 * by a future delete action, an admin clean-up or a direct query — the next
 * document must still avoid its number. These tests pin that behaviour.
 */
class DocumentNumberingTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $branch;

    protected User $admin;

    protected Product $product;

    protected Customer $customer;

    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Numbering Test Store',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Numbering Admin',
            'email' => 'numbering@example.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->product = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Numbering Drink',
            'sku' => 'NUM-0001',
            'selling_price' => 500,
            'cost_price' => 300,
            'current_stock' => 100,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // The customer and the supplier belong to the outlet that sells to and
        // buys from them.
        $this->customer = Customer::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Numbering Customer',
            'phone' => '08000000000',
        ]);

        $this->supplier = Supplier::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'name' => 'Numbering Supplier',
        ]);
    }

    public function test_a_voided_sale_still_advances_the_invoice_number(): void
    {
        $first = $this->recordSale();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/sales/{$first->id}/void", ['reason' => 'Test void'])
            ->assertStatus(200);

        $this->assertSame('void', $first->fresh()->status);

        $second = $this->recordSale();

        $this->assertNotSame($first->invoice_number, $second->invoice_number);
        $this->assertNotSame($first->receipt_number, $second->receipt_number);
    }

    public function test_a_sale_can_be_recorded_after_a_previous_row_was_soft_deleted(): void
    {
        $first = $this->recordSale();
        $firstInvoice = $first->invoice_number;
        $firstReceipt = $first->receipt_number;

        // A soft delete leaves the number in the unique index.
        $first->delete();
        $this->assertSoftDeleted('sales', ['id' => $first->id]);

        $second = $this->recordSale();

        $this->assertSame('completed', $second->status);
        $this->assertNotSame($firstInvoice, $second->invoice_number);
        $this->assertNotSame($firstReceipt, $second->receipt_number);
    }

    public function test_a_purchase_can_be_recorded_after_a_previous_row_was_soft_deleted(): void
    {
        $first = $this->recordPurchase();
        $firstReference = $first->reference;

        $first->delete();
        $this->assertSoftDeleted('purchases', ['id' => $first->id]);

        $second = $this->recordPurchase();

        $this->assertNotSame($firstReference, $second->reference);
    }

    private function recordSale(): Sale
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/sales', [
                'customer_id' => $this->customer->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 1, 'selling_price' => 500],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 500],
                ],
            ])
            ->assertStatus(201);

        return Sale::withTrashed()->latest('id')->firstOrFail();
    }

    private function recordPurchase(): Purchase
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/purchases', [
                'supplier_id' => $this->supplier->id,
                'purchase_date' => now()->toDateString(),
                'status' => 'received',
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 5, 'cost_price' => 300],
                ],
            ])
            ->assertStatus(201);

        return Purchase::withTrashed()->latest('id')->firstOrFail();
    }
}

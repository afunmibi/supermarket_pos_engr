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

/**
 * The "Save PDF (58mm)" button on the sale-completed modal downloads the same
 * receipt the thermal printer produces.
 *
 * The button used to call a handler that did not exist, which crashed the whole
 * screen through the error boundary right after a sale was recorded. These tests
 * pin the endpoint the button calls so the failure cannot come back unnoticed.
 */
class ReceiptPdfTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'T-O Glamour Multi-Dynamic Company',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
            'address' => 'Isale Ake, Abeokuta, Nigeria',
            'receipt_footer' => 'Thank you for your patronage.',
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
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_a_recorded_sale_receipt_can_be_downloaded_as_a_pdf(): void
    {
        $cashier = $this->makeCashier($this->mainStore);
        $sale = $this->recordSale($cashier, $this->mainStore, 'Bag of Rice');

        $response = $this->actingAs($cashier, 'sanctum')
            ->get("/api/sales/{$sale->id}/receipt-pdf");

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_receipt_pdf_is_scoped_to_the_signed_in_branch(): void
    {
        $outletCashier = $this->makeCashier($this->outlet);
        $mainStoreCashier = $this->makeCashier($this->mainStore);

        $outletSale = $this->recordSale($outletCashier, $this->outlet, 'Bottle Water');

        // A main store user must not be able to pull another branch's receipt.
        $this->actingAs($mainStoreCashier, 'sanctum')
            ->get("/api/sales/{$outletSale->id}/receipt-pdf")
            ->assertStatus(404);

        // The owner of the sale still gets it.
        $this->actingAs($outletCashier, 'sanctum')
            ->get("/api/sales/{$outletSale->id}/receipt-pdf")
            ->assertStatus(200);
    }

    public function test_a_cashier_without_the_sales_view_permission_cannot_download_a_receipt(): void
    {
        $cashier = $this->makeCashier($this->mainStore);
        $sale = $this->recordSale($cashier, $this->mainStore, 'Peak Milk');

        $cashier->syncRoles([]);

        $this->actingAs($cashier, 'sanctum')
            ->get("/api/sales/{$sale->id}/receipt-pdf")
            ->assertStatus(403);
    }

    public function test_the_receipt_pdf_can_be_saved_for_an_80mm_roll(): void
    {
        $cashier = $this->makeCashier($this->mainStore);
        $sale = $this->recordSale($cashier, $this->mainStore, 'Bag of Rice');

        $this->actingAs($cashier, 'sanctum')
            ->get("/api/sales/{$sale->id}/receipt-pdf?paper=80")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_carton_sale_receipt_uses_the_carton_unit(): void
    {
        $cashier = $this->makeCashier($this->mainStore);

        $product = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'name' => 'Malt Drink 33cl',
            'sku' => 'RCT-CARTON-'.uniqid(),
            'cost_price' => 300,
            'selling_price' => 400,
            'three_piece_price' => 1100,
            'carton_price' => 4200,
            'pieces_per_carton' => 12,
            'current_stock' => 48,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'sell_unit' => 'carton',
                    'selling_price' => 4200,
                ]],
                'payments' => [[
                    'payment_method' => 'cash',
                    'amount' => 8400,
                ]],
            ])
            ->assertStatus(201);

        $sale = Sale::latest('id')->firstOrFail();

        $this->assertSame(24, $product->fresh()->current_stock);

        $this->actingAs($cashier, 'sanctum')
            ->get("/api/sales/{$sale->id}/receipt-pdf")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }

    private function recordSale(User $cashier, Branch $branch, string $productName): Sale
    {
        $product = Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => $productName,
            'sku' => 'RCT-'.uniqid(),
            'cost_price' => 5000,
            'selling_price' => 8000,
            'current_stock' => 50,
            'status' => 'active',
        ]);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sales', [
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
            ])
            ->assertStatus(201);

        return Sale::latest('id')->firstOrFail();
    }

    private function makeCashier(Branch $branch): User
    {
        $user = User::create([
            'name' => 'Receipt Cashier',
            'email' => 'receipt.cashier.'.uniqid().'@test.com',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole('cashier');

        return $user;
    }
}

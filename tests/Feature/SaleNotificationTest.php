<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Notifications\SaleActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class SaleNotificationTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainBranch;

    protected Branch $ikejaBranch;

    protected User $admin;

    protected User $mainCashier;

    protected User $ikejaManager;

    protected User $mainManager;

    protected Product $mainProduct;

    protected Product $ikejaProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Notification Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
            'allow_negative_stock' => false,
        ]);

        $this->mainBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->ikejaBranch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Ikeja Branch',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('Head Office Admin', 'admin@notify.test', 'admin', $this->mainBranch);
        $this->mainCashier = $this->makeUser('Main Cashier', 'main.cashier@notify.test', 'cashier', $this->mainBranch);
        $this->mainManager = $this->makeUser('Main Manager', 'main.manager@notify.test', 'manager', $this->mainBranch);
        $this->ikejaManager = $this->makeUser('Ikeja Manager', 'ikeja.manager@notify.test', 'manager', $this->ikejaBranch);

        $this->mainProduct = $this->makeProduct($this->mainBranch, 'MAIN-SKU-1', 20, 5000, 8000);
        $this->ikejaProduct = $this->makeProduct($this->ikejaBranch, 'IKJ-SKU-1', 20, 4000, 7000);

        Customer::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainBranch->id,
            'name' => 'Walk-in Customer',
            'type' => 'walk_in',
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

    private function makeProduct(Branch $branch, string $sku, int $stock, float $cost, float $price): Product
    {
        return Product::create([
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'name' => 'Product '.$sku,
            'sku' => $sku,
            'cost_price' => $cost,
            'selling_price' => $price,
            'current_stock' => $stock,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
    }

    private function recordSale(User $cashier, Product $product, int $quantity = 2): mixed
    {
        return $this->actingAs($cashier, 'sanctum')->postJson('/api/sales', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'selling_price' => (float) $product->selling_price,
                ],
            ],
            'payments' => [
                ['payment_method' => 'cash', 'amount' => $quantity * (float) $product->selling_price],
            ],
        ]);
    }

    public function test_a_sale_notifies_the_admin_and_the_branch_manager()
    {
        $this->recordSale($this->mainCashier, $this->mainProduct)->assertStatus(201);

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(1, $this->mainManager->notifications()->count());

        $notification = $this->admin->notifications()->first();
        $data = $notification->data;

        $this->assertSame(SaleActivityNotification::TYPE_SALE_COMPLETED, $data['type']);
        $this->assertSame('Main Store', $data['branch_name']);
        $this->assertSame('Main Cashier', $data['cashier_name']);
        $this->assertSame(16000.0, (float) $data['total']);
        $this->assertSame(1, (int) $data['items_count']);

        $this->assertSame(0, $this->ikejaManager->notifications()->count());
        $this->assertSame(0, $this->mainCashier->notifications()->count());
    }

    public function test_sales_at_a_second_branch_also_notify_the_admin()
    {
        $this->recordSale($this->mainCashier, $this->mainProduct)->assertStatus(201);

        $ikejaCashier = $this->makeUser('Ikeja Cashier', 'ikeja.cashier@notify.test', 'cashier', $this->ikejaBranch);
        $this->recordSale($ikejaCashier, $this->ikejaProduct)->assertStatus(201);

        $this->assertSame(2, $this->admin->notifications()->count());
        $this->assertSame(1, $this->ikejaManager->notifications()->count());

        $branches = $this->admin->notifications->map(fn ($notification) => $notification->data['branch_name'])->sort()->values()->all();

        $this->assertSame(['Ikeja Branch', 'Main Store'], $branches);
    }

    public function test_admin_notification_feed_tracks_unread_and_read_state()
    {
        $this->recordSale($this->mainCashier, $this->mainProduct)->assertStatus(201);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/notifications/unread-count')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 1);

        $list = $this->getJson('/api/notifications')->assertStatus(200)->assertJsonPath('unread_count', 1);
        $notificationId = $list->json('data.data.0.id');

        $this->assertSame('New sale at Main Store', $list->json('data.data.0.title'));
        $this->getJson('/api/notifications?type=sale_completed')->assertStatus(200)->assertJsonCount(1, 'data.data');
        $this->getJson('/api/notifications?type=sale_returned')->assertStatus(200)->assertJsonCount(0, 'data.data');

        $this->postJson("/api/notifications/{$notificationId}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 0);

        $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.count', 0);

        $this->recordSale($this->mainCashier, $this->mainProduct)->assertStatus(201);

        $this->assertSame(2, $this->admin->notifications()->count());
        $this->assertSame(1, $this->admin->unreadNotifications()->count());

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('data.marked', 1);

        $this->assertSame(0, $this->admin->unreadNotifications()->count());
    }

    public function test_voiding_and_returning_a_sale_are_reported_to_the_admin()
    {
        $saleId = $this->recordSale($this->mainCashier, $this->mainProduct)->json('data.id');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/sales/{$saleId}/void")
            ->assertStatus(200);

        $types = $this->admin->notifications()->pluck('data')->map(fn ($data) => $data['type'])->all();

        $this->assertContains(SaleActivityNotification::TYPE_SALE_VOIDED, $types);
    }

    public function test_admin_sees_sales_from_every_branch_while_staff_are_scoped_to_theirs()
    {
        $this->recordSale($this->mainCashier, $this->mainProduct)->assertStatus(201);

        $ikejaCashier = $this->makeUser('Ikeja Cashier Two', 'ikeja.cashier2@notify.test', 'cashier', $this->ikejaBranch);
        $this->recordSale($ikejaCashier, $this->ikejaProduct)->assertStatus(201);

        $adminView = $this->actingAs($this->admin, 'sanctum')->getJson('/api/sales')->assertStatus(200);
        $this->assertSame(2, $adminView->json('data.total'));

        $filtered = $this->getJson("/api/sales?branch_id={$this->ikejaBranch->id}")->assertStatus(200);
        $this->assertSame(1, $filtered->json('data.total'));
        $this->assertSame('Ikeja Branch', $filtered->json('data.data.0.branch.name'));

        $cashierView = $this->actingAs($this->mainCashier, 'sanctum')->getJson('/api/sales')->assertStatus(200);
        $this->assertSame(1, $cashierView->json('data.total'));
        $this->assertSame('Main Store', $cashierView->json('data.data.0.branch.name'));
    }

    public function test_dashboard_reports_branch_performance_for_admins_only()
    {
        $this->recordSale($this->mainCashier, $this->mainProduct)->assertStatus(201);

        $adminDashboard = $this->actingAs($this->admin, 'sanctum')->getJson('/api/dashboard')->assertStatus(200);
        $this->assertTrue($adminDashboard->json('data.is_business_wide'));
        $this->assertSame('Main Store', $adminDashboard->json('data.branch_performance.0.branch_name'));

        $cashierDashboard = $this->actingAs($this->mainCashier, 'sanctum')->getJson('/api/dashboard')->assertStatus(200);
        $this->assertFalse($cashierDashboard->json('data.is_business_wide'));
        $this->assertCount(0, $cashierDashboard->json('data.branch_performance'));
    }
}

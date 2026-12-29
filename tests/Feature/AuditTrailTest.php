<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::create([
            'name' => 'Audit Test Store',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->user = User::create([
            'name' => 'Audit Admin',
            'email' => 'audit_admin@example.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'is_active' => true,
        ]);

        $this->seedRolePermissions();
        $this->user->assignRole('admin');

        $this->actingAs($this->user, 'sanctum');
    }

    public function test_model_changes_are_written_to_the_audit_log(): void
    {
        $category = Category::create([
            'business_id' => $this->business->id,
            'name' => 'Beverages',
            'description' => 'Drinks aisle',
        ]);

        $category->update(['name' => 'Soft Drinks']);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $this->business->id,
            'module' => 'Category',
            'record_id' => $category->id,
            'action' => 'created',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'Category',
            'record_id' => $category->id,
            'action' => 'updated',
        ]);

        $this->assertSame(
            'Soft Drinks',
            AuditLog::where('module', 'Category')->where('action', 'updated')->first()->new_values['name']
        );
    }

    public function test_audit_trail_endpoint_returns_filtered_events(): void
    {
        Category::create(['business_id' => $this->business->id, 'name' => 'Groceries']);
        Category::create(['business_id' => $this->business->id, 'name' => 'Toiletries']);

        $response = $this->getJson('/api/audit-trail');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'data' => [
                        ['id', 'action', 'module', 'record_type', 'record_id', 'description', 'created_at'],
                    ],
                    'current_page',
                    'last_page',
                    'total',
                ],
                'summary' => ['by_action', 'total'],
            ]);

        $this->assertGreaterThanOrEqual(2, $response->json('data.total'));
        $this->assertGreaterThanOrEqual(2, $response->json('summary.by_action.created'));

        // Filtering by module narrows the log to the two categories created here.
        $categories = $this->getJson('/api/audit-trail?module=Category');
        $categories->assertStatus(200);
        $this->assertSame(2, $categories->json('data.total'));
        $this->assertSame(2, $categories->json('summary.by_action.created'));

        $filtered = $this->getJson('/api/audit-trail?module=Category&action=updated');
        $filtered->assertStatus(200);
        $this->assertSame(0, $filtered->json('data.total'));
    }

    public function test_audit_trail_does_not_leak_other_businesses(): void
    {
        $otherBusiness = Business::create(['name' => 'Other Store']);

        Category::create(['business_id' => $otherBusiness->id, 'name' => 'Hidden Category']);

        $response = $this->getJson('/api/audit-trail');

        $response->assertStatus(200);

        $recordIds = collect($response->json('data.data'))->pluck('business_id')->unique()->all();

        foreach ($recordIds as $businessId) {
            $this->assertSame($this->business->id, $businessId);
        }
    }
}

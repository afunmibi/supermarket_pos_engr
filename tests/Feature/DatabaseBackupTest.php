<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Backup Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_download_a_sql_database_backup(): void
    {
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin, 'sanctum')
            ->get('/api/settings/database-backup');

        $response->assertStatus(200);
        $this->assertStringContainsString('.sql', (string) $response->headers->get('content-disposition'));

        $sql = $response->streamedContent();
        $this->assertStringContainsString('-- POS Database Backup', $sql);
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('Backup Test Business', $sql);
    }

    public function test_non_admin_cannot_download_a_database_backup(): void
    {
        foreach (['manager', 'cashier'] as $role) {
            $user = $this->makeUser($role);

            $this->actingAs($user, 'sanctum')
                ->getJson('/api/settings/database-backup')
                ->assertStatus(403);
        }
    }

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@backup.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->mainStore->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}


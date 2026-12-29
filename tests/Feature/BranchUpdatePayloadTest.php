<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

class BranchUpdatePayloadTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    public function test_the_exact_payload_the_branch_form_sends_is_accepted(): void
    {
        $this->seedRolePermissions();

        $business = Business::create([
            'name' => 'Branch Update Test',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $branch = Branch::create([
            'business_id' => $business->id,
            'name' => 'Leme Branch 2',
            'address' => '15 Admiralty Way, Lekki Phase 1, Lagos, Nigeria',
            'phone' => '+234 806 543 2109',
            'email' => 'lekki@felixdrinks.com',
            'is_default' => false,
            'is_active' => true,
        ]);

        $admin = User::create([
            'name' => 'Branch Admin',
            'email' => 'branch.admin@test.com',
            'password' => bcrypt('password123'),
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $admin->assignRole('admin');

        // Exactly what BranchList.jsx PUTs when saving the edit modal.
        $response = $this->actingAs($admin, 'sanctum')
            ->putJson("/api/branches/{$branch->id}", [
                'name' => 'Leme Branch 2',
                'address' => '15 Admiralty Way, Lekki Phase 1, Lagos, Nigeria',
                'phone' => '+234 806 543 2109',
                'email' => 'lekki@felixdrinks.com',
                'manager_name' => null,
                'is_default' => false,
                'is_active' => true,
            ]);

        $response->assertStatus(200);

        // The activate/deactivate toggle sends only is_active.
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/branches/{$branch->id}", ['is_active' => false])
            ->assertStatus(200);
    }
}

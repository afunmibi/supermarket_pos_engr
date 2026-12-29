<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchMessage;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * Head office to branch office chat.
 *
 * Head office staff can work in every branch conversation; branch staff only
 * ever see their own branch.
 */
class ChatTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $mainStore;

    protected Branch $ikeja;

    protected Branch $lekki;

    protected User $admin;

    protected User $ikejaCashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Chat Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->mainStore = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->ikeja = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Ikeja Branch',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->lekki = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Lekki Branch',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('admin', $this->mainStore, 'chat.admin@chat.test');
        $this->ikejaCashier = $this->makeUser('cashier', $this->ikeja, 'chat.cashier@chat.test');
    }

    public function test_head_office_sees_every_branch_conversation(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/chat/conversations')
            ->assertStatus(200)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.branch_name', 'Ikeja Branch');
    }

    public function test_branch_staff_only_sees_their_own_conversation(): void
    {
        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->getJson('/api/chat/conversations')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.branch_id', $this->ikeja->id)
            ->assertJsonPath('data.0.branch_name', 'Ikeja Branch');
    }

    public function test_the_head_office_can_post_to_a_branch(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/chat/messages', [
                'branch_id' => $this->ikeja->id,
                'body' => 'Please confirm the shelf stock.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.body', 'Please confirm the shelf stock.');

        $this->assertDatabaseHas('branch_messages', [
            'branch_id' => $this->ikeja->id,
            'sender_id' => $this->admin->id,
            'body' => 'Please confirm the shelf stock.',
        ]);
    }

    public function test_a_branch_can_reply_to_the_head_office(): void
    {
        BranchMessage::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->ikeja->id,
            'sender_id' => $this->admin->id,
            'body' => 'Please confirm the shelf stock.',
        ]);

        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->postJson('/api/chat/messages', [
                'branch_id' => $this->ikeja->id,
                'body' => 'Shelves are restocked.',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('branch_messages', [
            'branch_id' => $this->ikeja->id,
            'sender_id' => $this->ikejaCashier->id,
            'body' => 'Shelves are restocked.',
        ]);
    }

    public function test_branch_staff_cannot_read_another_branch_conversation(): void
    {
        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->getJson('/api/chat/messages?branch_id='.$this->lekki->id)
            ->assertStatus(403);
    }

    public function test_branch_staff_cannot_post_to_another_branch_conversation(): void
    {
        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->postJson('/api/chat/messages', [
                'branch_id' => $this->lekki->id,
                'body' => 'Hello from Ikeja',
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('branch_messages', ['body' => 'Hello from Ikeja']);
    }

    public function test_a_message_must_not_be_empty(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/chat/messages', [
                'branch_id' => $this->ikeja->id,
                'body' => '   ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('body');
    }

    public function test_unread_messages_are_counted_and_can_be_cleared(): void
    {
        BranchMessage::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->ikeja->id,
            'sender_id' => $this->admin->id,
            'body' => 'Please confirm the shelf stock.',
        ]);

        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->getJson('/api/chat/unread')
            ->assertStatus(200)
            ->assertJsonPath('data.unread', 1);

        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->postJson('/api/chat/read', ['branch_id' => $this->ikeja->id])
            ->assertStatus(200)
            ->assertJsonPath('data.marked', 1);

        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->getJson('/api/chat/unread')
            ->assertStatus(200)
            ->assertJsonPath('data.unread', 0);
    }

    public function test_own_messages_are_never_counted_as_unread(): void
    {
        BranchMessage::create([
            'business_id' => $this->business->id,
            'branch_id' => $this->ikeja->id,
            'sender_id' => $this->ikejaCashier->id,
            'body' => 'Shelves are restocked.',
        ]);

        $this->actingAs($this->ikejaCashier, 'sanctum')
            ->getJson('/api/chat/unread')
            ->assertStatus(200)
            ->assertJsonPath('data.unread', 0);
    }

    private function makeUser(string $role, Branch $branch, string $email): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}

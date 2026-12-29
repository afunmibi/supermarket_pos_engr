<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Todo;
use App\Models\User;
use App\Reminders\TodoReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * The to-do list and the reminder bell belong to the administrator.
 *
 * Every role holds `dashboard.view`, so the list used to be open to cashiers,
 * storekeepers, managers and accountants alike. It now rides on its own
 * `todos.manage` permission, granted to administrators only.
 */
class TodoAdminOnlyTest extends TestCase
{
    use RefreshDatabase, SeedsRolePermissions;

    protected Business $business;

    protected Branch $branch;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->business = Business::create([
            'name' => 'Todo Access Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('admin');
    }

    public function test_staff_cannot_read_the_todo_list(): void
    {
        foreach (['cashier', 'storekeeper', 'manager', 'accountant'] as $role) {
            $staff = $this->makeUser($role);

            $this->actingAs($staff, 'sanctum')
                ->getJson('/api/todos')
                ->assertStatus(403);
        }
    }

    public function test_staff_cannot_write_to_the_todo_list(): void
    {
        $staff = $this->makeUser('cashier');
        $todo = $this->makeTodo('Restock Heineken');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/todos', [
                'title' => 'Sneaky to-do',
                'due_date' => now()->addDay()->toDateString(),
            ])
            ->assertStatus(403);

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/todos/{$todo->id}", ['title' => 'Renamed'])
            ->assertStatus(403);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/todos/{$todo->id}/toggle")
            ->assertStatus(403);

        $this->actingAs($staff, 'sanctum')
            ->deleteJson("/api/todos/{$todo->id}")
            ->assertStatus(403);

        // Nothing was changed on the way through.
        $this->assertDatabaseHas('todos', ['id' => $todo->id, 'title' => 'Restock Heineken']);
    }

    public function test_an_administrator_keeps_the_todo_list(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/todos')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/todos', [
                'title' => 'Renew business permit',
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Renew business permit');
    }

    public function test_the_dashboard_hides_the_todo_list_from_staff(): void
    {
        $this->makeTodo('Restock Heineken', $this->admin->id);

        $data = $this->actingAs($this->makeUser('manager'), 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertFalse($data['can_view_todos']);
        $this->assertEmpty($data['upcoming_todos']);
    }

    public function test_the_dashboard_shows_the_todo_list_to_an_administrator(): void
    {
        $this->makeTodo('Restock Heineken', $this->admin->id);

        $data = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($data['can_view_todos']);
        $this->assertSame('Restock Heineken', $data['upcoming_todos'][0]['title']);
    }

    public function test_staff_are_never_rung_by_the_reminder_bell(): void
    {
        $staff = $this->makeUser('accountant');

        $todo = Todo::create([
            'business_id' => $this->business->id,
            'user_id' => $staff->id,
            'title' => 'Pay suppliers',
            'due_date' => now()->addDay()->toDateString(),
        ]);

        // The reminder is not sent, and the to-do is left unmarked.
        $this->assertSame(0, TodoReminders::dispatchFor($staff));
        $this->assertSame(0, $staff->notifications()->count());
        $this->assertNull($todo->fresh()->last_reminded_on);

        // Opening the dashboard does not ring it either.
        $this->actingAs($staff, 'sanctum')->getJson('/api/dashboard')->assertStatus(200);

        $this->assertSame(0, $staff->notifications()->count());
    }

    public function test_an_administrator_is_still_rung_by_the_reminder_bell(): void
    {
        $this->makeTodo('Pay suppliers', $this->admin->id);

        $this->assertSame(1, TodoReminders::dispatchFor($this->admin));
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_the_daily_reminder_sweep_skips_staff(): void
    {
        $staff = $this->makeUser('storekeeper');

        Todo::create([
            'business_id' => $this->business->id,
            'user_id' => $staff->id,
            'title' => 'Count stock',
            'due_date' => now()->addDay()->toDateString(),
        ]);

        $this->makeTodo('Call the accountant', $this->admin->id);

        $this->assertSame(1, TodoReminders::dispatchAll());

        $this->assertSame(0, $staff->notifications()->count());
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.uniqid().'@todoaccess.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function makeTodo(string $title, ?int $ownerId = null): Todo
    {
        return Todo::create([
            'business_id' => $this->business->id,
            'user_id' => $ownerId ?? $this->admin->id,
            'title' => $title,
            // Two days away: inside the three day reminder window.
            'due_date' => now()->addDays(2)->toDateString(),
        ]);
    }
}

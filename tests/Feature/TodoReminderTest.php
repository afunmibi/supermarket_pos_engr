<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Todo;
use App\Models\User;
use App\Notifications\TodoReminderNotification;
use App\Reminders\TodoReminders;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolePermissions;
use Tests\TestCase;

/**
 * A to-do is a dated reminder. It starts ringing the bell three days before
 * the date, rings once a day after that, and the date itself is the final
 * alert. Ticking it off stops the ringing.
 */
class TodoReminderTest extends TestCase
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
            'name' => 'Reminder Test Business',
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
            'name' => 'Admin User',
            'email' => 'admin@reminder.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->admin->assignRole('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_to_do_starts_ringing_three_days_before_its_date_and_rings_daily(): void
    {
        Carbon::setTestNow('2026-11-01 09:00:00');

        $todo = $this->makeTodo('Restock Heineken', now()->addDays(3));

        $this->assertSame(1, TodoReminders::dispatchFor($this->admin));
        $this->assertSame(1, $this->admin->notifications()->count());

        $notification = $this->admin->notifications()->first();
        $this->assertSame('todo_reminder', $notification->data['type']);
        $this->assertSame(3, $notification->data['days_left']);
        $this->assertFalse($notification->data['is_final']);
        $this->assertSame('/todos', $notification->data['url']);

        // Opening the dashboard twice in one day must not stack duplicate bells.
        $this->assertSame(0, TodoReminders::dispatchFor($this->admin));
        $this->assertSame(1, $this->admin->notifications()->count());

        // The next day it rings again, all the way to the date.
        Carbon::setTestNow('2026-11-02 09:00:00');
        $this->assertSame(1, TodoReminders::dispatchFor($this->admin));
        $this->assertSame(2, $this->admin->notifications()->count());

        Carbon::setTestNow('2026-11-04 09:00:00');
        $this->assertSame(1, TodoReminders::dispatchFor($this->admin));

        $latest = $this->admin->notifications()->latest('created_at')->first();
        $this->assertSame(0, $latest->data['days_left']);
        $this->assertTrue($latest->data['is_final']);
        $this->assertSame('Today: Restock Heineken', $latest->data['title']);
    }

    public function test_a_to_do_further_than_three_days_away_stays_silent(): void
    {
        $this->makeTodo('Pay suppliers', now()->addDays(4));

        $this->assertSame(0, TodoReminders::dispatchFor($this->admin));
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_ticking_a_to_do_off_stops_the_reminder(): void
    {
        $todo = $this->makeTodo('Count stock', now()->addDay());

        TodoReminders::dispatchFor($this->admin);
        $this->assertSame(1, $this->admin->notifications()->count());

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/todos/{$todo->id}/toggle")
            ->assertStatus(200)
            ->assertJsonPath('data.is_done', true);

        $this->assertSame(0, TodoReminders::dispatchFor($this->admin));
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_opening_the_dashboard_rings_the_bell(): void
    {
        $this->makeTodo('Call the accountant', now()->addDays(2));

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.upcoming_todos.0.title', 'Call the accountant')
            ->assertJsonPath('data.upcoming_todos.0.days_left', 2);

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(TodoReminderNotification::TYPE, $this->admin->notifications()->first()->data['type']);
    }

    public function test_a_to_do_is_saved_with_its_date_and_listed_for_its_owner(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/todos', [
                'title' => 'Renew business permit',
                'details' => 'Take the old certificate along',
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Renew business permit')
            ->assertJsonPath('data.days_left', 10);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/todos')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Renew business permit');
    }

    public function test_a_to_do_needs_a_title_and_a_date(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/todos', ['title' => '', 'due_date' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'due_date']);
    }

    public function test_moving_a_date_re_arms_the_reminder(): void
    {
        Carbon::setTestNow('2026-11-01 09:00:00');

        $todo = $this->makeTodo('Stock take', now()->addDays(10));

        // Pretend it already rang today, then push the date into the window.
        $todo->forceFill(['last_reminded_on' => '2026-11-01'])->save();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/todos/{$todo->id}", ['due_date' => now()->addDays(2)->toDateString()])
            ->assertStatus(200)
            ->assertJsonPath('data.days_left', 2);

        // The old "already reminded today" mark is cleared, so the to-do rings
        // again straight away for its new date.
        $this->assertSame(now()->toDateString(), $todo->fresh()->last_reminded_on?->toDateString());
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_one_users_to_dos_are_invisible_to_another(): void
    {
        $other = User::create([
            'name' => 'Other Admin',
            'email' => 'other@reminder.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $other->assignRole('admin');

        $todo = $this->makeTodo('Private reminder', now()->addDays(5));

        $this->actingAs($other, 'sanctum')
            ->getJson('/api/todos')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->actingAs($other, 'sanctum')
            ->deleteJson("/api/todos/{$todo->id}")
            ->assertStatus(404);
    }

    public function test_deleting_a_to_do_removes_it_from_the_list(): void
    {
        $todo = $this->makeTodo('Old reminder', now()->addDays(6));

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/todos/{$todo->id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('todos', ['id' => $todo->id]);
    }

    private function makeTodo(string $title, Carbon $dueDate): Todo
    {
        return Todo::create([
            'business_id' => $this->business->id,
            'user_id' => $this->admin->id,
            'title' => $title,
            'due_date' => $dueDate->toDateString(),
        ]);
    }
}

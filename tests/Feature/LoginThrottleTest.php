<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Login must be rate limited so an attacker cannot guess passwords by trying
 * thousands of combinations against the API.
 */
class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected Business $business;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('login|blocked@throttle.test|127.0.0.1');

        $this->business = Business::create([
            'name' => 'Throttle Test Business',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
        ]);

        $this->branch = Branch::create([
            'business_id' => $this->business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function test_repeated_failed_logins_are_eventually_throttled(): void
    {
        $payload = [
            'email' => 'blocked@throttle.test',
            'password' => 'wrong-password',
        ];

        // The configured limit is five attempts per minute, so the sixth is
        // rejected before the credentials are even checked.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/auth/login', $payload)->assertStatus(422);
        }

        $this->postJson('/api/auth/login', $payload)->assertStatus(429);
    }

    public function test_a_successful_login_still_works_below_the_limit(): void
    {
        $user = User::create([
            'name' => 'Throttle User',
            'email' => 'allowed@throttle.test',
            'password' => bcrypt('password123'),
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertStatus(200)->assertJsonPath('success', true);
    }
}

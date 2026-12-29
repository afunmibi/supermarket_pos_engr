<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Branch> */
class BranchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            //
            // NOTE: business_id is set explicitly by tests or via for($business).
            //
            //
            //
            //
            //
            'name' => fake()->unique()->words(3, true).' Outlet',
            'address' => fake()->address(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'manager_name' => fake()->name(),
            'is_default' => false,
            'is_active' => true,
        ];
    }
}

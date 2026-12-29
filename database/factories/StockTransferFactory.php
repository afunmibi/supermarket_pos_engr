<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Business;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockTransfer> */
class StockTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'sending_branch_id' => Branch::factory(),
            'receiving_branch_id' => Branch::factory(),
            'reference' => 'TR-'.strtoupper(uniqid()),
            'status' => 'pending_sender',
            'notes' => null,
            'total_value' => 0,
            'created_by' => User::factory(),
            'confirmed_by' => null,
            'confirmed_at' => null,
        ];
    }

    /**
     * Set the sending and receiving branches.
     */
    public function between(Branch $sending, Branch $receiving): static
    {
        return $this->state(fn (array $attributes) => [
            'sending_branch_id' => $sending->id,
            'receiving_branch_id' => $receiving->id,
        ]);
    }

    /**
     * Mark the transfer as awaiting the receiving branch.
     */
    public function awaitingReceiver(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending_receiver',
        ]);
    }

    /**
     * Mark the transfer as completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'completed',
            'confirmed_by' => User::factory(),
            'confirmed_at' => now(),
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionSeat>
 */
class SubscriptionSeatFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'added_on' => now()->toDateString(),
        ];
    }
}

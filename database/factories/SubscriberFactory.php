<?php

namespace Database\Factories;

use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscriber>
 */
class SubscriberFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $email = fake()->unique()->safeEmail();

        return [
            'email' => $email,
            'email_hash' => Subscriber::hash($email),
            'first_name' => fake()->firstName(),
            'status' => Subscriber::SUBSCRIBED,
            'source' => Subscriber::FROM_SIGNUP,
            'token' => Subscriber::newToken(),
            'consent_at' => now(),
            'consent_note' => 'double opt-in',
        ];
    }

    public function pending(string $source = Subscriber::FROM_SIGNUP): static
    {
        return $this->state(fn () => ['status' => Subscriber::PENDING, 'source' => $source, 'consent_at' => null, 'consent_note' => null]);
    }
}

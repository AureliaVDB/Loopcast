<?php

namespace Database\Factories;

use App\Models\Newsletter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Newsletter>
 */
class NewsletterFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'kind' => Newsletter::NEWSLETTER,
            'subject' => 'LoopCasts weekly: '.fake()->words(3, true),
            'body' => "Hi,\n\nThis week: ".fake()->sentence()."\n\nYasmine",
            'status' => Newsletter::DRAFT,
        ];
    }

    /** Approved, due now. */
    public function scheduled(): static
    {
        return $this->state(fn () => [
            'status' => Newsletter::SCHEDULED, 'test_sent_at' => now(), 'approved_at' => now(), 'send_at' => now()->subMinute(),
        ]);
    }
}

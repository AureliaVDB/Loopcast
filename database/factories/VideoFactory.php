<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Video>
 */
class VideoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'position' => fake()->unique()->numberBetween(1, 9999),
            'title' => fake()->sentence(4),
            'duration_seconds' => fake()->numberBetween(120, 1800),
            'has_captions' => false,
            'published_at' => now()->subWeek(),
        ];
    }
}

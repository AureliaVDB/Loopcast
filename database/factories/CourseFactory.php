<?php

namespace Database\Factories;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'title' => $title = fake()->unique()->words(3, true),
            'slug' => Str::slug($title),
            'level' => fake()->randomElement(CourseLevel::cases()),
            'status' => CourseStatus::Published,
            'published_on' => fake()->dateTimeBetween('-3 years', '-1 month'),
            'single_price_cents' => 3900,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Enums\BillingPeriod;
use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => 'yearly-'.fake()->unique()->numberBetween(1, 99999),
            'name' => 'Yearly subscription',
            'type' => ProductType::Yearly,
            'billing_period' => BillingPeriod::Year,
            'price_excl_cents' => 14900,
            'seats' => 1,
            'active' => true,
        ];
    }
}

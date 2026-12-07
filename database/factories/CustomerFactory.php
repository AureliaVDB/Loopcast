<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'country_code' => 'BE',
            'street' => fake()->streetAddress(),
            'postal_code' => '9000',
            'city' => 'Gent',
        ];
    }

    /** An EU company with a VAT number (reverse charge). */
    public function euCompany(string $country = 'NL'): static
    {
        return $this->state(fn () => [
            'company' => fake()->company(),
            'country_code' => $country,
            'vat_number' => $country.fake()->numerify('########1B01'),   // ends in 1: never a fake-VIES 000/999 case
        ]);
    }
}

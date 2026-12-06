<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VatScheme;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => InvoiceType::Invoice,
            'series' => '2026',
            'sequence' => $n = fake()->unique()->numberBetween(1, 9999),
            'number' => sprintf('2026-%04d', $n),
            'customer_id' => Customer::factory(),
            'issued_on' => now()->toDateString(),
            'due_on' => now()->addDays(30)->toDateString(),
            'status' => InvoiceStatus::Open,
            'vat_scheme' => VatScheme::Domestic,
            'vat_rate' => '21.00',
            'amount_excl_cents' => 14900,
            'vat_cents' => 3129,
            'total_cents' => 18029,
        ];
    }
}

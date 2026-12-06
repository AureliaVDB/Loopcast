<?php

namespace Database\Factories;

use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'source' => PaymentSource::KbcCsv,
            'external_id' => fake()->unique()->sha1(),
            'booked_on' => now()->toDateString(),
            'amount_cents' => 18029,
            'counterparty_name' => fake()->name(),
            'counterparty_iban' => fake()->iban('BE'),
            'message' => null,
            'match_status' => PaymentMatchStatus::Unmatched,
        ];
    }
}

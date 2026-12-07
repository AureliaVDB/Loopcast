<?php

namespace Database\Factories;

use App\Enums\SupportTeam;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $received = now()->subHours(2);

        return [
            'requester_email' => fake()->unique()->safeEmail(),
            'requester_name' => fake()->firstName(),
            'subject' => 'Question',
            'status' => TicketStatus::New,
            'category' => TicketCategory::Other,
            'category_source' => 'rules',
            'team' => SupportTeam::Support,
            'received_at' => $received,
            'first_response_due_at' => $received->copy()->addWeekday(),
        ];
    }
}

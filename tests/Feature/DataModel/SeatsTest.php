<?php

use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use Illuminate\Database\UniqueConstraintViolationException;

it('allows each e-mail only once among the active seats of a licence', function () {
    $licence = Subscription::factory()->create(['seats' => 5]);
    SubscriptionSeat::factory()->for($licence)->create(['email' => 'dev@acme.example']);

    expect(fn () => SubscriptionSeat::factory()->for($licence)->create(['email' => 'DEV@acme.example']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('lets a removed seat holder be added again later', function () {
    $licence = Subscription::factory()->create(['seats' => 5]);
    SubscriptionSeat::factory()->for($licence)->create(['email' => 'dev@acme.example', 'removed_on' => now()->subMonth()]);

    $again = SubscriptionSeat::factory()->for($licence)->create(['email' => 'dev@acme.example']);

    expect($licence->seatAssignments()->whereNull('removed_on')->pluck('id')->all())->toBe([$again->id]);
});

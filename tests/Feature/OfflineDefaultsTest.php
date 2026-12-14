<?php

use Illuminate\Support\Facades\DB;

// The Week 1 guarantee: the suite runs offline, with no API keys, on fake drivers.

it('uses the fake AI driver without an API key', function () {
    expect(config('loopcast.ai_driver'))->toBe('fake')
        ->and(config('services.anthropic.key'))->toBeEmpty();
});

it('uses the fake payment driver without Stripe keys', function () {
    expect(config('loopcast.payment_driver'))->toBe('fake')
        ->and(config('services.stripe.secret'))->toBeEmpty()
        ->and(config('services.stripe.webhook_secret'))->toBeEmpty();
});

it('checks VAT numbers with the offline fake, never the real VIES', function () {
    expect(config('loopcast.vies_driver'))->toBe('fake');
});

it('runs against the dedicated Postgres testing database', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('testing');
});

it('never sends real mail during tests', function () {
    expect(config('mail.default'))->toBe('array');
});

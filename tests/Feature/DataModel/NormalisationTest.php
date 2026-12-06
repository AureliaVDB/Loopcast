<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

it('stores customer e-mails trimmed and lower-case', function () {
    $customer = Customer::factory()->create(['email' => '  Jan.Peeters@Example.COM ']);

    expect($customer->email)->toBe('jan.peeters@example.com');
});

it('treats the same address with different casing as the same customer', function () {
    Customer::factory()->create(['email' => 'a@example.com']);

    expect(fn () => Customer::factory()->create(['email' => 'A@Example.com ']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('normalises VAT numbers and country codes', function () {
    $customer = Customer::factory()->create(['vat_number' => 'be 0712.345.678', 'country_code' => ' be']);

    expect($customer->vat_number)->toBe('BE0712345678')
        ->and($customer->country_code)->toBe('BE');
});

it('stores user e-mails lower-case and never exposes password hashes', function () {
    $user = User::factory()->create(['email' => 'Staff@LoopCasts.test', 'legacy_password_md5' => md5('secret')]);

    expect($user->email)->toBe('staff@loopcasts.test')
        ->and($user->toArray())->not->toHaveKeys(['password', 'legacy_password_md5']);
});

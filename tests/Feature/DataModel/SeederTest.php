<?php

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds the products with the handbook prices and can run twice', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Product::pluck('price_excl_cents', 'code')->all())->toEqual([
        'monthly' => 1500, 'yearly' => 14900, 'team' => 59900, 'single' => 3900, 'workshop' => null,
    ])->and(Product::where('code', 'team')->value('seats'))->toBe(5);
});

it('creates the demo staff with their roles', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::where('email', 'marieke@loopcasts.test')->first()->getRoleNames()->sort()->values()->all())->toBe(['admin', 'finance'])
        ->and(User::where('email', 'lotte@loopcasts.test')->first()->hasRole('support'))->toBeTrue();
});

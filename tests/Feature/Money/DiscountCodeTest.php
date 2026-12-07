<?php

use App\Enums\ProductType;
use App\Models\DiscountCode;
use App\Models\Product;
use Carbon\CarbonImmutable;

function productOfType(ProductType $type): Product
{
    return (new Product)->forceFill(['type' => $type, 'price_excl_cents' => 14900]);
}

it('applies SUMMER26 to the yearly subscription until and including 15 July', function () {
    $code = (new DiscountCode)->forceFill(['code' => 'SUMMER26', 'percent_off' => 20, 'product_type' => ProductType::Yearly, 'valid_until' => '2026-07-15', 'active' => true]);

    expect($code->refusal(productOfType(ProductType::Yearly), CarbonImmutable::parse('2026-07-15 23:00')))->toBeNull()
        ->and($code->refusal(productOfType(ProductType::Yearly), CarbonImmutable::parse('2026-07-16')))->toBe('This code has expired.')
        ->and($code->refusal(productOfType(ProductType::Monthly), CarbonImmutable::parse('2026-07-01')))->toBe('This code is not valid for this product.')
        ->and($code->discountOn(14900))->toBe(2980);
});

it('refuses codes that are switched off or not valid yet', function () {
    $off = (new DiscountCode)->forceFill(['percent_off' => 25, 'active' => false]);
    $later = (new DiscountCode)->forceFill(['percent_off' => 25, 'active' => true, 'valid_from' => '2026-11-27']);

    expect($off->refusal(productOfType(ProductType::Yearly), CarbonImmutable::parse('2026-11-28')))->toBe('This code is no longer valid.')
        ->and($later->refusal(productOfType(ProductType::Yearly), CarbonImmutable::parse('2026-11-26')))->toBe('This code is not valid yet.');
});

it('rounds the discount to the cent and never goes below zero', function () {
    $third = (new DiscountCode)->forceFill(['percent_off' => 33]);
    $all = (new DiscountCode)->forceFill(['percent_off' => 100]);

    expect($third->discountOn(1500))->toBe(495)
        ->and($third->discountOn(3900))->toBe(1287)
        ->and($all->discountOn(14900))->toBe(14900);
});

it('stores codes in upper case without spaces', function () {
    expect(DiscountCode::normalise(' summer 26 '))->toBe('SUMMER26');
});

<?php

use App\Enums\VatScheme;
use App\Models\Customer;
use App\Services\Vat\CustomerVatCheck;
use App\Services\Vat\FakeVatNumberChecker;
use App\Services\Vat\VatCalculator;
use App\Services\Vat\VatCheckResult;
use App\Services\Vat\VatNumberChecker;
use App\Services\Vat\ViesVatNumberChecker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/** The VAT matrix from the handbook, plus the doubtful cases (they all pay 21%). */
it('applies the right VAT rule', function (array $customer, VatScheme $scheme, string $rate) {
    $decision = app(VatCalculator::class)->decide(new Customer($customer));

    expect($decision->scheme)->toBe($scheme)->and($decision->rate())->toBe($rate);
})->with([
    'Belgian private person' => [['country_code' => 'BE'], VatScheme::Domestic, '21.00'],
    'Belgian company (VAT number does not matter)' => [['country_code' => 'BE', 'vat_number' => 'BE0712345678', 'vat_valid' => true], VatScheme::Domestic, '21.00'],
    'EU private person' => [['country_code' => 'NL'], VatScheme::EuPrivate, '21.00'],
    'EU company, VIES confirmed' => [['country_code' => 'NL', 'vat_number' => 'NL123456789B01', 'vat_valid' => true], VatScheme::ReverseCharge, '0.00'],
    'EU company, never checked' => [['country_code' => 'NL', 'vat_number' => 'NL123456789B01'], VatScheme::EuPrivate, '21.00'],
    'EU company, VIES says invalid' => [['country_code' => 'NL', 'vat_number' => 'NL123456789B01', 'vat_valid' => false], VatScheme::EuPrivate, '21.00'],
    'EU company, VAT number of another country' => [['country_code' => 'FR', 'vat_number' => 'NL123456789B01', 'vat_valid' => true], VatScheme::EuPrivate, '21.00'],
    'Greek company (EL number, GR address)' => [['country_code' => 'GR', 'vat_number' => 'EL123456789', 'vat_valid' => true], VatScheme::ReverseCharge, '0.00'],
    'outside the EU' => [['country_code' => 'US'], VatScheme::Export, '0.00'],
    'Switzerland (not EU)' => [['country_code' => 'CH', 'vat_number' => 'CHE123456789'], VatScheme::Export, '0.00'],
    'country unknown' => [[], VatScheme::Domestic, '21.00'],
]);

it('asks VIES only for the VAT number and understands its answers', function () {
    Http::fake([
        '*/ms/NL/vat/123456789B01' => Http::response(['isValid' => true, 'userError' => 'VALID', 'name' => 'Fixture BV']),
        '*/ms/DE/vat/123456789' => Http::response(['isValid' => false, 'userError' => 'INVALID']),
        '*/ms/FR/vat/12345678901' => Http::response(['isValid' => false, 'userError' => 'MS_UNAVAILABLE']),
        '*/ms/IT/vat/12345678901' => Http::response('Service Unavailable', 503),
        '*/ms/PL/vat/1234567890' => fn () => throw new ConnectionException('timeout'),
    ]);
    $vies = new ViesVatNumberChecker(app(Factory::class), 'https://vies.test/rest-api', 5);

    expect($vies->check('NL123456789B01'))->toBe(VatCheckResult::Valid)
        ->and($vies->check('DE123456789'))->toBe(VatCheckResult::Invalid)
        ->and($vies->check('FR12345678901'))->toBe(VatCheckResult::Unavailable)
        ->and($vies->check('IT12345678901'))->toBe(VatCheckResult::Unavailable)
        ->and($vies->check('PL1234567890'))->toBe(VatCheckResult::Unavailable);

    Http::assertSent(fn ($request) => $request->url() === 'https://vies.test/rest-api/ms/NL/vat/123456789B01' && $request->method() === 'GET');
});

it('does not ask VIES about a typo', function () {
    Http::fake();
    $vies = new ViesVatNumberChecker(app(Factory::class), 'https://vies.test/rest-api', 5);

    expect($vies->check('NL12345'))->toBe(VatCheckResult::Invalid);
    Http::assertNothingSent();
});

it('uses the offline fake by default', function () {
    expect(app(VatNumberChecker::class))->toBeInstanceOf(FakeVatNumberChecker::class);
});

it('stores the VIES answer on the customer and re-uses it for 30 days', function () {
    $customer = Customer::factory()->euCompany('NL')->create(['vat_number' => 'NL123456789B01']);
    $check = app(CustomerVatCheck::class);

    expect($check->refresh($customer))->toBe(VatCheckResult::Valid)
        ->and($customer->fresh()->vat_valid)->toBeTrue()
        ->and($customer->fresh()->vat_checked_at)->not->toBeNull();

    // Within 30 days the stored answer is used, even when VIES would now say otherwise.
    $customer->forceFill(['vat_number' => 'NL123456789B01'])->save();
    $this->travel(29)->days();
    expect($check->refresh($customer->fresh()))->toBe(VatCheckResult::Valid);
});

it('keeps the last answer when VIES does not answer', function () {
    $customer = Customer::factory()->euCompany('DE')->create(['vat_number' => 'DE123456999']);   // fake: unavailable

    expect(app(CustomerVatCheck::class)->refresh($customer))->toBe(VatCheckResult::Unavailable)
        ->and($customer->fresh()->vat_valid)->toBeNull();   // never confirmed, so 21% applies
});

it('forgets the VIES answer when the VAT number changes', function () {
    $customer = Customer::factory()->euCompany('NL')->create(['vat_number' => 'NL123456789B01', 'vat_valid' => true, 'vat_checked_at' => now()]);

    $customer->update(['vat_number' => 'NL987654321B01']);

    expect($customer->fresh()->vat_valid)->toBeNull()
        ->and($customer->fresh()->vat_checked_at)->toBeNull();
});

<?php

use App\Enums\VatScheme;
use App\Services\Invoicing\InvoiceNumberer;
use App\Services\Invoicing\StructuredReference;
use App\Services\Vat\FakeVatNumberChecker;
use App\Services\Vat\VatCheckResult;
use App\Services\Vat\VatDecision;
use App\Services\Vat\VatNumber;
use Carbon\CarbonImmutable;

it('computes 21% VAT on the real prices to the cent', function (int $excl, int $vat) {
    expect((new VatDecision(VatScheme::Domestic, 2100, 'test'))->vatCents($excl))->toBe($vat);
})->with([
    'yearly €149' => [14900, 3129],      // the handbook's €180.29 incl. VAT
    'monthly €15' => [1500, 315],
    'single €39' => [3900, 819],
    'advanced €49' => [4900, 1029],
    'team €599' => [59900, 12579],
    'yearly with SUMMER26 (20% off)' => [11920, 2503],
    'half a cent rounds up' => [50, 11],
    'below half a cent rounds down' => [2, 0],
]);

it('mirrors VAT exactly on a credit note', function () {
    $decision = new VatDecision(VatScheme::Domestic, 2100, 'test');

    expect($decision->vatCents(-14900))->toBe(-3129)
        ->and($decision->vatCents(-50))->toBe(-11);
});

it('charges no VAT under reverse charge and export', function (VatScheme $scheme) {
    $decision = new VatDecision($scheme, 0, 'test');

    expect($decision->vatCents(59900))->toBe(0)->and($decision->rate())->toBe('0.00');
})->with([VatScheme::ReverseCharge, VatScheme::Export]);

it('cleans up VAT numbers and checks their format', function () {
    expect(VatNumber::normalise(' be 0712.345.678 '))->toBe('BE0712345678')
        ->and(VatNumber::normalise(''))->toBeNull()
        ->and(VatNumber::hasValidFormat('BE0712345678'))->toBeTrue()
        ->and(VatNumber::hasValidFormat('BE712345678'))->toBeFalse()          // one digit short
        ->and(VatNumber::hasValidFormat('NL123456789B01'))->toBeTrue()
        ->and(VatNumber::hasValidFormat('NL123456789'))->toBeFalse()
        ->and(VatNumber::hasValidFormat('XX123456789'))->toBeFalse()          // not an EU prefix
        ->and(VatNumber::matchesCountry('EL123456789', 'GR'))->toBeTrue()     // Greece: EL number, GR address
        ->and(VatNumber::matchesCountry('NL123456789B01', 'BE'))->toBeFalse();
});

it('has a fake VIES that gives all three answers', function () {
    $fake = new FakeVatNumberChecker;

    expect($fake->check('NL123456789B01'))->toBe(VatCheckResult::Valid)
        ->and($fake->check('DE123456000'))->toBe(VatCheckResult::Invalid)
        ->and($fake->check('DE123456999'))->toBe(VatCheckResult::Unavailable)
        ->and($fake->check('DE12345'))->toBe(VatCheckResult::Invalid)
        ->and($fake->check('NL123456000B01'))->toBe(VatCheckResult::Invalid)
        ->and($fake->check('NL123456999B01'))->toBe(VatCheckResult::Unavailable);
});

it('makes Belgian structured references that banks accept', function () {
    expect(StructuredReference::fromNumber(1234567890))->toBe('+++123/4567/89002+++')
        ->and(StructuredReference::fromNumber(97))->toBe('+++000/0000/09797+++')     // modulo 0 becomes 97
        ->and(StructuredReference::fromNumber(284))->toBe('+++000/0000/28490+++')
        ->and(StructuredReference::isValid('+++000/0000/28490+++'))->toBeTrue()
        ->and(StructuredReference::isValid('+++000/0000/28491+++'))->toBeFalse()   // a typo is caught
        ->and(StructuredReference::isValid('000/0000/28490'))->toBeFalse();
});

it('formats numbers in both series', function () {
    $date = CarbonImmutable::parse('2026-01-09');

    expect(InvoiceNumberer::format(InvoiceNumberer::yearSeries($date), 284))->toBe('2026-0284')
        ->and(InvoiceNumberer::format(InvoiceNumberer::monthlySeries($date), 7))->toBe('M26-01-007');
});

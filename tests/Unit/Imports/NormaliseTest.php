<?php

use App\Enums\CourseLevel;
use App\Imports\Support\Normalise;
use App\Support\Countries;
use Carbon\CarbonImmutable;

$latest = CarbonImmutable::create(2026, 6, 30);

it('reads every date format found in the sheets', function (mixed $raw, ?string $expected) use ($latest) {
    [$date] = Normalise::date($raw, 2026, $latest);

    expect($date?->toDateString())->toBe($expected);
})->with([
    'excel serial number' => [46031, '2026-01-09'],
    'excel serial as text' => ['45660', '2025-01-03'],
    'day/month/year' => ['05/01/2026', '2026-01-05'],
    'short year with dashes' => ['5-1-26', '2026-01-05'],
    'ISO' => ['2026-01-06', '2026-01-06'],
    'dots' => ['20.02.2026', '2026-02-20'],
    'english month, no year' => ['6 jan', '2026-01-06'],
    'dutch month, no year' => ['8 mei', '2026-05-08'],
    'dutch abbreviation' => ['13 mrt', '2026-03-13'],
    'impossible as day/month -> month/day' => ['04/17/2026', '2026-04-17'],
    'later than the export -> month/day' => ['05/08/2026', '2026-05-08'],
    'empty' => ['', null],
    'question mark' => ['?', null],
    'nonsense' => ['soon', null],
]);

it('says when it had to guess a date', function () use ($latest) {
    expect(Normalise::date('05/08/2026', 2026, $latest)[1])->toContain('month/day')
        ->and(Normalise::date('8 mei', 2026, $latest)[1])->toContain('no year')
        ->and(Normalise::date('05/01/2026', 2026, $latest)[1])->toBeNull();
});

it('turns typed euro amounts into cents', function (mixed $raw, ?int $cents) {
    expect(Normalise::cents($raw))->toBe($cents);
})->with([
    [149, 14900], [3.15, 315], [18.15, 1815], ['149,00', 14900], ['€ 149', 14900],
    ['149.00', 14900], ['-31,29', -3129], ['1.234,50', 123450], ['', null], ['free', null],
]);

it('reads course durations', function (string $raw, ?int $seconds) {
    expect(Normalise::durationSeconds($raw))->toBe($seconds);
})->with([
    ['1h20', 4800], ['1h 15', 4500], ['2h 4', 7440], ['55 min', 3300], ['52min', 3120],
    ['1:45:00', 6300], ['68', 4080], ['?', null], ['', null],
]);

it('maps level synonyms', function () {
    expect(Normalise::level('easy'))->toBe(CourseLevel::Beginner)
        ->and(Normalise::level('Beginner'))->toBe(CourseLevel::Beginner)
        ->and(Normalise::level('medium'))->toBe(CourseLevel::Intermediate)
        ->and(Normalise::level('expert'))->toBe(CourseLevel::Advanced)
        ->and(Normalise::level(''))->toBeNull();
});

it('repairs e-mail typing slips but not real garbage', function () {
    expect(Normalise::email(' Someone@Example.TEST '))->toBe('someone@example.test')
        ->and(Normalise::email('tester@example,com'))->toBeNull()
        ->and(Normalise::repairEmail('tester@example,com'))->toBe('tester@example.com')
        ->and(Normalise::repairEmail('tester2@@example.com'))->toBe('tester2@example.com')
        ->and(Normalise::repairEmail('not an address'))->toBeNull();
});

it('normalises the country spellings', function (string $raw, ?string $code) {
    expect(Countries::normalise($raw))->toBe($code);
})->with([
    ['BE', 'BE'], ['B', 'BE'], ['belgie', 'BE'], ['België', 'BE'], ['The Netherlands', 'NL'], ['Holland', 'NL'],
    ['Duitsland', 'DE'], ['España', 'ES'], ['USA', 'US'], ['UK', 'GB'], ['', null], ['Atlantis', null],
]);

it('knows the EU members for VAT', function () {
    expect(Countries::isEu('NL'))->toBeTrue()->and(Countries::isEu('US'))->toBeFalse()->and(Countries::isEu('CH'))->toBeFalse();
});

<?php

use App\Services\Payments\PaymentMatcher;

it('finds invoice numbers the way customers type them in a transfer', function (string $message, array $numbers) {
    expect(PaymentMatcher::invoiceNumbersIn($message, 2026))->toBe($numbers);
})->with([
    ['2026-0071 + thanks!', ['2026-0071']],
    ['factuur 2026-0149', ['2026-0149']],
    ['invoice 2026 0032', ['2026-0032']],
    ['20260262', ['2026-0262']],
    ['Inv. 0190', ['2026-0190']],
    ['M26-03-017', ['M26-03-017']],
    ['loopcasts', []],
    ['order 25811', []],
    ['PO 7903', []],
    ['', []],
]);

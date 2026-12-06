<?php

use App\Models\Invoice;
use Illuminate\Database\UniqueConstraintViolationException;

it('refuses two platform invoices with the same number', function () {
    Invoice::factory()->create(['series' => '2026', 'sequence' => 284, 'number' => '2026-0284']);

    expect(fn () => Invoice::factory()->create(['series' => '2026', 'sequence' => 284, 'number' => '2026-0284']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps the legacy duplicates as they were issued (0029 twice)', function () {
    Invoice::factory()->create(['series' => '2026', 'sequence' => 29, 'number' => '2026-0029', 'is_legacy' => true, 'legacy_ref' => 'facturen-2026:row-30']);
    Invoice::factory()->create(['series' => '2026', 'sequence' => 29, 'number' => '2026-0029', 'is_legacy' => true, 'legacy_ref' => 'facturen-2026:row-31']);

    expect(Invoice::where('number', '2026-0029')->count())->toBe(2);
});

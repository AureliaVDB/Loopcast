<?php

namespace App\Services\Invoicing;

use App\Models\InvoiceSequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gapless invoice numbers.
 *
 * Series "2026" gives 2026-0001, 2026-0002, ... (invoices and credit notes).
 * Series "M26-01" gives M26-01-001, ... (monthly subscription invoices of January 2026).
 *
 * How there can be no gaps and no duplicates:
 * - the counter row of the series is locked (SELECT ... FOR UPDATE) while the number is taken,
 *   so a second request waits until the first one commits;
 * - next() only works inside a transaction, the same one that saves the invoice. If saving
 *   fails, the counter rolls back with it and the number is used by the next invoice.
 */
final class InvoiceNumberer
{
    public function next(string $series): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Take an invoice number inside the transaction that saves the invoice.');
        }

        DB::table('invoice_sequences')->insertOrIgnore(['series' => $series, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);

        /** @var InvoiceSequence $counter */
        $counter = InvoiceSequence::query()->whereKey($series)->lockForUpdate()->firstOrFail();
        $counter->last_number++;
        $counter->save();

        return $counter->last_number;
    }

    /** Invoices and credit notes of a year share one series. */
    public static function yearSeries(CarbonInterface $date): string
    {
        return $date->format('Y');
    }

    /** Monthly subscription invoices have one series per month (the old "monthly" sheet). */
    public static function monthlySeries(CarbonInterface $date): string
    {
        return 'M'.$date->format('y-m');
    }

    public static function format(string $series, int $sequence): string
    {
        return str_starts_with($series, 'M')
            ? sprintf('%s-%03d', $series, $sequence)
            : sprintf('%s-%04d', $series, $sequence);
    }
}

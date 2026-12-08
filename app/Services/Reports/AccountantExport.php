<?php

namespace App\Services\Reports;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Invoicing\InvoicePdf;
use App\Support\Money;
use App\Support\Quarter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * The quarterly package for the accountant, one ZIP instead of collecting PDFs by hand:
 *   invoices.csv  every invoice and credit note dated in the quarter (old register included)
 *   payments.csv  every payment booked in the quarter, with the invoice it settles
 *   summary.txt   totals, the split per VAT rule, and the checks (numbers used twice or missing)
 *   pdf/          the platform's invoice PDFs (a missing one is rendered first)
 * Stored on the private disk as exports/accountant/{quarter}.zip; making it again replaces it.
 * Only what the accountant needs: no addresses, IBANs or payment messages.
 */
final class AccountantExport
{
    public const DIR = 'exports/accountant';

    public function __construct(private readonly InvoicePdf $pdf) {}

    public static function path(Quarter $quarter): string
    {
        return self::DIR."/{$quarter->label()}.zip";
    }

    /** @return array{path: string, invoices: int, pdfs: int, pdfs_failed: int, payments: int} */
    public function build(Quarter $quarter, ?User $causer = null): array
    {
        $disk = Storage::disk(InvoicePdf::DISK);
        $tmp = tempnam(sys_get_temp_dir(), 'acc');
        if ($tmp === false) {
            throw new RuntimeException('No temporary file for the export.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export ZIP could not be made.');
        }

        $invoices = Invoice::query()->with('creditedInvoice')
            ->whereBetween('issued_on', [$quarter->start()->toDateString(), $quarter->end()->toDateString()])
            ->orderBy('issued_on')->orderBy('series')->orderBy('sequence')->get();

        $pdfs = 0;
        $failed = 0;
        $pdfNames = [];
        foreach ($invoices->where('is_legacy', false) as $invoice) {
            try {
                if ($invoice->pdf_path === null || ! $disk->exists($invoice->pdf_path)) {
                    $this->pdf->render($invoice);
                }
                $zip->addFromString("pdf/{$invoice->number}.pdf", (string) $disk->get((string) $invoice->pdf_path));
                $pdfNames[$invoice->id] = "pdf/{$invoice->number}.pdf";
                $pdfs++;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        $payments = Payment::query()->with('invoice:id,number')
            ->whereBetween('booked_on', [$quarter->start()->toDateString(), $quarter->end()->toDateString()])
            ->orderBy('booked_on')->orderBy('id')->get();

        $zip->addFromString('invoices.csv', $this->invoicesCsv($invoices, $pdfNames));
        $zip->addFromString('payments.csv', $this->paymentsCsv($payments));
        $zip->addFromString('summary.txt', $this->summary($quarter, $invoices->count(), $invoices->where('is_legacy', true)->count(), $pdfs, $failed, $payments));
        $zip->close();

        $path = self::path($quarter);
        $stream = fopen($tmp, 'rb');
        $disk->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        unlink($tmp);

        activity('export')->causedBy($causer)
            ->withProperties(['quarter' => $quarter->label(), 'invoices' => $invoices->count(), 'payments' => $payments->count()])
            ->log('accountant export made');

        return ['path' => $path, 'invoices' => $invoices->count(), 'pdfs' => $pdfs, 'pdfs_failed' => $failed, 'payments' => $payments->count()];
    }

    /**
     * @param  iterable<Invoice>  $invoices
     * @param  array<int, string>  $pdfNames
     */
    private function invoicesCsv(iterable $invoices, array $pdfNames): string
    {
        $rows = [['number', 'type', 'date', 'due date', 'name', 'company', 'VAT number', 'country', 'VAT rule', 'VAT %', 'excl. VAT', 'VAT', 'total', 'status', 'paid on', 'corrects invoice', 'PO number', 'old register', 'PDF']];
        foreach ($invoices as $i) {
            $rows[] = [
                $i->number, $i->type->getLabel(), $i->issued_on->format('d/m/Y'), $i->due_on->format('d/m/Y'),
                $i->billing_name, $i->billing_company, $i->billing_vat_number, $i->billing_country,
                $i->vat_scheme->getLabel(), self::decimal((int) round((float) $i->vat_rate * 100)),
                self::decimal($i->amount_excl_cents), self::decimal($i->vat_cents), self::decimal($i->total_cents),
                $i->status->getLabel(), $i->paid_at?->format('d/m/Y'), $i->creditedInvoice?->number, $i->po_number,
                $i->is_legacy ? 'yes' : 'no', $pdfNames[$i->id] ?? ($i->is_legacy ? 'made in Word' : 'missing'),
            ];
        }

        return self::csv($rows);
    }

    /** @param iterable<Payment> $payments */
    private function paymentsCsv(iterable $payments): string
    {
        $rows = [['date', 'amount', 'from / to', 'invoice', 'match', 'source']];
        foreach ($payments as $p) {
            $rows[] = [
                $p->booked_on->format('d/m/Y'), self::decimal($p->amount_cents), $p->counterparty_name,
                $p->invoice?->number, $p->match_status->value, $p->source->value,
            ];
        }

        return self::csv($rows);
    }

    /** @param Collection<int, Payment> $payments */
    private function summary(Quarter $quarter, int $invoiceCount, int $legacyCount, int $pdfs, int $failed, Collection $payments): string
    {
        $report = new RevenueReport($quarter);
        $total = $report->months()['Total '.$quarter->label()];
        $checks = $report->numberChecks();

        $lines = [
            "LoopCasts BV - accountant export {$quarter->label()}",
            'Period: '.$quarter->start()->format('d/m/Y').' - '.$quarter->end()->format('d/m/Y'),
            'Made on: '.now()->format('d/m/Y H:i'),
        ];
        if ($quarter->end()->isFuture()) {
            $lines[] = 'NOTE: this quarter is not finished yet; the figures can still change.';
        }

        $lines = [...$lines, '',
            "Invoices and credit notes: {$invoiceCount} (platform ".($invoiceCount - $legacyCount).", old register {$legacyCount})",
            'Invoiced excl. VAT:   '.Money::eur($total['invoiced']),
            'Credit notes:         '.Money::eur($total['credited']),
            'Revenue excl. VAT:    '.Money::eur($total['net']),
            'VAT:                  '.Money::eur($total['vat']),
            'Total incl. VAT:      '.Money::eur($total['total']),
            '', 'Per VAT rule',
        ];
        foreach ($report->byVatRule() as $rule => $row) {
            $lines[] = "  {$rule}: {$row['invoices']} documents, excl. VAT ".Money::eur($row['net']).', VAT '.Money::eur($row['vat']);
        }

        $unlinked = $payments->whereNull('invoice_id');
        $lines = [...$lines, '',
            'Payments received and linked to an invoice: '.Money::eur($total['received']),
            "Payments in this period not linked to an invoice (costs, or still to check): {$unlinked->count()}",
            '', 'Checks',
            '  Numbers used twice: '.($checks['duplicates'] === [] ? 'none' : implode(', ', $checks['duplicates'])),
            '  Numbers missing:    '.($checks['missing'] === [] ? 'none' : implode(', ', $checks['missing'])),
            "  PDFs: {$pdfs} platform invoices included".($failed > 0 ? ", {$failed} could not be made (see invoices.csv: \"missing\")" : '').'.',
        ];
        if ($legacyCount > 0) {
            $lines[] = '  Old-register invoices were made in Word: their PDFs are in the old invoice folder, not in this ZIP.';
        }

        return implode("\n", $lines)."\n";
    }

    /** Cents as Belgian Excel reads them: "1234,50". */
    private static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Amounts stay as they are; any other text that starts with = + - @ gets a ' in front. */
    private static function safeCell(?string $cell): ?string
    {
        if ($cell === null || preg_match('/^-?\d+,\d{2}$/', $cell) === 1) {
            return $cell;
        }

        return preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'".$cell : $cell;
    }

    /**
     * Semicolons and a UTF-8 BOM, so Excel in Belgium opens it as columns.
     * A text cell that starts with = + - @ is prefixed with ' so Excel never runs it as a formula.
     *
     * @param  list<list<?string>>  $rows
     */
    private static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new RuntimeException('No memory stream for the CSV.');
        }
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($out, array_map(self::safeCell(...), $row), ';', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}

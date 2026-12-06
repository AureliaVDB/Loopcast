<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\Invoicing\InvoicePdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Makes the PDFs that are missing (a render that failed after an invoice was issued). Safe to run any time. */
class RenderInvoicePdfsCommand extends Command
{
    protected $signature = 'invoices:render-pdfs {--force : render every platform invoice again, also when its PDF exists}';

    protected $description = 'Render missing invoice PDFs (platform invoices only; old invoices were made in Word)';

    public function handle(InvoicePdf $pdf): int
    {
        $disk = Storage::disk(InvoicePdf::DISK);
        $rendered = 0;
        $failed = 0;

        Invoice::query()->where('is_legacy', false)->orderBy('id')->each(function (Invoice $invoice) use ($pdf, $disk, &$rendered, &$failed) {
            if (! $this->option('force') && $invoice->pdf_path !== null && $disk->exists($invoice->pdf_path)) {
                return;
            }

            try {
                $pdf->render($invoice);
                $rendered++;
            } catch (Throwable $e) {
                $failed++;
                $this->error("{$invoice->number}: {$e->getMessage()}");
            }
        });

        $this->info("{$rendered} PDFs rendered, {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

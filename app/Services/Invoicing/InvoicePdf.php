<?php

namespace App\Services\Invoicing;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Renders the invoice PDF (DomPDF) from the invoice's own snapshot, never from the live
 * customer record, and stores it on the private disk: invoices/{series}/{number}.pdf.
 * Rendering twice gives the same document, so a missing PDF can always be made again.
 */
final class InvoicePdf
{
    public const DISK = 'local';

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['order.product', 'order.course', 'creditedInvoice']);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'company' => config('loopcast.company'),
            'description' => $this->description($invoice),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);   // embed only the glyphs used: ~30 KB instead of ~1 MB

        $path = "invoices/{$invoice->series}/{$invoice->number}.pdf";
        Storage::disk(self::DISK)->put($path, $pdf->output());

        $invoice->forceFill(['pdf_path' => $path])->saveQuietly();   // a file path is not an audit event

        return $path;
    }

    /** "1234.5 EUR" as Belgians write it: "€ 1.234,50". */
    public static function money(int $cents): string
    {
        return ($cents < 0 ? '- ' : '').'€ '.number_format(abs($cents) / 100, 2, ',', '.');
    }

    private function description(Invoice $invoice): string
    {
        if ($invoice->creditedInvoice !== null) {
            return "Credit note cancelling invoice {$invoice->creditedInvoice->number}";
        }

        $order = $invoice->order;
        if ($order === null) {
            return 'LoopCasts';
        }

        $line = $order->product->name;
        if ($order->course !== null) {
            $line .= ': '.$order->course->title;
        }
        if ($order->discount_code !== null) {
            $line .= " (discount code {$order->discount_code})";
        }

        return $line;
    }
}

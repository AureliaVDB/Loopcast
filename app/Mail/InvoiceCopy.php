<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\Invoicing\InvoicePdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A copy of an invoice the customer asked for again, with the PDF. Only ever sent to the address on file. */
class InvoiceCopy extends Mailable
{
    use Queueable;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Copy of your LoopCasts invoice {$this->invoice->number}");
    }

    public function content(): Content
    {
        $this->invoice->loadMissing('customer');

        return new Content(text: 'mail.invoice-copy', with: [
            'name' => $this->invoice->billing_name ?? $this->invoice->customer->name,
            'invoice' => $this->invoice,
            'total' => InvoicePdf::money($this->invoice->total_cents),
            'accountUrl' => route('account'),
        ]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromStorageDisk(InvoicePdf::DISK, (string) $this->invoice->pdf_path)
            ->as("{$this->invoice->number}.pdf")->withMime('application/pdf')];
    }
}

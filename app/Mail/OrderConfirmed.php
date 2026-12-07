<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\Order;
use App\Services\Invoicing\InvoicePdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Storage;

/** "Thanks, you can start watching": access details, the invoice PDF, and a set-password link for new logins. */
class OrderConfirmed extends Mailable
{
    use Queueable;

    public function __construct(public Order $order, public ?Invoice $invoice, public ?string $setPasswordUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your LoopCasts order: you can start watching');
    }

    public function content(): Content
    {
        $this->order->loadMissing(['product', 'course', 'customer']);

        return new Content(markdown: 'mail.order-confirmed', with: [
            'order' => $this->order,
            'invoice' => $this->invoice,
            'setPasswordUrl' => $this->setPasswordUrl,
            'accountUrl' => route('account'),
            'loginUrl' => route('login'),
        ]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $invoice = $this->invoice?->fresh();
        $path = $invoice?->pdf_path;

        if ($invoice === null || $path === null || ! Storage::disk(InvoicePdf::DISK)->exists($path)) {
            return [];
        }

        return [Attachment::fromStorageDisk(InvoicePdf::DISK, $path)->as("{$invoice->number}.pdf")->withMime('application/pdf')];
    }
}

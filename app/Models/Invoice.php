<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VatScheme;
use App\Models\Concerns\Audited;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An issued invoice or credit note. Never edited after issue: corrections go through a credit note. */
#[Fillable(['type', 'series', 'sequence', 'number', 'customer_id', 'order_id', 'subscription_id', 'credits_invoice_id', 'issued_on', 'due_on', 'status', 'vat_scheme', 'vat_rate', 'amount_excl_cents', 'vat_cents', 'total_cents', 'payment_reference', 'billing_name', 'billing_company', 'billing_vat_number', 'billing_address', 'billing_country', 'po_number', 'pdf_path', 'is_legacy', 'legacy_ref', 'paid_at'])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use Audited, HasFactory;

    /** Same defaults as the database, so a new model is correct before it is reloaded. */
    protected $attributes = [
        'type' => 'invoice',
        'status' => 'open',
        'is_legacy' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'vat_scheme' => VatScheme::class,
            'issued_on' => 'date',
            'due_on' => 'date',
            'paid_at' => 'datetime',
            'sequence' => 'integer',
            'vat_rate' => 'decimal:2',
            'amount_excl_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
            'is_legacy' => 'boolean',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function creditedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'credits_invoice_id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}

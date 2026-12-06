<?php

namespace App\Models;

use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Models\Concerns\Audited;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A received payment (bank line, Mollie, fake driver) and how it was matched to an invoice. */
#[Fillable(['source', 'external_id', 'booked_on', 'amount_cents', 'currency', 'counterparty_name', 'counterparty_iban', 'message', 'invoice_id', 'match_status', 'match_method', 'match_confidence', 'matched_by', 'matched_at'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'source' => PaymentSource::class,
            'match_status' => PaymentMatchStatus::class,
            'booked_on' => 'date',
            'amount_cents' => 'integer',
            'match_confidence' => 'integer',
            'matched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function matchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }
}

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
use Illuminate\Support\Carbon;

/**
 * A received payment (bank line, Mollie, fake driver) and how it was matched to an invoice.
 *
 * @property int $id
 * @property PaymentSource $source
 * @property ?int $bank_statement_id
 * @property string $external_id
 * @property Carbon $booked_on
 * @property int $amount_cents
 * @property string $currency
 * @property ?string $counterparty_name
 * @property ?string $counterparty_iban
 * @property ?string $message
 * @property ?int $invoice_id
 * @property PaymentMatchStatus $match_status
 * @property ?string $match_method
 * @property ?int $match_confidence
 * @property ?int $matched_by
 * @property ?Carbon $matched_at
 * @property-read ?Invoice $invoice
 * @property-read ?BankStatement $bankStatement
 */
#[Fillable(['source', 'bank_statement_id', 'external_id', 'booked_on', 'amount_cents', 'currency', 'counterparty_name', 'counterparty_iban', 'message', 'invoice_id', 'match_status', 'match_method', 'match_confidence', 'matched_by', 'matched_at'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Audited, HasFactory;

    /** Same defaults as the database, so a new model is correct before it is reloaded. */
    protected $attributes = [
        'currency' => 'EUR',
        'match_status' => 'unmatched',
    ];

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

    /** @return BelongsTo<BankStatement, $this> */
    public function bankStatement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function matchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }
}

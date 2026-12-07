<?php

namespace App\Models;

use App\Enums\NoticeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reminder the billing round decided on. Holds no personal data: only the invoice it is
 * about. n8n fetches the pending ones, sends them and reports "sent".
 *
 * @property int $id
 * @property NoticeType $type
 * @property int $invoice_id
 * @property string $status pending | sent | skipped
 * @property ?string $skip_reason
 * @property ?Carbon $sent_at
 * @property Carbon $created_at
 * @property-read Invoice $invoice
 */
#[Fillable(['type', 'invoice_id', 'status', 'skip_reason', 'sent_at'])]
class BillingNotice extends Model
{
    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const SKIPPED = 'skipped';

    protected function casts(): array
    {
        return ['type' => NoticeType::class, 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

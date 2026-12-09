<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One newsletter to one subscriber. The row is what makes the send safe to stop and resume:
 * a sent row is never sent again, a failed one is tried again a few times.
 *
 * @property int $id
 * @property int $newsletter_id
 * @property int $subscriber_id
 * @property string $status
 * @property int $attempts
 * @property ?string $last_error
 * @property ?Carbon $sent_at
 * @property Carbon $created_at
 * @property-read Newsletter $newsletter
 * @property-read Subscriber $subscriber
 */
#[Fillable(['newsletter_id', 'subscriber_id', 'status', 'attempts', 'last_error', 'sent_at'])]
class NewsletterDelivery extends Model
{
    public const QUEUED = 'queued';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** Unsubscribed (or erased) between the start of the send and its turn. */
    public const SKIPPED = 'skipped';

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Newsletter, $this> */
    public function newsletter(): BelongsTo
    {
        return $this->belongsTo(Newsletter::class);
    }

    /** @return BelongsTo<Subscriber, $this> */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}

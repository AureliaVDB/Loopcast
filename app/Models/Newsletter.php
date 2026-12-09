<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;

/**
 * One newsletter. Marketing writes it, sends a test to themselves, then approves it with a send time.
 * n8n workflow 6 sends it in batches (App\Services\Newsletter\NewsletterSender).
 *
 * A "reconfirm" newsletter is the one-time mail to the old list: "do you still want this?".
 *
 * @property int $id
 * @property string $kind
 * @property string $subject
 * @property string $body
 * @property string $status
 * @property ?int $created_by
 * @property ?Carbon $test_sent_at
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?Carbon $send_at
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 * @property ?int $recipients
 * @property int $sent_count
 * @property int $failed_count
 * @property Carbon $created_at
 * @property-read ?User $author
 * @property-read ?User $approver
 */
#[Fillable(['kind', 'subject', 'body', 'status', 'created_by', 'test_sent_at', 'approved_by', 'approved_at', 'send_at', 'started_at', 'finished_at', 'recipients', 'sent_count', 'failed_count'])]
class Newsletter extends Model
{
    use Audited, HasFactory;

    public const NEWSLETTER = 'newsletter';

    public const RECONFIRM = 'reconfirm';

    public const DRAFT = 'draft';

    public const SCHEDULED = 'scheduled';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'test_sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'send_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A changed text needs a new test mail before it can be approved.
        static::saving(function (Newsletter $newsletter) {
            if ($newsletter->exists && $newsletter->isDirty(['subject', 'body'])) {
                $newsletter->test_sent_at = null;
            }
        });
    }

    /** The audit log keeps what was written and decided, not the counters that change every minute while sending. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['kind', 'subject', 'body', 'status', 'send_at', 'approved_by'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function isReconfirm(): bool
    {
        return $this->kind === self::RECONFIRM;
    }

    public function isEditable(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<NewsletterDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NewsletterDelivery::class);
    }

    /** @return HasMany<Subscriber, $this> */
    public function unsubscribes(): HasMany
    {
        return $this->hasMany(Subscriber::class, 'unsubscribed_after_id');
    }
}

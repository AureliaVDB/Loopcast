<?php

namespace App\Models;

use App\Enums\MessageDirection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One mail in a ticket's thread (in or out) or an internal note. Plain text only: customer
 * HTML is never stored or rendered, so a mail cannot inject scripts or tracking pixels into
 * the panel. Not audited on purpose: the author_id is the record of who sent what.
 *
 * @property int $id
 * @property int $ticket_id
 * @property MessageDirection $direction
 * @property ?string $kind receipt | answer (outgoing only)
 * @property ?string $message_id
 * @property ?string $from_email
 * @property ?string $to_email
 * @property ?string $subject
 * @property string $body
 * @property ?int $author_id
 * @property Carbon $sent_at
 * @property-read Ticket $ticket
 * @property-read ?User $author
 */
#[Fillable(['ticket_id', 'direction', 'kind', 'message_id', 'from_email', 'to_email', 'subject', 'body', 'author_id', 'sent_at'])]
class TicketMessage extends Model
{
    public const KIND_RECEIPT = 'receipt';

    public const KIND_ANSWER = 'answer';

    /** A fixed-text answer the platform sent by itself (App\Services\Support\AutoAnswer). */
    public const KIND_AUTO_ANSWER = 'auto_answer';

    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}

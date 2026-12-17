<?php

namespace App\Models;

use App\Enums\RiskFlag;
use App\Enums\SupportTeam;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One support question, from the first mail to "closed". Mails in and out are its messages.
 *
 * @property int $id
 * @property-read string $reference T-000123
 * @property ?int $customer_id
 * @property string $requester_email
 * @property ?string $requester_name
 * @property string $subject
 * @property TicketStatus $status
 * @property TicketCategory $category
 * @property string $category_source
 * @property SupportTeam $team
 * @property ?list<string> $risk_flags
 * @property ?int $assigned_to
 * @property ?string $draft
 * @property ?string $draft_source
 * @property Carbon $received_at
 * @property Carbon $first_response_due_at
 * @property ?Carbon $first_responded_at
 * @property ?Carbon $closed_at
 * @property ?string $legacy_ref
 * @property string $language en, nl or fr: the language of the first mail (MailLanguage)
 * @property ?list<string> $legacy_answered_by
 * @property-read ?Customer $customer
 * @property-read ?User $assignee
 */
#[Fillable([
    'customer_id', 'requester_email', 'requester_name', 'subject', 'language', 'status', 'category', 'category_source', 'team',
    'risk_flags', 'assigned_to', 'draft', 'draft_source', 'received_at', 'first_response_due_at', 'first_responded_at',
    'closed_at', 'legacy_ref', 'legacy_answered_by',
])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, LogsActivity;

    /** "[T-000123]" in a subject: how a reply finds its ticket when the mail client drops the headers. */
    public const REFERENCE_PATTERN = '/\[T-(\d{6,})\]/';

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'category' => TicketCategory::class,
            'team' => SupportTeam::class,
            'risk_flags' => 'array',
            'legacy_answered_by' => 'array',
            'received_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * Audit log: who changed status, category, team or assignee. Never the mail text or the
     * draft: those are the customer's words, and they go when the ticket goes (privacy).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'category', 'team', 'assigned_to'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** @return Attribute<string, never> */
    protected function reference(): Attribute
    {
        return Attribute::get(fn () => self::formatReference($this->id));
    }

    public static function formatReference(int $id): string
    {
        return 'T-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('sent_at')->orderBy('id');
    }

    /** Looks like phishing, a hijack attempt or an attack on the AI: no receipt, no draft, no AI. */
    public function isSuspicious(): bool
    {
        return ! empty($this->risk_flags);
    }

    /** @return list<RiskFlag> */
    public function riskFlags(): array
    {
        return array_values(array_filter(array_map(fn (string $flag) => RiskFlag::tryFrom($flag), $this->risk_flags ?? [])));
    }

    public function isOverdue(): bool
    {
        return $this->first_responded_at === null
            && in_array($this->status, TicketStatus::needsAnswer(), true)
            && $this->first_response_due_at->isPast();
    }

    /** The newest mail from the customer: an answer refers to it (In-Reply-To), so it threads in their mail client. */
    public function lastInbound(): ?TicketMessage
    {
        return $this->messages()->getQuery()->reorder()->where('direction', 'in')->latest('sent_at')->latest('id')->first();
    }
}

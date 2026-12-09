<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An address on the newsletter list, with the basis it is on:
 *  - pending:      waits for a click on the confirm link (new sign-up, or the old list)
 *  - subscribed:   gets the newsletter; consent_note says why (double opt-in, existing customer, account page)
 *  - unsubscribed: e-mail and name are gone; only the hash stays, so the address is never mailed or imported again
 *
 * @property int $id
 * @property ?string $email
 * @property string $email_hash
 * @property ?string $first_name
 * @property ?int $customer_id
 * @property string $status
 * @property string $source
 * @property string $token
 * @property ?Carbon $consent_at
 * @property ?string $consent_note
 * @property ?Carbon $legacy_added_on
 * @property ?Carbon $confirm_sent_at
 * @property ?Carbon $unsubscribed_at
 * @property ?string $unsubscribe_reason
 * @property ?int $unsubscribed_after_id
 * @property Carbon $created_at
 * @property-read ?Customer $customer
 */
#[Fillable(['email', 'email_hash', 'first_name', 'customer_id', 'status', 'source', 'token', 'consent_at', 'consent_note', 'legacy_added_on', 'confirm_sent_at', 'unsubscribed_at', 'unsubscribe_reason', 'unsubscribed_after_id'])]
class Subscriber extends Model
{
    use HasFactory;

    public const PENDING = 'pending';

    public const SUBSCRIBED = 'subscribed';

    public const UNSUBSCRIBED = 'unsubscribed';

    /** Customer on the old list: kept on the basis of the existing customer relationship (soft opt-in). */
    public const FROM_IMPORT_CUSTOMER = 'import_customer';

    /** Not a customer, on the old list without a record of consent: gets one confirm mail. */
    public const FROM_IMPORT_RECONFIRM = 'import_reconfirm';

    public const FROM_SIGNUP = 'signup';

    public const FROM_ACCOUNT = 'account';

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'consent_at' => 'datetime',
            'legacy_added_on' => 'date',
            'confirm_sent_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public static function hash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }

    public static function findByEmail(string $email): ?self
    {
        return self::where('email_hash', self::hash($email))->first();
    }

    /** @param Builder<Subscriber> $query */
    public function scopeSubscribed(Builder $query): void
    {
        $query->where('status', self::SUBSCRIBED)->whereNotNull('email');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Newsletter, $this> */
    public function unsubscribedAfter(): BelongsTo
    {
        return $this->belongsTo(Newsletter::class, 'unsubscribed_after_id');
    }
}

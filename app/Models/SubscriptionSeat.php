<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\SubscriptionSeatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A named seat of a team licence (was an Excel cell comment). */
#[Fillable(['subscription_id', 'user_id', 'email', 'name', 'added_on', 'removed_on'])]
class SubscriptionSeat extends Model
{
    /** @use HasFactory<SubscriptionSeatFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'added_on' => 'date',
            'removed_on' => 'date',
        ];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }
}

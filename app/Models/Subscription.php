<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\Audited;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Access over time (monthly, yearly, team). ends_on drives reminders and automatic expiry.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $product_id
 * @property ?int $order_id
 * @property SubscriptionStatus $status
 * @property Carbon $starts_on
 * @property ?Carbon $ends_on
 * @property ?Carbon $grace_until access after ends_on while a renewal invoice is within its term
 * @property bool $renews false: the customer stopped it; it runs to its end date, no new invoice
 * @property int $seats
 * @property ?Carbon $cancelled_at
 * @property-read Customer $customer
 */
#[Fillable(['customer_id', 'product_id', 'order_id', 'status', 'starts_on', 'ends_on', 'grace_until', 'seats', 'renews', 'cancelled_at'])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'grace_until' => 'date',
            'renews' => 'boolean',
            'seats' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<SubscriptionSeat, $this> */
    public function seatAssignments(): HasMany
    {
        return $this->hasMany(SubscriptionSeat::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Orders the billing round made to renew this plan.
     *
     * @return HasMany<Order, $this>
     */
    public function renewalOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'renews_subscription_id');
    }

    /** The end date access really stops: the plan's end, or later during a grace period. */
    public function accessUntil(): ?Carbon
    {
        if ($this->ends_on === null) {
            return null;
        }

        return $this->grace_until !== null && $this->grace_until->greaterThan($this->ends_on) ? $this->grace_until : $this->ends_on;
    }
}

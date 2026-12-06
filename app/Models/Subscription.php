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
 * @property int $seats
 * @property ?Carbon $cancelled_at
 * @property-read Customer $customer
 */
#[Fillable(['customer_id', 'product_id', 'order_id', 'status', 'starts_on', 'ends_on', 'seats', 'cancelled_at'])]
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
}

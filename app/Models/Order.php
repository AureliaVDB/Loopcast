<?php

namespace App\Models;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\VatScheme;
use App\Models\Concerns\Audited;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One order; status replaces the Excel cell colours.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $product_id
 * @property ?int $course_id
 * @property OrderStatus $status
 * @property OrderSource $source
 * @property Carbon $ordered_at
 * @property int $price_excl_cents
 * @property ?string $discount_code
 * @property int $discount_cents
 * @property ?VatScheme $vat_scheme
 * @property ?string $vat_rate
 * @property ?int $vat_cents
 * @property ?int $total_cents
 * @property ?Carbon $paid_at
 * @property ?Carbon $cancelled_at
 * @property ?string $legacy_ref
 * @property ?string $legacy_invoice_number
 * @property ?string $remark
 * @property ?string $payment_reference
 * @property-read Customer $customer
 * @property-read Product $product
 * @property-read ?Course $course
 * @property ?int $renews_subscription_id
 * @property ?Carbon $period_ends_on
 * @property-read ?Subscription $subscription
 * @property-read ?Subscription $renewedSubscription
 */
#[Fillable(['customer_id', 'product_id', 'course_id', 'status', 'source', 'ordered_at', 'price_excl_cents', 'discount_code', 'discount_cents', 'vat_scheme', 'vat_rate', 'vat_cents', 'total_cents', 'paid_at', 'cancelled_at', 'legacy_ref', 'legacy_invoice_number', 'remark', 'payment_reference', 'renews_subscription_id', 'period_ends_on'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'source' => OrderSource::class,
            'vat_scheme' => VatScheme::class,
            'ordered_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'period_ends_on' => 'date',
            'price_excl_cents' => 'integer',
            'discount_cents' => 'integer',
            'vat_rate' => 'decimal:2',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }

    /**
     * A renewal: paying it moves this subscription's end date to period_ends_on.
     *
     * @return BelongsTo<Subscription, $this>
     */
    public function renewedSubscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'renews_subscription_id');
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

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }
}

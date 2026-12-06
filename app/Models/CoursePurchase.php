<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single course bought for life.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $course_id
 * @property ?int $order_id
 * @property-read Course $course
 */
#[Fillable(['customer_id', 'course_id', 'order_id'])]
class CoursePurchase extends Model
{
    use Audited;

    protected function casts(): array
    {
        return [
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}

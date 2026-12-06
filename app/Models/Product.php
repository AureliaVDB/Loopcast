<?php

namespace App\Models;

use App\Enums\BillingPeriod;
use App\Enums\ProductType;
use App\Models\Concerns\Audited;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something LoopCasts sells (subscription, licence, single course, workshop).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property ProductType $type
 * @property BillingPeriod $billing_period
 * @property ?int $price_excl_cents
 * @property int $seats
 * @property bool $active
 */
#[Fillable(['code', 'name', 'type', 'billing_period', 'price_excl_cents', 'seats', 'active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'billing_period' => BillingPeriod::class,
            'price_excl_cents' => 'integer',
            'seats' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}

<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Database\Factories\DiscountCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A discount code staff manage in the panel (SUMMER26 = 20% off yearly until 15 July).
 *
 * @property int $id
 * @property string $code
 * @property int $percent_off
 * @property ?ProductType $product_type
 * @property ?Carbon $valid_from
 * @property ?Carbon $valid_until
 * @property bool $active
 * @property ?string $note
 */
#[Fillable(['code', 'percent_off', 'product_type', 'valid_from', 'valid_until', 'active', 'note'])]
class DiscountCode extends Model
{
    /** @use HasFactory<DiscountCodeFactory> */
    use Audited, HasFactory;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'percent_off' => 'integer',
            'product_type' => ProductType::class,
            'valid_from' => 'date',
            'valid_until' => 'date',
            'active' => 'boolean',
        ];
    }

    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value) => self::normalise($value));
    }

    public static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    /** Why the code does not apply to this product on this day, or null when it does. */
    public function refusal(Product $product, CarbonInterface $day): ?string
    {
        return match (true) {
            ! $this->active => 'This code is no longer valid.',
            $this->valid_from !== null && $day->lt($this->valid_from->startOfDay()) => 'This code is not valid yet.',
            $this->valid_until !== null && $day->gt($this->valid_until->endOfDay()) => 'This code has expired.',
            $this->product_type !== null && $this->product_type !== $product->type => 'This code is not valid for this product.',
            default => null,
        };
    }

    /** Rounded to the cent, never more than the price. */
    public function discountOn(int $priceCents): int
    {
        return min($priceCents, intdiv($priceCents * $this->percent_off + 50, 100));
    }
}

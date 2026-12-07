<?php

namespace App\Services\Checkout;

use App\Enums\CourseStatus;
use App\Enums\ProductType;
use App\Models\Course;
use App\Models\DiscountCode;
use App\Models\Product;
use Carbon\CarbonInterface;
use DomainException;

/** Prices excl. VAT and discount codes. VAT itself is App\Services\Vat\VatCalculator's job. */
final class Pricing
{
    /** What can be bought on the website. Workshops stay on quote: Marieke writes those herself. */
    public function assertBuyable(Product $product, ?Course $course): void
    {
        if (! $product->active || $product->price_excl_cents === null || $product->type === ProductType::Workshop) {
            throw new DomainException('This product cannot be bought online.');
        }

        if ($product->type === ProductType::Single && ($course === null || $course->status !== CourseStatus::Published)) {
            throw new DomainException('Choose a published course to buy it on its own.');
        }
    }

    public function priceCents(Product $product, ?Course $course): int
    {
        return $product->type === ProductType::Single && $course !== null
            ? $course->single_price_cents
            : (int) $product->price_excl_cents;
    }

    /**
     * @return array{0: ?DiscountCode, 1: ?string} the code (when it applies) and otherwise why not
     */
    public function discount(?string $code, Product $product, CarbonInterface $day): array
    {
        if ($code === null || trim($code) === '') {
            return [null, null];
        }

        $discount = DiscountCode::where('code', DiscountCode::normalise($code))->first();
        if ($discount === null) {
            return [null, 'This code does not exist.'];
        }

        $refusal = $discount->refusal($product, $day);

        return $refusal === null ? [$discount, null] : [null, $refusal];
    }
}

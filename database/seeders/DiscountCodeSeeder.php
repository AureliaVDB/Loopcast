<?php

namespace Database\Seeders;

use App\Enums\ProductType;
use App\Models\DiscountCode;
use Illuminate\Database\Seeder;

/**
 * The two codes from the handbook. Created once; after that staff own them in the panel
 * (Settings > Discount codes), so a re-seed never overwrites their changes.
 */
class DiscountCodeSeeder extends Seeder
{
    public function run(): void
    {
        DiscountCode::firstOrCreate(['code' => 'SUMMER26'], [
            'percent_off' => 20, 'product_type' => ProductType::Yearly,
            'valid_until' => '2026-07-15', 'note' => 'Handbook: 20% off the yearly subscription until 15 July 2026.',
        ]);

        DiscountCode::firstOrCreate(['code' => 'BLACKFRIDAY'], [
            'percent_off' => 25, 'product_type' => ProductType::Yearly, 'active' => false,
            'note' => 'The handbook names this code without terms. Check percentage and dates, then switch it on.',
        ]);
    }
}

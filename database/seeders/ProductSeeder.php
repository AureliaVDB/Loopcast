<?php

namespace Database\Seeders;

use App\Enums\BillingPeriod;
use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Database\Seeder;

/** The product list with prices excl. VAT, as in the handbook (idempotent). */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['code' => 'monthly', 'name' => 'Monthly subscription', 'type' => ProductType::Monthly, 'billing_period' => BillingPeriod::Month, 'price_excl_cents' => 1500, 'seats' => 1],
            ['code' => 'yearly', 'name' => 'Yearly subscription', 'type' => ProductType::Yearly, 'billing_period' => BillingPeriod::Year, 'price_excl_cents' => 14900, 'seats' => 1],
            ['code' => 'team', 'name' => 'Team licence (5 seats)', 'type' => ProductType::Team, 'billing_period' => BillingPeriod::Year, 'price_excl_cents' => 59900, 'seats' => 5],
            ['code' => 'single', 'name' => 'Single course', 'type' => ProductType::Single, 'billing_period' => BillingPeriod::Once, 'price_excl_cents' => 3900, 'seats' => 1],
            ['code' => 'workshop', 'name' => 'Company workshop', 'type' => ProductType::Workshop, 'billing_period' => BillingPeriod::Once, 'price_excl_cents' => null, 'seats' => 1],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(['code' => $product['code']], $product);
        }
    }
}

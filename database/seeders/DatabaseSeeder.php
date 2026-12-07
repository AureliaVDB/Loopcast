<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Reference data first, then local demo accounts. Safe to run more than once. */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ProductSeeder::class,
            DiscountCodeSeeder::class,
            StaffSeeder::class,
            DemoCustomerSeeder::class,
        ]);
    }
}

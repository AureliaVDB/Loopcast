<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Two demo customers for LOCAL development only (never runs in production).
 * Password "password". Log in at /login.
 * - customer@loopcasts.test: a yearly subscription, valid for another year
 * - team@loopcasts.test: owner of a 5-seat team licence
 */
class DemoCustomerSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DemoCustomerSeeder skipped: only runs in local/testing.');

            return;
        }

        $this->customer('customer@loopcasts.test', 'Demo Customer', 'yearly', 1, [Role::Customer]);
        $this->customer('team@loopcasts.test', 'Demo Team Owner', 'team', 5, [Role::Customer, Role::TeamOwner]);
    }

    /** @param  list<Role>  $roles */
    private function customer(string $email, string $name, string $productCode, int $seats, array $roles): void
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
        $user->syncRoles(array_map(fn (Role $role) => $role->value, $roles));

        $customer = Customer::firstOrCreate(['email' => $email], [
            'user_id' => $user->id, 'name' => $name, 'country_code' => 'BE',
            'street' => 'Demostraat 1', 'postal_code' => '9000', 'city' => 'Gent',
        ]);

        Subscription::firstOrCreate(
            ['customer_id' => $customer->id, 'product_id' => Product::where('code', $productCode)->value('id')],
            ['status' => SubscriptionStatus::Active, 'starts_on' => today(), 'ends_on' => today()->addYear(), 'seats' => $seats],
        );
    }
}

<?php

namespace App\Services\Checkout;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Turns the checkout form into an order (status pending), replacing the mailto button
 * and Lotte typing free-text mails into the order sheet.
 *
 * - logged in: the order goes to the buyer's own customer record, billing data updated
 * - not logged in, new e-mail: a login (without password) and a customer record are created
 * - not logged in, known e-mail: refused (AccountExists), the buyer has to log in first
 */
final class PlaceOrder
{
    public function __construct(private readonly Pricing $pricing) {}

    public function handle(Product $product, ?Course $course, CheckoutData $data, ?User $buyer): Order
    {
        $this->pricing->assertBuyable($product, $course);

        [$discount, $refusal] = $this->pricing->discount($data->discountCode, $product, today());
        if ($refusal !== null) {
            throw new DomainException($refusal);
        }

        return DB::transaction(function () use ($product, $course, $data, $buyer, $discount) {
            $customer = $buyer !== null ? $this->ownCustomer($buyer, $data) : $this->newCustomer($data);
            $price = $this->pricing->priceCents($product, $course);

            return Order::create([
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'course_id' => $course?->id,
                'status' => OrderStatus::Pending,
                'source' => OrderSource::Webshop,
                'ordered_at' => now(),
                'price_excl_cents' => $price,
                'discount_code' => $discount?->code,
                'discount_cents' => $discount?->discountOn($price) ?? 0,
            ]);
        });
    }

    private function ownCustomer(User $buyer, CheckoutData $data): Customer
    {
        // Their own record, else an imported record with their e-mail that has no login linked yet.
        $customer = Customer::where('user_id', $buyer->id)->first()
            ?? Customer::where('email', $buyer->email)->whereNull('user_id')->first()
            ?? new Customer(['email' => $buyer->email]);

        $customer->fill(['user_id' => $buyer->id, ...$data->billing()])->save();

        return $customer;
    }

    private function newCustomer(CheckoutData $data): Customer
    {
        $email = mb_strtolower(trim($data->email));

        if (User::where('email', $email)->exists() || Customer::where('email', $email)->exists()) {
            throw new AccountExists('This e-mail address already has an account. Log in first, then order.');
        }

        $user = User::create(['name' => $data->name, 'email' => $email]);   // no password yet: set via the welcome mail
        $user->assignRole(Role::Customer->value);

        return Customer::create(['user_id' => $user->id, 'email' => $email, ...$data->billing()]);
    }
}

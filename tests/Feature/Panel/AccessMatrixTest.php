<?php

use App\Enums\Role;
use App\Filament\Resources\AuditLog\ActivityResource;
use App\Filament\Resources\AutomationRuns\AutomationRunResource;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\SocialPosts\SocialPostResource;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Filament\Resources\Tickets\TicketResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;

/** area => resource class, as in App\Enums\Role::AREAS */
const PANEL_AREAS = [
    'customers' => CustomerResource::class,
    'orders' => OrderResource::class,
    'subscriptions' => SubscriptionResource::class,
    'invoices' => InvoiceResource::class,
    'payments' => PaymentResource::class,
    'courses' => CourseResource::class,
    'products' => ProductResource::class,
    'users' => UserResource::class,
    'audit' => ActivityResource::class,
    'automation' => AutomationRunResource::class,
    'support' => TicketResource::class,
    'newsletter' => NewsletterResource::class,
    'social' => SocialPostResource::class,
];

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
});

function staff(Role $role): User
{
    return User::factory()->withTwoFactor()->create()->assignRole($role->value);
}

it('shows each role exactly the parts of the panel in the access matrix', function (Role $role) {
    $user = staff($role);
    $granted = collect($role->permissions())->map(fn (string $p) => explode('.', $p)[0])->unique();

    foreach (PANEL_AREAS as $area => $resource) {
        $response = $this->actingAs($user)->get($resource::getUrl('index'));

        $granted->contains($area)
            ? $response->assertOk()
            : $response->assertForbidden();
    }
})->with(Role::staff());

it('keeps customer data away from content, marketing and the developer', function (Role $role) {
    $user = staff($role);
    $customer = Customer::factory()->create();

    $this->actingAs($user)->get(CustomerResource::getUrl('view', ['record' => $customer]))->assertForbidden();
    $this->actingAs($user)->get(InvoiceResource::getUrl('index'))->assertForbidden();
})->with([Role::Content, Role::Marketing, Role::Developer]);

it('never lets anyone delete invoices, payments, orders or customers, not even an admin', function () {
    $admin = staff(Role::Admin);

    foreach ([Invoice::factory()->create(), Payment::factory()->create(), Order::factory()->create(), Customer::factory()->create()] as $record) {
        expect($admin->can('delete', $record))->toBeFalse();
    }
});

it('has no pages to type in or edit invoices and payments', function () {
    expect(InvoiceResource::hasPage('create'))->toBeFalse()
        ->and(InvoiceResource::hasPage('edit'))->toBeFalse()
        ->and(PaymentResource::hasPage('create'))->toBeFalse()
        ->and(PaymentResource::hasPage('edit'))->toBeFalse()
        ->and(OrderResource::hasPage('create'))->toBeFalse();

    $admin = staff(Role::Admin);
    expect($admin->can('update', Invoice::factory()->create()))->toBeFalse()
        ->and($admin->can('create', Invoice::class))->toBeFalse();
});

it('lets support change subscriptions but only lets finance review payments', function () {
    $payment = Payment::factory()->create();

    expect(staff(Role::Support)->can('review', $payment))->toBeFalse()
        ->and(staff(Role::Finance)->can('review', $payment))->toBeTrue()
        ->and(staff(Role::Support)->can('subscriptions.manage'))->toBeTrue()
        ->and(staff(Role::Finance)->can('subscriptions.manage'))->toBeFalse();
});

it('gives customers no panel permissions at all', function () {
    $customer = User::factory()->create()->assignRole(Role::Customer->value);

    expect($customer->getAllPermissions())->toBeEmpty();
    $this->actingAs($customer)->get(CustomerResource::getUrl('index'))->assertForbidden();
});

<?php

use App\Enums\DataRequestType;
use App\Enums\Role;
use App\Filament\Resources\AuditLog\ActivityResource;
use App\Filament\Resources\AutomationEvents\AutomationEventResource;
use App\Filament\Resources\AutomationRuns\AutomationRunResource;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\DataRequests\DataRequestResource;
use App\Filament\Resources\DiscountCodes\DiscountCodeResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Course;
use App\Models\DataRequest;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Spatie\Activitylog\Models\Activity;

/** Smoke test: every page of every resource renders with realistic records, for an admin. */
it('renders every page of the staff panel', function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    $this->actingAs($admin);

    $order = Order::factory()->create();
    $team = Subscription::factory()->create(['customer_id' => $order->customer_id, 'product_id' => Product::where('code', 'team')->value('id'), 'seats' => 5]);
    $team->seatAssignments()->create(['email' => 'seat@team.test', 'added_on' => today()]);
    $invoice = Invoice::factory()->create(['customer_id' => $order->customer_id, 'order_id' => $order->id]);
    $payment = Payment::factory()->create(['invoice_id' => $invoice->id]);
    $course = Course::factory()->create(['level' => null]);
    Video::factory()->create(['course_id' => $course->id]);
    $activity = Activity::query()->latest('id')->firstOrFail();

    $pages = [
        CustomerResource::getUrl('index'), CustomerResource::getUrl('create'),
        CustomerResource::getUrl('view', ['record' => $order->customer_id]), CustomerResource::getUrl('edit', ['record' => $order->customer_id]),
        OrderResource::getUrl('index'), OrderResource::getUrl('view', ['record' => $order]), OrderResource::getUrl('edit', ['record' => $order]),
        SubscriptionResource::getUrl('index'), SubscriptionResource::getUrl('view', ['record' => $team]), SubscriptionResource::getUrl('edit', ['record' => $team]),
        InvoiceResource::getUrl('index'), InvoiceResource::getUrl('view', ['record' => $invoice]),
        PaymentResource::getUrl('index'), PaymentResource::getUrl('view', ['record' => $payment]),
        CourseResource::getUrl('index'), CourseResource::getUrl('create'),
        CourseResource::getUrl('view', ['record' => $course]), CourseResource::getUrl('edit', ['record' => $course]),
        ProductResource::getUrl('index'), ProductResource::getUrl('view', ['record' => Product::first()]), ProductResource::getUrl('edit', ['record' => Product::first()]),
        UserResource::getUrl('index'), UserResource::getUrl('create'),
        UserResource::getUrl('view', ['record' => $admin]), UserResource::getUrl('edit', ['record' => $admin]),
        DiscountCodeResource::getUrl('index'), DiscountCodeResource::getUrl('create'),
        DiscountCodeResource::getUrl('edit', ['record' => DiscountCode::factory()->create()]),
        ActivityResource::getUrl('index'), ActivityResource::getUrl('view', ['record' => $activity]),
        DataRequestResource::getUrl('index'),
        AutomationEventResource::getUrl('index'), AutomationRunResource::getUrl('index'),
        DataRequestResource::getUrl('view', ['record' => DataRequest::create(['user_id' => $admin->id, 'type' => DataRequestType::Erasure])]),
        '/admin',
    ];

    foreach ($pages as $url) {
        $this->get($url)->assertOk();
    }
});

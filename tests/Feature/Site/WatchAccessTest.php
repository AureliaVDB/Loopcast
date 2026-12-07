<?php

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Course;
use App\Models\CoursePurchase;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Services\Access\Access;
use App\Services\Subscriptions\SeatManager;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->course = Course::factory()->create(['slug' => 'webhooks', 'status' => CourseStatus::Published]);
    $this->other = Course::factory()->create(['slug' => 'bash', 'status' => CourseStatus::Published]);
    Video::factory()->create(['course_id' => $this->course->id, 'position' => 1, 'title' => 'Lesson one', 'storage_path' => 'videos/1/lesson-one.mp4']);
    Video::factory()->create(['course_id' => $this->other->id, 'position' => 1, 'title' => 'Bash one']);
    $this->access = app(Access::class);
});

function customerWith(string $product, array $subscription = []): User
{
    $user = User::factory()->create()->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    Subscription::factory()->create([
        'customer_id' => $customer->id, 'product_id' => Product::where('code', $product)->value('id'),
        'status' => SubscriptionStatus::Active, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addMonth(), ...$subscription,
    ]);

    return $user;
}

it('sends visitors to the login page and customers without access to the course page', function () {
    $this->get('/watch/webhooks/1')->assertRedirect('/login');

    $nobody = User::factory()->create()->assignRole(Role::Customer->value);
    $this->actingAs($nobody)->get('/watch/webhooks/1')->assertRedirect('/courses/webhooks');
});

it('lets a subscriber watch, with a short-lived link signed for the public MinIO address', function () {
    $response = $this->actingAs(customerWith('yearly'))->get('/watch/webhooks/1')->assertOk()->assertSee('Lesson one');

    $src = $response->viewData('src');
    expect($src)->toStartWith('http://loopcast.ddev.site:9100/loopcast/videos/1/lesson-one.mp4')
        ->toContain('X-Amz-Signature=')
        ->toContain('X-Amz-Expires=900');
});

it('shows a placeholder for a video that is not in MinIO yet', function () {
    $this->actingAs(customerWith('yearly'))->get('/watch/bash/1')->assertOk()->assertSee('still being moved from the old video host');
});

it('stops access the day after the end date, even when nobody changed the status yet', function () {
    $user = customerWith('yearly', ['ends_on' => today()->subDay()]);   // status still "active"

    expect($this->access->canWatch($user, $this->course))->toBeFalse();
    $this->actingAs($user)->get('/watch/webhooks/1')->assertRedirect('/courses/webhooks');
});

it('gives access on the last day itself', function () {
    expect($this->access->canWatch(customerWith('monthly', ['ends_on' => today()]), $this->course))->toBeTrue();
});

it('refuses suspended and cancelled subscriptions, and disabled logins', function () {
    expect($this->access->canWatch(customerWith('yearly', ['status' => SubscriptionStatus::Suspended]), $this->course))->toBeFalse()
        ->and($this->access->canWatch(customerWith('yearly', ['status' => SubscriptionStatus::Cancelled]), $this->course))->toBeFalse();

    $disabled = customerWith('yearly');
    $disabled->update(['disabled_at' => now()]);
    expect($this->access->canWatch($disabled->fresh(), $this->course))->toBeFalse();
});

it('gives a team seat access until the seat is removed', function () {
    $owner = customerWith('team', ['seats' => 5]);
    $licence = Subscription::whereHas('customer', fn ($q) => $q->where('user_id', $owner->id))->firstOrFail();
    $colleague = User::factory()->create(['email' => 'colleague@team.test']);

    $seat = app(SeatManager::class)->add($licence, 'colleague@team.test');
    expect($this->access->canWatch($colleague, $this->course))->toBeTrue()
        ->and($this->access->canWatch($owner, $this->course))->toBeTrue();

    app(SeatManager::class)->remove($seat);
    expect($this->access->canWatch($colleague->fresh(), $this->course))->toBeFalse();
});

it('opens only the bought course with a single-course purchase, for life', function () {
    $user = User::factory()->create()->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    CoursePurchase::create(['customer_id' => $customer->id, 'course_id' => $this->course->id]);

    $this->travel(5)->years();
    expect($this->access->canWatch($user, $this->course))->toBeTrue()
        ->and($this->access->canWatch($user, $this->other))->toBeFalse();
});

it('keeps drafts closed to customers, open to admin and content', function () {
    $draft = Course::factory()->create(['status' => CourseStatus::Draft]);

    expect($this->access->canWatch(customerWith('yearly'), $draft))->toBeFalse()
        ->and($this->access->canWatch(User::factory()->create()->assignRole(Role::Content->value), $draft))->toBeTrue()
        ->and($this->access->canWatch(User::factory()->create()->assignRole(Role::Support->value), $draft))->toBeFalse()
        ->and($this->access->canWatch(User::factory()->create()->assignRole(Role::Support->value), $this->course))->toBeTrue();
});

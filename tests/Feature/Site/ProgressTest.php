<?php

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoProgress;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->course = Course::factory()->create(['slug' => 'webhooks', 'status' => CourseStatus::Published]);
    $this->first = Video::factory()->create(['course_id' => $this->course->id, 'position' => 1, 'title' => 'Lesson one', 'duration_seconds' => 600, 'storage_path' => 'videos/1/one.mp4']);
    $this->second = Video::factory()->create(['course_id' => $this->course->id, 'position' => 2, 'title' => 'Lesson two', 'duration_seconds' => 300]);

    $this->viewer = User::factory()->create()->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $this->viewer->id, 'email' => $this->viewer->email]);
    Subscription::factory()->create([
        'customer_id' => $customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'),
        'status' => SubscriptionStatus::Active, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addMonth(),
    ]);
});

function reportProgress(Video $video, int $position, bool $ended = false)
{
    return test()->postJson('/watch/progress', ['video_id' => $video->id, 'position' => $position, 'ended' => $ended]);
}

it('saves where the viewer stopped, capped to the length of the video', function () {
    $this->actingAs($this->viewer);

    reportProgress($this->first, 125)->assertOk()->assertJson(['position' => 125, 'completed' => false]);
    reportProgress($this->first, 99999)->assertUnprocessable();   // more than a day: rejected
    reportProgress($this->first, 5000)->assertOk()->assertJson(['position' => 600]);

    expect(VideoProgress::where('user_id', $this->viewer->id)->count())->toBe(1);
});

it('marks a video watched at the end or from 90%, and keeps it watched', function () {
    $this->actingAs($this->viewer);

    reportProgress($this->first, 539)->assertJson(['completed' => false]);
    reportProgress($this->first, 540)->assertJson(['completed' => true]);
    reportProgress($this->first, 10)->assertJson(['completed' => true]);   // watching again does not undo it
    reportProgress($this->second, 20, ended: true)->assertJson(['completed' => true]);
});

it('answers 404 for videos the viewer may not watch, and asks visitors to log in', function () {
    $locked = Video::factory()->create(['course_id' => Course::factory()->create(['status' => CourseStatus::Draft])->id]);   // not public yet
    $nobody = User::factory()->create()->assignRole(Role::Customer->value);

    $this->actingAs($nobody);
    reportProgress($this->first, 10)->assertNotFound();
    $this->actingAs($this->viewer);
    reportProgress($locked, 10)->assertNotFound();
    $this->postJson('/watch/progress', ['video_id' => 999999, 'position' => 1])->assertNotFound();

    expect(VideoProgress::count())->toBe(0);
});

it('resumes an unfinished video and starts a finished one from the beginning', function () {
    VideoProgress::create(['user_id' => $this->viewer->id, 'video_id' => $this->first->id, 'position_seconds' => 125]);
    VideoProgress::create(['user_id' => $this->viewer->id, 'video_id' => $this->second->id, 'position_seconds' => 300, 'completed_at' => now()]);
    $this->actingAs($this->viewer);

    $this->get('/watch/webhooks/1')->assertOk()->assertViewHas('startAt', 125)->assertSee('Continuing where you stopped');
    $this->get('/watch/webhooks/2')->assertOk()->assertViewHas('startAt', 0);
});

it('shows watched videos on the course page and the unfinished one on the account page', function () {
    VideoProgress::create(['user_id' => $this->viewer->id, 'video_id' => $this->first->id, 'position_seconds' => 125]);
    VideoProgress::create(['user_id' => $this->viewer->id, 'video_id' => $this->second->id, 'position_seconds' => 300, 'completed_at' => now()]);
    $this->actingAs($this->viewer);

    $this->get('/courses/webhooks')->assertOk()->assertSee('1 of 2 watched');
    $this->get('/account')->assertOk()->assertSee('Continue watching')->assertSee('Lesson one')->assertSee('at 02:05');
});

<?php

use App\Enums\AutomationRunStatus;
use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Models\AutomationEvent;
use App\Models\AutomationRun;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Automation\AutomationTokens;
use App\Services\Automation\Outbox;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    config(['app.url' => 'http://loopcast.ddev.site']);
    $this->customer = Customer::factory()->create([
        'email' => 'buyer@fixture.test', 'name' => 'Nora Fixture', 'street' => 'Teststraat 3',
        'vat_number' => 'BE0123456781', 'company' => 'Fixture BV', 'country_code' => 'BE',
    ]);
    $this->event = app(Outbox::class)->record('order.paid', Order::factory()->create(['customer_id' => $this->customer->id]));
});

function apiToken(string $workflow): string
{
    return app(AutomationTokens::class)->issue($workflow)->plainTextToken;
}

it('refuses calls without a token, and tokens without the ability', function () {
    $this->getJson("/api/events/{$this->event->uuid}")->assertUnauthorized();

    $this->withToken(apiToken('errors'))->getJson("/api/events/{$this->event->uuid}")->assertForbidden();
    $this->withToken(apiToken('errors'))->getJson('/api/courses')->assertForbidden();
});

it('gives the onboarding workflow only what it needs, with public links', function () {
    $json = $this->withToken(apiToken('onboarding'))->getJson("/api/events/{$this->event->uuid}")->assertOk()->json();

    expect($json['type'])->toBe('order.paid')
        ->and($json['data']['customer'])->toBe(['first_name' => 'Nora', 'email' => 'buyer@fixture.test'])
        ->and($json['data']['is_company'])->toBeTrue()
        ->and($json['data']['links']['account'])->toBe('http://loopcast.ddev.site/account');
    expect(json_encode($json))->not->toContain('Teststraat')->not->toContain('BE0123456781')->not->toContain('Fixture BV');

    $this->withToken(apiToken('onboarding'))->getJson('/api/events/00000000-0000-4000-8000-000000000000')->assertNotFound();
});

it('hides the customer once they are erased', function () {
    $this->customer->forceFill(['email' => "erased-customer-{$this->customer->id}@erased.invalid", 'name' => null])->save();

    $this->withToken(apiToken('onboarding'))->getJson("/api/events/{$this->event->uuid}")->assertOk()->assertJsonPath('data.customer', null);
});

it('lists published courses only, filtered and limited', function () {
    Course::factory()->create(['status' => CourseStatus::Published, 'level' => CourseLevel::Beginner, 'title' => 'Start here']);
    Course::factory()->create(['status' => CourseStatus::Draft, 'level' => CourseLevel::Beginner, 'title' => 'Not public']);
    Course::factory()->create(['status' => CourseStatus::Published, 'level' => CourseLevel::Advanced, 'title' => 'Too hard']);
    $token = apiToken('onboarding');

    $titles = collect($this->withToken($token)->getJson('/api/courses?level=beginner')->assertOk()->json('data'))->pluck('title');
    expect($titles->all())->toBe(['Start here']);

    $this->withToken($token)->getJson('/api/courses?limit=500')->assertUnprocessable();
});

it('records runs: success marks the event processed, errors are logged', function () {
    $token = apiToken('onboarding');

    $this->withToken($token)->postJson('/api/automation-runs', ['workflow' => '1 · Order paid → onboarding', 'execution_id' => '41', 'status' => 'success', 'event' => $this->event->uuid])
        ->assertCreated();
    expect($this->event->fresh()->processed_at)->not->toBeNull();

    $this->withToken(apiToken('errors'))->postJson('/api/automation-runs', ['workflow' => '1 · Order paid → onboarding', 'status' => 'error', 'node' => 'Fetch event details', 'message' => 'Authorization failed'])
        ->assertCreated();
    expect(AutomationRun::where('status', AutomationRunStatus::Error)->sole()->node)->toBe('Fetch event details');

    $this->withToken($token)->postJson('/api/automation-runs', ['workflow' => 'x', 'status' => 'maybe'])->assertUnprocessable();
});

it('stops a token at once when it is replaced, or when its login is disabled', function () {
    $old = apiToken('onboarding');
    $new = apiToken('onboarding');

    $this->withToken($old)->getJson('/api/courses')->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $this->withToken($new)->getJson('/api/courses')->assertOk();

    AutomationTokens::user()->update(['disabled_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->withToken($new)->getJson('/api/courses')->assertForbidden();
});

it('limits each token to 120 calls a minute', function () {
    $token = apiToken('onboarding');
    foreach (range(1, 120) as $i) {
        $this->withToken($token)->getJson('/api/courses?limit=1');
    }

    $this->withToken($token)->getJson('/api/courses?limit=1')->assertTooManyRequests();
});

it('never lets the technical n8n login into the panel or the website', function () {
    $user = AutomationTokens::user();

    expect($user->isStaff())->toBeFalse()->and($user->password)->toBeNull()->and($user->getRoleNames())->toBeEmpty();
    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('does not keep event data in the outbox', function () {
    expect(array_keys(AutomationEvent::first()->getAttributes()))->not->toContain('payload');
});

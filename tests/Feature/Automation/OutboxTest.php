<?php

use App\Enums\AutomationEventStatus;
use App\Enums\Role;
use App\Filament\Resources\AutomationEvents\Pages\ListAutomationEvents;
use App\Models\AutomationEvent;
use App\Models\Order;
use App\Models\User;
use App\Services\Automation\Outbox;
use App\Services\Orders\FulfilOrder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    config(['loopcast.n8n.webhook_secret' => 'test-webhook-secret', 'loopcast.n8n.webhook_base_url' => 'http://n8n.test/webhook']);
});

it('records an order.paid event when an order is paid, once', function () {
    Http::fake(['n8n.test/*' => Http::response(['message' => 'Workflow was started'])]);
    $order = Order::factory()->create();

    app(FulfilOrder::class)->markPaid($order, 'fake_1');
    app(FulfilOrder::class)->markPaid($order, 'fake_1');   // a retried payment webhook

    $event = AutomationEvent::sole();
    expect($event->type)->toBe('order.paid')->and($event->subject_id)->toBe($order->id);
});

it('sends only the event id and type, with the shared secret', function () {
    Http::fake(['n8n.test/*' => Http::response(['message' => 'Workflow was started'])]);
    $order = Order::factory()->create();
    $event = app(Outbox::class)->record('order.paid', $order);

    expect(app(Outbox::class)->deliver($event))->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://n8n.test/webhook/order-paid'
        && $request->header('X-Loopcast-Token') === ['test-webhook-secret']
        && array_keys($request->data()) === ['event', 'type', 'attempt']
        && $request['event'] === $event->uuid
        && ! str_contains($request->body(), $order->customer->email));
    expect($event->fresh()->status)->toBe(AutomationEventStatus::Delivered);
});

it('posts an event once when two senders pick it up at the same time', function () {
    Http::fake(['n8n.test/*' => Http::response(['message' => 'Workflow was started'])]);
    $event = app(Outbox::class)->record('order.paid', Order::factory()->create());

    // The job after a payment and the scheduled automation:deliver both loaded the pending event.
    $byJob = AutomationEvent::findOrFail($event->id);
    $byScheduler = AutomationEvent::findOrFail($event->id);

    expect(app(Outbox::class)->deliver($byJob))->toBeTrue()
        ->and(app(Outbox::class)->deliver($byScheduler))->toBeFalse();

    Http::assertSentCount(1);
    expect($event->fresh())->status->toBe(AutomationEventStatus::Delivered)->attempts->toBe(1);
});

it('retries with back-off when n8n is down, and gives up after the last step', function () {
    Http::fake(['n8n.test/*' => Http::response('down', 503)]);
    $event = app(Outbox::class)->record('order.paid', Order::factory()->create());
    $outbox = app(Outbox::class);

    $this->freezeTime();
    $outbox->deliver($event);
    expect($event->fresh())->status->toBe(AutomationEventStatus::Pending)->attempts->toBe(1)
        ->and($event->fresh()->next_attempt_at->toDateTimeString())->toBe(now()->addMinute()->toDateTimeString())
        ->and($event->fresh()->last_error)->toContain('503');

    // Not due yet: the scheduler skips it.
    expect($outbox->deliverDue())->toBe([0, 0]);

    foreach (Outbox::BACKOFF_MINUTES as $i => $minutes) {
        $this->travel($minutes + 1)->minutes();
        $outbox->deliverDue();
    }
    expect($event->fresh())->status->toBe(AutomationEventStatus::Failed)->attempts->toBe(6)->next_attempt_at->toBeNull();
});

it('keeps the event waiting when n8n is not configured, without breaking the payment', function () {
    config(['loopcast.n8n.webhook_secret' => '']);
    Http::fake();
    $order = Order::factory()->create();

    app(FulfilOrder::class)->markPaid($order, 'fake_2');
    $event = AutomationEvent::sole();
    app(Outbox::class)->deliver($event);

    expect($order->fresh()->status->value)->toBe('paid')
        ->and($event->fresh()->status)->toBe(AutomationEventStatus::Pending)
        ->and($event->fresh()->last_error)->toContain('ddev n8n-setup');
    Http::assertNothingSent();
});

it('lets admin send a failed event again; the developer only looks', function () {
    Http::fake(['n8n.test/*' => Http::response(['message' => 'Workflow was started'])]);
    $event = app(Outbox::class)->record('order.paid', Order::factory()->create());
    $event->update(['status' => AutomationEventStatus::Failed, 'attempts' => 6, 'last_error' => 'n8n answered HTTP 503']);

    $this->actingAs(User::factory()->withTwoFactor()->create()->assignRole(Role::Developer->value));
    Livewire::test(ListAutomationEvents::class)->assertCanSeeTableRecords([$event])->assertTableActionHidden('retry', $event);

    $this->actingAs(User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value));
    Livewire::test(ListAutomationEvents::class)->callTableAction('retry', $event)->assertNotified('Delivered to n8n');
    expect($event->fresh()->status)->toBe(AutomationEventStatus::Delivered);

    $this->actingAs(User::factory()->create()->assignRole(Role::Support->value))->get('/admin/automation-events')->assertForbidden();
});

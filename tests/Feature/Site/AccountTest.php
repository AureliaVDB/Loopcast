<?php

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Livewire\AccountProfile;
use App\Livewire\TeamSeats;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Invoicing\InvoiceIssuer;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->user = User::factory()->create(['email' => 'me@fixture.test'])->assignRole(Role::Customer->value);
    $this->customer = Customer::factory()->create(['user_id' => $this->user->id, 'email' => 'me@fixture.test']);
});

it('shows what the customer can watch until when, and their invoices', function () {
    Subscription::factory()->create(['customer_id' => $this->customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'), 'status' => SubscriptionStatus::Active, 'starts_on' => today(), 'ends_on' => today()->addYear()]);
    $invoice = app(InvoiceIssuer::class)->forOrder(Order::factory()->create(['customer_id' => $this->customer->id]));

    $this->actingAs($this->user)->get('/account')->assertOk()
        ->assertSee('Yearly subscription')->assertSee(today()->addYear()->format('d/m/Y'))
        ->assertSee($invoice->number)->assertSee('€ 180,29')->assertSee((string) $invoice->payment_reference);
});

it('downloads only the customer\'s own platform invoices', function () {
    $own = app(InvoiceIssuer::class)->forOrder(Order::factory()->create(['customer_id' => $this->customer->id]));
    $someoneElses = app(InvoiceIssuer::class)->forOrder(Order::factory()->create());
    $legacy = Invoice::factory()->create(['customer_id' => $this->customer->id, 'is_legacy' => true, 'legacy_ref' => 'facturen-2026:row-8']);

    $this->actingAs($this->user)->get("/account/invoices/{$own->id}/pdf")->assertOk()->assertDownload("loopcasts-invoice-{$own->number}.pdf");
    $this->actingAs($this->user)->get("/account/invoices/{$someoneElses->id}/pdf")->assertNotFound();
    $this->actingAs($this->user)->get("/account/invoices/{$legacy->id}/pdf")->assertNotFound();
});

it('lets the customer update their invoice details, and re-checks a new VAT number', function () {
    $this->customer->update(['vat_number' => 'NL123456789B01', 'vat_valid' => true, 'vat_checked_at' => now()]);

    Livewire::actingAs($this->user)->test(AccountProfile::class)
        ->assertSet('vat_number', 'NL123456789B01')
        ->set('company', 'Fixture BV')->set('vat_number', 'nl 987654321 b01')->set('po_number', 'PO-42')->set('country_code', 'nl')
        ->call('save')->assertHasNoErrors()->assertSet('saved', true);

    $customer = $this->customer->fresh();
    expect($customer->vat_number)->toBe('NL987654321B01')
        ->and($customer->country_code)->toBe('NL')
        ->and($customer->po_number)->toBe('PO-42')
        ->and($customer->vat_valid)->toBeNull();   // checked again before the next invoice
});

it('lets a team owner manage the seats of their own licence', function () {
    $licence = Subscription::factory()->create(['customer_id' => $this->customer->id, 'product_id' => Product::where('code', 'team')->value('id'), 'status' => SubscriptionStatus::Active, 'starts_on' => today(), 'ends_on' => today()->addYear(), 'seats' => 2]);

    $component = Livewire::actingAs($this->user)->test(TeamSeats::class, ['licence' => $licence])
        ->set('email', 'one@team.test')->call('add')->assertSee('Seat added for one@team.test')
        ->set('email', 'two@team.test')->call('add')
        ->assertSee('2 of 2 in use')->assertDontSee('Add seat');

    $seat = $licence->seatAssignments()->where('email', 'one@team.test')->firstOrFail();
    $component->call('remove', $seat->id)->assertSee('1 of 2 in use');

    expect($seat->fresh()->removed_on)->not->toBeNull();
});

it('does not let anyone manage seats of someone else\'s licence', function () {
    $stranger = Customer::factory()->create();
    $licence = Subscription::factory()->create(['customer_id' => $stranger->id, 'product_id' => Product::where('code', 'team')->value('id'), 'seats' => 5]);

    Livewire::actingAs($this->user)->test(TeamSeats::class, ['licence' => $licence])->assertForbidden();
});

it('keeps the account page behind the login', function () {
    $this->get('/account')->assertRedirect('/login');
});

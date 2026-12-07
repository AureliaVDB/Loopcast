<?php

use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\Invoicing\InvoiceIssuer;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->finance = User::factory()->withTwoFactor()->create()->assignRole(Role::Finance->value);
    $this->support = User::factory()->create()->assignRole(Role::Support->value);
});

it('lets finance issue the invoice of an order from the order page', function () {
    $order = Order::factory()->create();
    $this->actingAs($this->finance);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('issueInvoice')
        ->assertNotified();

    expect($order->invoices()->count())->toBe(1);

    // Once issued, the button is gone.
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('issueInvoice');
});

it('hides "Issue invoice" from support and on old-sheet orders', function () {
    $order = Order::factory()->create();
    $legacy = Order::factory()->create(['legacy_ref' => 'orders-2026:row-9']);

    $this->actingAs($this->support);
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('issueInvoice');

    $this->actingAs($this->finance);
    Livewire::test(ViewOrder::class, ['record' => $legacy->getRouteKey()])->assertActionHidden('issueInvoice');
});

it('lets finance cancel an invoice with a credit note, once', function () {
    $invoice = app(InvoiceIssuer::class)->forOrder(Order::factory()->create());
    $this->actingAs($this->finance);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->callAction('creditNote');

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Credited)
        ->and(Invoice::where('credits_invoice_id', $invoice->id)->count())->toBe(1);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionHidden('creditNote');
});

it('lets support download an invoice PDF but not credit it', function () {
    $invoice = app(InvoiceIssuer::class)->forOrder(Order::factory()->create());
    $this->actingAs($this->support);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertActionHidden('creditNote')
        ->callAction('downloadPdf')
        ->assertFileDownloaded("{$invoice->number}.pdf");
});

it('has no PDF button for old Word invoices', function () {
    $legacy = Invoice::factory()->create(['is_legacy' => true, 'legacy_ref' => 'facturen-2026:row-5']);
    $this->actingAs($this->finance);

    Livewire::test(ViewInvoice::class, ['record' => $legacy->getRouteKey()])->assertActionHidden('downloadPdf');
});

it('checks a VAT number with VIES from the customer page', function () {
    $customer = Customer::factory()->euCompany('NL')->create(['vat_number' => 'NL123456789B01']);
    $this->actingAs($this->support);

    Livewire::test(ViewCustomer::class, ['record' => $customer->getRouteKey()])
        ->callAction('checkVat')
        ->assertNotified('VIES: valid');

    expect($customer->fresh()->vat_valid)->toBeTrue();
});

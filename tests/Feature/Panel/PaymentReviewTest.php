<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\Role;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->finance = User::factory()->withTwoFactor()->create()->assignRole(Role::Finance->value);
    $this->actingAs($this->finance);
    $this->invoice = Invoice::factory()->create(['status' => InvoiceStatus::Open, 'total_cents' => 18029]);
});

function suggested(Invoice $invoice, array $attributes = []): Payment
{
    return Payment::factory()->create([
        'invoice_id' => $invoice->id, 'amount_cents' => 18029,
        'match_status' => PaymentMatchStatus::Suggested, 'match_method' => 'amount_name', ...$attributes,
    ]);
}

it('lists the payments that wait for a person', function () {
    $waiting = suggested($this->invoice);
    $done = Payment::factory()->create(['match_status' => PaymentMatchStatus::Matched]);

    Livewire::test(ListPayments::class)
        ->assertCanSeeTableRecords([$waiting])
        ->assertCanNotSeeTableRecords([$done]);
});

it('confirms a suggestion: the invoice is paid and the decision is recorded', function () {
    $payment = suggested($this->invoice);

    Livewire::test(ListPayments::class)->callTableAction('confirm', $payment);

    expect($payment->fresh()->match_status)->toBe(PaymentMatchStatus::Confirmed)
        ->and($payment->fresh()->matched_by)->toBe($this->finance->id)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('links an unmatched payment to an invoice a person picks', function () {
    $payment = Payment::factory()->create(['amount_cents' => 18029, 'match_status' => PaymentMatchStatus::Unmatched]);

    Livewire::test(ListPayments::class)->callTableAction('link', $payment, ['invoice_id' => $this->invoice->id]);

    expect($payment->fresh()->invoice_id)->toBe($this->invoice->id)
        ->and($payment->fresh()->match_method)->toBe('manual')
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('ignores a bank line that is not a customer payment', function () {
    $payment = Payment::factory()->create(['match_status' => PaymentMatchStatus::Unmatched]);

    Livewire::test(ListPayments::class)->callTableAction('ignore', $payment);

    expect($payment->fresh()->match_status)->toBe(PaymentMatchStatus::Ignored)
        ->and($payment->fresh()->matched_by)->toBe($this->finance->id);
});

it('bulk-confirms only the suggestions', function () {
    $other = Invoice::factory()->create(['status' => InvoiceStatus::Open, 'total_cents' => 18029]);
    $a = suggested($this->invoice);
    $b = suggested($other);
    $unmatched = Payment::factory()->create(['match_status' => PaymentMatchStatus::Unmatched]);

    Livewire::test(ListPayments::class)
        ->set('tableFilters.match_status.values', [])
        ->callTableBulkAction('confirmSelected', [$a, $b, $unmatched]);

    expect($a->fresh()->match_status)->toBe(PaymentMatchStatus::Confirmed)
        ->and($b->fresh()->match_status)->toBe(PaymentMatchStatus::Confirmed)
        ->and($unmatched->fresh()->match_status)->toBe(PaymentMatchStatus::Unmatched);
});

it('hides the review actions from roles that may not review', function () {
    $payment = suggested($this->invoice);
    $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    $this->actingAs($admin);   // admin may review too

    Livewire::test(ListPayments::class)->assertTableActionVisible('confirm', $payment);

    expect(User::factory()->create()->assignRole(Role::Support->value)->can('review', $payment))->toBeFalse();
});

<?php

use App\Models\Customer;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

it('records who changed what on a customer', function () {
    $staff = User::factory()->create();
    $customer = Customer::factory()->create(['po_number' => null]);

    $this->actingAs($staff);
    $customer->update(['po_number' => 'PO-4711']);

    $entry = Activity::where('subject_type', Customer::class)->where('event', 'updated')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->causer_id)->toBe($staff->id)
        ->and($entry->properties['attributes'])->toBe(['po_number' => 'PO-4711'])
        ->and($entry->properties['old'])->toBe(['po_number' => null]);
});

it('never writes password hashes into the audit log', function () {
    $user = User::factory()->create();
    $user->update(['password' => 'a-new-password', 'legacy_password_md5' => md5('x')]);

    $logged = Activity::where('subject_type', User::class)->get()->pluck('properties')->toJson();

    expect($logged)->not->toContain('password');
});

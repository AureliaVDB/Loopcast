<?php

use App\Enums\Role;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    $this->actingAs($this->admin);
});

it('logs who changed a customer and what changed', function () {
    $customer = Customer::factory()->create(['po_number' => null]);

    Livewire::test(EditCustomer::class, ['record' => $customer->getRouteKey()])
        ->fillForm(['po_number' => 'PO-123'])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::where('subject_type', Customer::class)->where('subject_id', $customer->id)->where('event', 'updated')->latest('id')->firstOrFail();

    expect($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->properties['attributes']['po_number'])->toBe('PO-123')
        ->and($entry->properties['old']['po_number'])->toBeNull();
});

it('logs role changes', function () {
    $lotte = User::factory()->create()->assignRole(Role::Support->value);
    $finance = RoleModel::findByName(Role::Finance->value)->id;
    $support = RoleModel::findByName(Role::Support->value)->id;

    Livewire::test(EditUser::class, ['record' => $lotte->getRouteKey()])
        ->fillForm(['roles' => [$support, $finance]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($lotte->fresh()->hasRole(Role::Finance->value))->toBeTrue();

    $entry = Activity::where('description', 'roles changed')->latest('id')->firstOrFail();
    expect($entry->properties['old']['roles'])->toBe(['support'])
        ->and($entry->properties['attributes']['roles'])->toBe(['finance', 'support'])
        ->and($entry->causer_id)->toBe($this->admin->id);
});

it('does not let an admin remove their own admin role or disable themselves', function () {
    Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
        ->assertFormFieldIsDisabled('roles')
        ->assertFormFieldIsDisabled('disabled_at')
        ->fillForm(['roles' => [], 'disabled_at' => true])
        ->call('save');

    expect($this->admin->fresh()->hasRole(Role::Admin->value))->toBeTrue()
        ->and($this->admin->fresh()->disabled_at)->toBeNull();
});

it('disables another login', function () {
    $tom = User::factory()->create()->assignRole(Role::Developer->value);

    Livewire::test(EditUser::class, ['record' => $tom->getRouteKey()])
        ->fillForm(['disabled_at' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tom->fresh()->disabled_at)->not->toBeNull();
    $this->actingAs($tom->fresh())->get('/admin')->assertForbidden();
});

it('remembers the last login without writing an audit entry for it', function () {
    $user = User::factory()->create(['password' => 'a-long-test-password'])->assignRole(Role::Support->value);
    $before = Activity::count();

    auth()->logout();
    auth()->attempt(['email' => $user->email, 'password' => 'a-long-test-password']);

    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and(Activity::count())->toBe($before);
});

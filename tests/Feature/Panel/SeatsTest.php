<?php

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Subscriptions\Pages\EditSubscription;
use App\Filament\Resources\Subscriptions\RelationManagers\SeatsRelationManager;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\SeatManager;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->licence = Subscription::factory()->create([
        'product_id' => Product::where('code', 'team')->value('id'),
        'seats' => 2, 'status' => SubscriptionStatus::Active, 'ends_on' => now()->addYear(),
    ]);
    $this->seats = app(SeatManager::class);
});

it('adds seats up to the limit and refuses the next one', function () {
    $this->seats->add($this->licence, 'one@team.test', 'One');
    $this->seats->add($this->licence, 'Two@Team.test ');

    expect(fn () => $this->seats->add($this->licence, 'three@team.test'))
        ->toThrow(DomainException::class, 'All 2 seats are in use');

    expect($this->licence->seatAssignments()->pluck('email')->all())->toBe(['one@team.test', 'two@team.test']);
});

it('refuses the same person twice and seats on an expired licence', function () {
    $this->seats->add($this->licence, 'one@team.test');

    expect(fn () => $this->seats->add($this->licence, 'ONE@team.test'))->toThrow(DomainException::class, 'already has a seat');

    $this->licence->update(['status' => SubscriptionStatus::Expired]);
    expect(fn () => $this->seats->add($this->licence, 'new@team.test'))->toThrow(DomainException::class, 'active licence');
});

it('frees a seat when one is removed, and keeps the history', function () {
    $first = $this->seats->add($this->licence, 'one@team.test');
    $this->seats->add($this->licence, 'two@team.test');

    $this->seats->remove($first);
    $this->seats->add($this->licence, 'three@team.test');

    expect($this->licence->seatAssignments()->count())->toBe(3)
        ->and($this->licence->seatAssignments()->whereNull('removed_on')->count())->toBe(2)
        ->and($first->fresh()->removed_on->isToday())->toBeTrue();
});

it('links a seat to an existing login', function () {
    $login = User::factory()->create(['email' => 'one@team.test']);

    expect($this->seats->add($this->licence, 'one@team.test')->user_id)->toBe($login->id);
});

it('lets support add a seat from the licence page, and shows the limit when it is full', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Support->value));
    $component = fn () => Livewire::test(SeatsRelationManager::class, ['ownerRecord' => $this->licence, 'pageClass' => EditSubscription::class]);

    $component()->callTableAction('addSeat', data: ['email' => 'one@team.test', 'name' => 'One'])->assertNotified('Seat added');
    $component()->callTableAction('addSeat', data: ['email' => 'two@team.test']);
    $component()->callTableAction('addSeat', data: ['email' => 'three@team.test'])->assertNotified('Seat not added');

    expect($this->licence->seatAssignments()->count())->toBe(2);
});

it('does not let finance change seats', function () {
    $this->actingAs(User::factory()->withTwoFactor()->create()->assignRole(Role::Finance->value));

    Livewire::test(SeatsRelationManager::class, ['ownerRecord' => $this->licence, 'pageClass' => EditSubscription::class])
        ->assertTableActionHidden('addSeat');
});

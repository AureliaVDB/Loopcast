<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('creates every platform role', function () {
    expect(Spatie\Permission\Models\Role::pluck('name')->sort()->values()->all())
        ->toBe(collect(Role::cases())->map->value->sort()->values()->all());
});

it('lets staff into the admin panel', function (Role $role) {
    $user = User::factory()->withTwoFactor()->create()->assignRole($role->value);   // required for admin and finance

    $this->actingAs($user)->get('/admin')->assertOk();
})->with(Role::staff());

it('keeps customers and team owners out of the admin panel', function (Role $role) {
    $user = User::factory()->create()->assignRole($role->value);

    $this->actingAs($user)->get('/admin')->assertForbidden();
})->with([Role::Customer, Role::TeamOwner]);

it('locks out a disabled staff member', function () {
    $user = User::factory()->create(['disabled_at' => now()])->assignRole(Role::Admin->value);

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

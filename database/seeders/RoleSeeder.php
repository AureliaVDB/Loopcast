<?php

namespace Database\Seeders;

use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the platform roles and their permissions from the matrix in App\Enums\Role (idempotent).
 * "manage" includes "view", so a role with customers.manage also gets customers.view.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Role::AREAS as $area) {
            Permission::findOrCreate("{$area}.view", 'web');
            Permission::findOrCreate("{$area}.manage", 'web');
        }

        foreach (Role::cases() as $role) {
            $granted = collect($role->permissions())
                ->flatMap(fn (string $permission) => str_ends_with($permission, '.manage')
                    ? [$permission, str_replace('.manage', '.view', $permission)]
                    : [$permission])
                ->unique()->values()->all();

            RoleModel::findOrCreate($role->value, 'web')->syncPermissions($granted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

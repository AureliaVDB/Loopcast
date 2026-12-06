<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo staff accounts for LOCAL development only (never runs in production).
 * Password for all of them: "password". Log in at /admin.
 */
class StaffSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('StaffSeeder skipped: only runs in local/testing.');

            return;
        }

        $staff = [
            ['Marieke De Smet', 'marieke@loopcasts.test', [Role::Admin, Role::Finance]],
            ['Lotte Janssens', 'lotte@loopcasts.test', [Role::Support]],
            ['Pieter Claes', 'pieter@loopcasts.test', [Role::Content]],
            ['Yasmine El Amrani', 'yasmine@loopcasts.test', [Role::Marketing]],
            ['Tom Verhaeghe', 'tom@loopcasts.test', [Role::Developer]],
        ];

        foreach ($staff as [$name, $email, $roles]) {
            $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            $user->syncRoles(array_map(fn (Role $role) => $role->value, $roles));
        }
    }
}

<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * A login: staff member, customer or team-seat holder.
 * Staff roles (Role::staff()) open the /admin panel; customers never do.
 *
 * @property ?Carbon $last_login_at
 * @property ?Carbon $disabled_at
 */
#[Fillable(['name', 'email', 'password', 'legacy_password_md5', 'last_login_at', 'disabled_at'])]
#[Hidden(['password', 'legacy_password_md5', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'disabled_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return HasOne<Customer, $this> */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtolower(trim($value)));
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(array_map(fn (Role $role) => $role->value, Role::staff()));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->disabled_at === null && $this->isStaff();
    }

    public function getFilamentName(): string
    {
        return $this->name ?? $this->email;
    }
}

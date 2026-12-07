<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin and finance must set up two-factor login before they can use the panel: they handle
 * money, invoices and GDPR erasures. Other staff may turn it on in their profile.
 *
 * Filament can only require it for a whole panel; this middleware takes Filament's place and
 * hands over to Filament's own check for the roles that need it.
 */
class RequireTwoFactorForMoneyRoles
{
    /** The roles that must use two-factor login. */
    public const ROLES = [Role::Admin, Role::Finance];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || ! self::mustUseTwoFactor($user)) {
            return $next($request);
        }

        return app(EnsureMultiFactorAuthenticationIsEnabled::class)->handle($request, $next);
    }

    public static function mustUseTwoFactor(User $user): bool
    {
        return $user->hasAnyRole(array_map(fn (Role $role) => $role->value, self::ROLES));
    }
}

<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Logins imported from the old members script only have an unsalted MD5 hash.
 *
 * On the first successful login the password is checked against that MD5 hash once,
 * then stored as a bcrypt hash and the MD5 hash is erased. From then on the login is
 * like any other. A wrong password changes nothing. A password reset also erases the
 * MD5 hash (see AppServiceProvider), so after either event no MD5 hash is left.
 */
final class LegacyPasswordUserProvider extends EloquentUserProvider
{
    /** @param  array<string, mixed>  $credentials */
    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $plain = $credentials['password'] ?? null;

        if (! is_string($plain) || $plain === '') {
            return false;
        }

        if ($user instanceof User && $user->password === null && $user->legacy_password_md5 !== null) {
            if (! hash_equals(strtolower($user->legacy_password_md5), md5($plain))) {
                return false;
            }

            // The 'hashed' cast on password stores a bcrypt hash of $plain.
            $user->forceFill(['password' => $plain, 'legacy_password_md5' => null])->save();

            return true;
        }

        return parent::validateCredentials($user, $credentials);
    }
}

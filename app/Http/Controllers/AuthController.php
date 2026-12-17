<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Customer login and password reset.
 *
 * - Old logins with an MD5 hash are moved to bcrypt on their first login (App\Auth\LegacyPasswordUserProvider).
 * - Five wrong passwords per e-mail and IP address: one minute pause.
 * - "Forgot password" answers the same whether the address exists or not (no account fishing),
 *   and the reset link goes to the address on file. The old site mailed plain-text passwords.
 */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials['email'] = Str::lower(trim($credentials['email']));   // stored lower-case; Postgres compares case-sensitively
        $key = 'login:'.$credentials['email'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'These details do not match a login.']);
        }

        /** @var User $user */
        $user = Auth::user();
        if ($user->disabled_at !== null) {
            Auth::logout();

            throw ValidationException::withMessages(['email' => 'These details do not match a login.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('account'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Logging out from the login page ("log in with another account") goes back to it.
        return redirect()->route($request->input('then') === 'login' ? 'login' : 'home');
    }

    public function showForgot(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', Str::lower(trim((string) $request->input('email'))))->first();
        if ($user !== null && $user->disabled_at === null) {
            Password::sendResetLink(['email' => $user->email]);   // throttled by the broker (1 per minute)
        }

        return back()->with('status', 'If this address has a login, a link to choose a new password is on its way.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));   // also erases an old MD5 hash
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This link is no longer valid. Ask for a new one.']);
        }

        return redirect()->route('login')->with('status', 'Your password is set. You can log in now.');
    }
}

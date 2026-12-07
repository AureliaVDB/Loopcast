<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A login that is disabled (a staff member who left, an erased account) is logged out at its
 * next request, not only at its next login. In the old setup the ex-intern and freelancers
 * kept their access for years.
 */
class EnsureLoginEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->disabled_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'This login is disabled.');
        }

        return $next($request);
    }
}

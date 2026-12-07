<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protections on every web response. Deliberately light: a full script CSP would
 * break Livewire and Filament (they use inline scripts), so the policy only closes the
 * common holes:
 * - no other site can show these pages in a frame on their site (clickjacking on "Pay" or "Delete")
 * - forms can only post to this site, plugins are off, the <base> tag cannot be hijacked
 * - the browser does not guess file types, and full URLs (with tokens) are not sent to other sites
 * - camera, microphone and location are switched off
 * - over HTTPS: the browser remembers to use HTTPS only (HSTS)
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Content-Security-Policy', "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'");

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}

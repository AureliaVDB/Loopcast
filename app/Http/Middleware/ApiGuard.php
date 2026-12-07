<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * For every API call: a token of a disabled login is refused, links use the public address, and the call is logged
 * (which token, what, the answer); never the request body, which may hold personal data.
 */
class ApiGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->disabled_at !== null) {
            return response()->json(['message' => 'This login is disabled.'], 403);
        }

        // n8n calls Laravel at http://web (inside Docker); links in answers must be the public address.
        URL::forceRootUrl((string) config('app.url'));
        URL::forceScheme((string) parse_url((string) config('app.url'), PHP_URL_SCHEME));

        $response = $next($request);

        $token = $user instanceof User ? $user->currentAccessToken() : null;
        Log::info('API call', [
            'token' => $token instanceof PersonalAccessToken ? $token->name.'#'.$token->id : null,
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $response->getStatusCode(),
        ]);

        return $response;
    }
}

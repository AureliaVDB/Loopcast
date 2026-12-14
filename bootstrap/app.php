<?php

use App\Http\Middleware\EnsureLoginEnabled;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum token abilities: every API route names the ability it needs (routes/api.php).
        $middleware->alias(['abilities' => CheckAbilities::class, 'ability' => CheckForAnyAbility::class]);

        // One-click unsubscribe (RFC 8058): the mail client posts without a CSRF token.
        // Harmless: the 40-character token in the URL is the proof, and the only thing it can do is unsubscribe.
        // Stripe's webhook has no CSRF token either: its signature (STRIPE_WEBHOOK_SECRET) is the proof.
        $middleware->validateCsrfTokens(except: ['newsletter/unsubscribe/*', 'stripe/webhook']);

        $middleware->web(append: [
            SecurityHeaders::class,     // browser protections on every page
            EnsureLoginEnabled::class,  // a disabled login is logged out at its next click
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

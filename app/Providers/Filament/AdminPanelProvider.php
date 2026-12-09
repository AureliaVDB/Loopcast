<?php

namespace App\Providers\Filament;

use App\Http\Middleware\RequireTwoFactorForMoneyRoles;
use App\Http\Middleware\SecurityHeaders;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()   // reset mails go to Mailpit locally
            ->profile(isSimple: false)   // staff turn on two-factor login here
            // Two-factor login with an authenticator app, plus one-time recovery codes for a lost phone.
            // Required for admin and finance only (see RequireTwoFactorForMoneyRoles); optional for the rest.
            ->multiFactorAuthentication([
                AppAuthentication::make()->brandName('LoopCasts staff')->recoverable(),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireTwoFactorForMoneyRoles::class)
            ->brandName('LoopCasts staff')
            ->colors([
                'primary' => Color::Amber,
            ])
            // Every resource needs a policy method for every action; a missing one is an error,
            // never a silent "allowed". The rules per role are in App\Enums\Role::permissions().
            ->strictAuthorization()
            ->navigationGroups(['Support', 'Customers', 'Sales', 'Finance', 'Content', 'Marketing', 'Settings'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SecurityHeaders::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

<?php

namespace App\Providers;

use App\Auth\LegacyPasswordUserProvider;
use App\Demo\DemoTools;
use App\Events\OrderPaid;
use App\Jobs\DeliverOutboxEvents;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Services\Ai\AiClient;
use App\Services\Ai\ClaudeAiClient;
use App\Services\Ai\FakeAiClient;
use App\Services\Ai\LimitedAiClient;
use App\Services\Payments\FakePaymentGateway;
use App\Services\Payments\OrderAmount;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\StripeCheckout;
use App\Services\Payments\StripePaymentGateway;
use App\Services\Payments\StripeSdkCheckout;
use App\Services\Support\AiTicketClassifier;
use App\Services\Support\RuleClassifier;
use App\Services\Support\TicketClassifier;
use App\Services\Vat\CustomerVatCheck;
use App\Services\Vat\FakeVatNumberChecker;
use App\Services\Vat\VatNumberChecker;
use App\Services\Vat\ViesVatNumberChecker;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // VIES_DRIVER=fake (default, offline) or vies (the real EU service)
        $this->app->singleton(VatNumberChecker::class, fn (Application $app) => match (config('loopcast.vies_driver')) {
            'fake' => new FakeVatNumberChecker,
            'vies' => new ViesVatNumberChecker($app->make(Http::class), (string) config('loopcast.vies.url'), (int) config('loopcast.vies.timeout_seconds')),
            default => throw new InvalidArgumentException('VIES_DRIVER must be fake or vies.'),
        });

        // PAYMENT_DRIVER=fake (default, offline demo) or stripe (Stripe Checkout, test mode).
        $this->app->bind(StripeCheckout::class, fn (Application $app) => new StripeSdkCheckout(
            (string) config('services.stripe.secret'),
            (string) $app->environment(),
        ));
        $this->app->bind(PaymentGateway::class, fn (Application $app) => match (config('loopcast.payment_driver')) {
            'fake' => new FakePaymentGateway,
            'stripe' => new StripePaymentGateway($app->make(StripeCheckout::class), $app->make(OrderAmount::class)),
            default => throw new InvalidArgumentException('PAYMENT_DRIVER must be fake or stripe.'),
        });

        // AI_DRIVER=fake (default, tests, CI) or claude (the Anthropic API, needs ANTHROPIC_API_KEY).
        $this->app->singleton(AiClient::class, fn () => match (config('loopcast.ai_driver')) {
            'fake' => new FakeAiClient,
            'claude' => new LimitedAiClient(ClaudeAiClient::fromConfig(), (int) config('loopcast.ai.daily_limit')),
            default => throw new InvalidArgumentException('AI_DRIVER must be fake or claude.'),
        });

        // SUPPORT_CLASSIFIER=rules (default) or ai (falls back to the rules on any problem)
        $this->app->bind(TicketClassifier::class, fn (Application $app) => match (config('loopcast.support.classifier')) {
            'rules' => $app->make(RuleClassifier::class),
            'ai' => $app->make(AiTicketClassifier::class),
            default => throw new InvalidArgumentException('SUPPORT_CLASSIFIER must be rules or ai.'),
        });

        $this->app->bind(CustomerVatCheck::class, fn (Application $app) => new CustomerVatCheck(
            $app->make(VatNumberChecker::class),
            (int) config('loopcast.vies.recheck_after_days'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Demo and test tools (app/Demo): only on a local copy and in the tests, never on a real server.
        if ($this->app->runningInConsole() && DemoTools::allowedIn((string) $this->app->environment())) {
            $this->commands(DemoTools::COMMANDS);
        }

        // The app's own models find their policy by name (App\Models\X -> App\Policies\XPolicy);
        // the audit log model lives in the activitylog package, so it is registered here.
        Gate::policy(Activity::class, ActivityPolicy::class);

        // Logins with an old MD5 hash are moved to bcrypt on their first successful login.
        // Selected in config/auth.php (providers.users.driver = legacy-eloquent).
        Auth::provider('legacy-eloquent', fn (Application $app, array $config) => new LegacyPasswordUserProvider($app['hash'], $config['model']));

        // A new password through "Forgot password" replaces the old MD5 hash too.
        // It also logs out every session of that login: if someone else knew the old password,
        // they are out now (the old site never rotated passwords, not even after the 2023 laptop theft).
        Event::listen(PasswordReset::class, function (PasswordReset $event) {
            if (! $event->user instanceof User) {
                return;
            }
            if ($event->user->legacy_password_md5 !== null) {
                $event->user->forceFill(['legacy_password_md5' => null])->save();
            }
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $event->user->id)->delete();
            }
        });

        // A paid order: its outbox event (written in the payment's transaction) goes to n8n right
        // after the response, so the customer never waits for n8n. Missed sends: automation:deliver.
        Event::listen(OrderPaid::class, fn () => DeliverOutboxEvents::dispatchAfterResponse());

        // App\Listeners\RecordScheduledTask (found by Laravel's event discovery) remembers when each
        // scheduled job last ran, for Settings > Automation overview.

        // The API: 120 calls a minute per token (per IP address without one).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by(
            $request->user()?->currentAccessToken()?->getKey() ?? $request->ip()
        ));

        // Remember the last login (staff panel and, later, the customer side). Saved quietly:
        // a login is not a change worth an audit-log entry.
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}

<?php

use App\Services\Automation\AutomationTokens;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function tryToken(string $workflow, int $minutes = 60): string
{
    Artisan::call('automation:try-token', ['workflow' => $workflow, '--minutes' => $minutes]);

    return (string) collect(explode("\n", trim(Artisan::output())))->last();
}

it('makes a short-lived token with exactly one workflow\'s abilities, and keeps n8n\'s token working', function () {
    $n8n = app(AutomationTokens::class)->issue('kpi')->plainTextToken;
    $plain = tryToken('kpi', 30);

    $token = PersonalAccessToken::findToken($plain);
    expect($token->name)->toBe('try:kpi')
        ->and($token->abilities)->toBe(AutomationTokens::WORKFLOWS['kpi'])
        ->and($token->expires_at->between(now()->addMinutes(29), now()->addMinutes(31)))->toBeTrue()
        ->and(PersonalAccessToken::findToken($n8n))->not->toBeNull();

    $this->withToken($plain)->getJson('/api/reports/weekly')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($plain)->getJson('/api/health')->assertForbidden();   // monitoring's ability, not kpi's
});

it('replaces the earlier try-out token of that workflow, and --revoke ends them all', function () {
    $first = tryToken('support');
    tryToken('support');
    tryToken('kpi');
    expect(PersonalAccessToken::findToken($first))->toBeNull();

    $this->artisan('automation:try-token', ['--revoke' => true])->expectsOutputToContain('2 try-out token(s) ended')->assertSuccessful();
    expect(PersonalAccessToken::where('name', 'like', 'try:%')->count())->toBe(0);
});

it('refuses an unknown workflow, a silly lifetime and production', function () {
    $this->artisan('automation:try-token', ['workflow' => 'everything'])->assertFailed();
    $this->artisan('automation:try-token', ['workflow' => 'kpi', '--minutes' => 10000])->assertFailed();

    app()->detectEnvironment(fn () => 'production');
    $this->artisan('automation:try-token', ['workflow' => 'kpi'])->assertFailed();
});

it('keeps the Bruno collection free of secrets, and every request points at a real route', function () {
    $files = File::allFiles(base_path('bruno'));
    expect($files)->not->toBeEmpty();

    // Route parameters ({event}) and Bruno variables ({{eventId}}) both become "x", so the two can be compared.
    $paths = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => preg_replace('/\{\w+\}/', 'x', '/'.ltrim($route->uri(), '/')));

    foreach ($files as $file) {
        $text = $file->getContents();
        // No Sanctum token ("12|abc...") and no filled-in secret: tokens live in Bruno's secret variables only.
        expect($text)->not->toMatch('/\d+\|[A-Za-z0-9]{20,}/')->not->toMatch('/sk-ant-/');

        if (preg_match('/^\s*url:\s*\{\{baseUrl\}\}(\S+)/m', $text, $match) === 1) {
            $path = preg_replace(['/\?.*$/', '/\{\{\w+\}\}/'], ['', 'x'], $match[1]);
            expect($paths->contains($path))->toBeTrue("{$file->getRelativePathname()} calls {$match[1]}, which is not a route");
        }
    }

    $environment = File::get(base_path('bruno/environments/Local.bru'));
    expect($environment)->toContain('vars:secret');
});

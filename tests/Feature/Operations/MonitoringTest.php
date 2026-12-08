<?php

use App\Console\Commands\MonitorN8nCommand;
use App\Enums\AutomationEventStatus;
use App\Mail\MonitoringAlert;
use App\Models\AutomationEvent;
use App\Models\Order;
use App\Services\Access\VideoUrls;
use App\Services\Automation\AutomationTokens;
use App\Services\Monitoring\HealthCheck;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow('2026-12-08 10:00');
    Storage::fake('local');
    Storage::fake(VideoUrls::DISK);
    Storage::fake('backups');
    Storage::disk('backups')->put('loopcast-backup-2026-12-08-020000.zip', 'zip');
    HealthCheck::beat();
});

afterEach(function () {
    Carbon::setTestNow();
});

function healthToken(string $workflow = 'monitoring'): string
{
    return app(AutomationTokens::class)->issue($workflow)->plainTextToken;
}

it('answers ok when every part works, only with the monitoring token', function () {
    $this->getJson('/api/health')->assertUnauthorized();
    $this->withToken(healthToken('errors'))->getJson('/api/health')->assertForbidden();
    $this->app['auth']->forgetGuards();   // the test client would otherwise keep the first token's login

    $this->withToken(healthToken())->getJson('/api/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.status', 'ok')
        ->assertJsonPath('checks.storage.status', 'ok')
        ->assertJsonPath('checks.video storage.status', 'ok')
        ->assertJsonPath('checks.scheduler.status', 'ok')
        ->assertJsonPath('checks.backup.detail', 'newest backup 8 h old')
        ->assertJsonPath('checks.events to n8n.status', 'ok');

    Storage::disk('local')->assertDirectoryEmpty('health');   // the probe file is gone again
});

it('answers 503 when the scheduler stopped and the newest backup is too old', function () {
    Carbon::setTestNow('2026-12-09 06:00');   // 20 h after the last heartbeat, 28 h after the backup

    $this->withToken(healthToken())->getJson('/api/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'down')
        ->assertJsonPath('checks.scheduler.status', 'fail')
        ->assertJsonPath('checks.backup.detail', 'newest backup is 28 h old');
});

it('says "degraded" when events could not reach n8n, which is not down', function () {
    AutomationEvent::create([
        'uuid' => (string) Str::uuid(), 'type' => 'order.paid', 'status' => AutomationEventStatus::Failed,
        'subject_type' => Order::class, 'subject_id' => Order::factory()->create()->id,
    ]);

    $this->withToken(healthToken())->getJson('/api/health')
        ->assertOk()
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('checks.events to n8n.status', 'warn');
});

it('turns an exception into "fail" without passing on its text', function () {
    $broken = Mockery::mock(Filesystem::class);
    $broken->shouldReceive('exists')->andThrow(new RuntimeException('cannot reach secret-host:9000 with key AKIA123'));
    Storage::set(VideoUrls::DISK, $broken);

    $response = $this->withToken(healthToken())->getJson('/api/health')->assertStatus(503);

    expect($response->json('checks.video storage'))->toBe(['status' => 'fail', 'detail' => 'not reachable (details in the log)'])
        ->and($response->getContent())->not->toContain('secret-host')->not->toContain('AKIA');
});

it('prints the checks in the terminal and fails when a part is down', function () {
    $this->artisan('monitor:check')->expectsOutputToContain('Overall: ok')->assertSuccessful();

    Cache::forget(HealthCheck::HEARTBEAT_KEY);
    $this->artisan('monitor:check')->expectsOutputToContain('Overall: down')->assertFailed();
});

it('mails the admin once when n8n is down twice in a row, and once when it is back', function () {
    Mail::fake();
    Http::fakeSequence()->push('', 500)->push('', 500)->push('', 500)->push('ok', 200)->push('ok', 200);

    $this->artisan('monitor:n8n')->assertFailed();
    Mail::assertNothingSent();                                   // one failed check can be a blip

    $this->artisan('monitor:n8n')->assertFailed();
    $this->artisan('monitor:n8n')->assertFailed();
    Mail::assertSent(MonitoringAlert::class, 1);
    Mail::assertSent(MonitoringAlert::class, fn (MonitoringAlert $mail) => $mail->alertSubject === 'n8n is down' && $mail->hasTo('admin@loopcasts.test'));

    $this->artisan('monitor:n8n')->assertSuccessful();
    $this->artisan('monitor:n8n')->assertSuccessful();
    Mail::assertSent(MonitoringAlert::class, 2);
    Mail::assertSent(MonitoringAlert::class, fn (MonitoringAlert $mail) => $mail->alertSubject === 'n8n is back up');
    expect(Cache::get(MonitorN8nCommand::STATE_KEY)['failures'])->toBe(0);
});

it('has workflow 7 check every 5 minutes with its own token, report its failures and keep no run data', function () {
    $workflow = json_decode(File::get(base_path('n8n/workflows/07-uptime-monitoring.json')), true, flags: JSON_THROW_ON_ERROR);
    $nodes = collect($workflow['nodes'])->keyBy('name');

    expect($nodes['Every 5 minutes']['parameters']['rule']['interval'][0])->toBe(['field' => 'minutes', 'minutesInterval' => 5])
        ->and($nodes['Ask the platform']['parameters']['url'])->toBe('http://web/api/health')
        ->and($nodes['Ask the platform']['credentials']['httpHeaderAuth']['id'])->toBe('lcApiMonitor0001')
        ->and($nodes['Ask the platform']['onError'])->toBe('continueRegularOutput')
        ->and($workflow['settings']['errorWorkflow'])->toBe('lcWfErrorAlert01')
        ->and($workflow['settings']['saveDataSuccessExecution'])->toBe('none')
        ->and(File::get(base_path('.ddev/commands/host/n8n-setup')))->toContain($workflow['id']);
});

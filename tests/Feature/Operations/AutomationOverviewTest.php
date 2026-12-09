<?php

use App\Enums\AutomationRunStatus;
use App\Enums\Role;
use App\Filament\Pages\AutomationOverview as OverviewPage;
use App\Listeners\RecordScheduledTask;
use App\Models\AutomationRun;
use App\Models\User;
use App\Services\Automation\AutomationOverview;
use App\Services\Automation\AutomationTokens;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Cache::flush();
});

function workflowRow(string $name): array
{
    return collect(app(AutomationOverview::class)->workflows())->firstWhere('name', $name);
}

it('lists every workflow in n8n/workflows, with its trigger', function () {
    $rows = app(AutomationOverview::class)->workflows();

    expect($rows)->toHaveCount(count(File::glob(base_path('n8n/workflows/*.json'))))
        ->and(collect($rows)->pluck('name')->all())->toContain('3 · Support mail → ticket', '6 · Newsletter send')
        ->and(workflowRow('1 · Order paid → onboarding')['trigger'])->toBe('on an event from the platform')
        ->and(workflowRow('8 · Error alerts')['trigger'])->toBe('when another workflow fails');
});

it('is on time while the workflow calls with its token, and late when it stops', function () {
    $token = app(AutomationTokens::class)->issue('monitoring')->accessToken;

    expect(workflowRow('7 · Uptime monitoring')['state'])->toBe(AutomationOverview::LATE);   // never seen

    $token->forceFill(['last_used_at' => now()->subMinutes(4)])->save();
    expect(workflowRow('7 · Uptime monitoring'))->state->toBe(AutomationOverview::OK)->last_seen->not->toBeNull();

    $token->forceFill(['last_used_at' => now()->subMinutes(20)])->save();   // every 5 minutes, so 3 missed = late
    expect(workflowRow('7 · Uptime monitoring')['state'])->toBe(AutomationOverview::LATE);
});

it('gives a weekly workflow a week and two hours before it is late', function () {
    $token = app(AutomationTokens::class)->issue('kpi')->accessToken;

    $token->forceFill(['last_used_at' => now()->subDays(6)])->save();
    expect(workflowRow('9 · Weekly KPI report')['state'])->toBe(AutomationOverview::OK);

    $token->forceFill(['last_used_at' => now()->subDays(7)->subHours(3)])->save();
    expect(workflowRow('9 · Weekly KPI report')['state'])->toBe(AutomationOverview::LATE);
});

it('never calls the support workflow late: it only calls the platform when there is mail', function () {
    expect(workflowRow('3 · Support mail → ticket')['state'])->toBe(AutomationOverview::WAITING);
});

it('shows a workflow as failed after an error report, with the count of today', function () {
    app(AutomationTokens::class)->issue('bank')->accessToken->forceFill(['last_used_at' => now()])->save();
    AutomationRun::create(['workflow' => '5 · Bank statement import', 'status' => AutomationRunStatus::Error, 'node' => 'Import and match', 'message' => 'timeout']);

    expect(workflowRow('5 · Bank statement import'))
        ->state->toBe(AutomationOverview::FAILING)
        ->failures_today->toBe(1);

    AutomationRun::create(['workflow' => '5 · Bank statement import', 'status' => AutomationRunStatus::Success, 'message' => 'statement #1']);
    expect(workflowRow('5 · Bank statement import')['state'])->toBe(AutomationOverview::WAITING);   // event-driven: never "late"
});

it('remembers when each scheduled job last ran, and whether it worked', function () {
    $task = collect(app(Schedule::class)->events())->first(fn ($t) => RecordScheduledTask::name($t) === 'backup:run');
    $find = fn () => collect(app(AutomationOverview::class)->scheduledJobs())->firstWhere('name', 'backup:run');

    expect($find())->state->toBe(AutomationOverview::WAITING)->last->toBeNull();

    event(new ScheduledTaskFinished($task, 12.34));
    expect($find())->state->toBe(AutomationOverview::OK)->and($find()['last']['seconds'])->toBe(12.3);

    event(new ScheduledTaskFailed($task, new RuntimeException('disk full')));
    expect($find()['state'])->toBe(AutomationOverview::FAILING)
        ->and($find()['last']['error'])->toContain('disk full');
});

it('shows the page to admin and the developer only, and changes nothing', function () {
    $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    $users = User::count();

    $this->actingAs($admin)->get(OverviewPage::getUrl())->assertOk()
        ->assertSee('6 · Newsletter send')->assertSee('backup:run')->assertSee('privacy:prune');
    expect(User::count())->toBe($users);   // the n8n login is not created by looking

    $this->actingAs(User::factory()->withTwoFactor()->create()->assignRole(Role::Developer->value))->get(OverviewPage::getUrl())->assertOk();
    $this->actingAs(User::factory()->withTwoFactor()->create()->assignRole(Role::Marketing->value))->get(OverviewPage::getUrl())->assertForbidden();
});

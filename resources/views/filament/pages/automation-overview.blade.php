@php
    use App\Services\Automation\AutomationOverview as O;
    $badge = fn (string $state) => match ($state) {
        O::OK => ['ok', 'lc-ok'],
        O::LATE => ['late', 'lc-warn'],
        O::FAILING => ['failed', 'lc-bad'],
        default => ['waiting', 'lc-muted'],
    };
    $ago = fn ($at) => $at ? $at->diffForHumans(short: true) : 'never';
@endphp

<x-filament-panels::page>
    {{-- The panel has no Tailwind build of its own, so this page brings its few styles. --}}
    <style>
        .lc-auto { display: flex; flex-direction: column; gap: 1.5rem; font-size: .875rem; }
        .lc-auto table { width: 100%; border-collapse: collapse; }
        .lc-auto th { text-align: left; font-weight: 500; opacity: .6; padding: .5rem 1rem .5rem 0; white-space: nowrap; }
        .lc-auto td { padding: .5rem 1rem .5rem 0; border-top: 1px solid rgb(128 128 128 / .2); vertical-align: top; }
        .lc-auto .muted { opacity: .6; }
        .lc-auto .small { font-size: .75rem; }
        .lc-auto .pill { display: inline-block; padding: .1rem .5rem; border-radius: 999px; font-size: .75rem; font-weight: 600; white-space: nowrap; }
        .lc-ok { background: rgb(34 197 94 / .15); color: rgb(21 128 61); }
        .lc-warn { background: rgb(234 179 8 / .2); color: rgb(161 98 7); }
        .lc-bad { background: rgb(239 68 68 / .15); color: rgb(185 28 28); }
        .lc-muted { background: rgb(128 128 128 / .15); }
        .lc-auto .figures { display: flex; flex-wrap: wrap; gap: 2rem; }
        .lc-auto .figure { font-size: 1.25rem; font-weight: 600; }
        .lc-auto a { text-decoration: underline; }
    </style>

    <div class="lc-auto" wire:poll.30s>
        <x-filament::section>
            <div class="figures">
                <div><div class="figure">{{ collect($workflows)->where('state', O::OK)->count() }} / {{ count($workflows) }}</div><div class="muted">workflows on time</div></div>
                <div><div class="figure">{{ collect($workflows)->sum('failures_today') }}</div><div class="muted">failures today (<a href="{{ $runsUrl }}">runs</a>)</div></div>
                <div><div class="figure">{{ $outbox['pending'] }}</div><div class="muted">events waiting for n8n (<a href="{{ $eventsUrl }}">see</a>; sent within a minute)</div></div>
                <div><div class="figure">{{ $outbox['failed'] }}</div><div class="muted">events that gave up (<a href="{{ $eventsUrl }}">send again</a>)</div></div>
                <div><div class="figure">{{ $outbox['n8n_up'] ? 'up' : 'DOWN' }}</div><div class="muted">n8n (<a href="{{ $n8nUrl }}" target="_blank" rel="noopener">editor</a>)</div></div>
            </div>
            <p class="muted small" style="margin-top: .75rem;">Refreshes every 30 seconds. This page only reads what is recorded; it changes nothing.</p>
        </x-filament::section>

        <x-filament::section heading="n8n workflows" description="Last seen: the last call with the workflow's own API token. Late: no call for three times its normal gap (a daily one after 26 hours).">
            <div style="overflow-x: auto;">
                <table>
                    <thead><tr><th>Workflow</th><th>Runs</th><th>Last seen</th><th>Last report</th><th>Today</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($workflows as $w)
                            @php([$label, $class] = $badge($w['state']))
                            <tr>
                                <td style="font-weight: 500;">{{ $w['name'] }}</td>
                                <td class="muted">{{ $w['trigger'] }}</td>
                                <td title="{{ $w['last_seen']?->format('d/m/Y H:i:s') }}">{{ $ago($w['last_seen']) }}</td>
                                <td>
                                    @if ($w['last_run'])
                                        {{ $w['last_run']->status->value }}, {{ $ago($w['last_run']->created_at) }}
                                        <div class="muted small">{{ \Illuminate\Support\Str::limit((string) ($w['last_run']->node ? $w['last_run']->node.': ' : '').$w['last_run']->message, 90) }}</div>
                                    @else
                                        <span class="muted">no report{{ $w['state'] === O::OK ? ' (it reports failures only)' : '' }}</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $w['today'] ?? '–' }}
                                    @if ($w['failures_today'] > 0)
                                        <div class="small" style="color: rgb(185 28 28);">{{ $w['failures_today'] }} failed today</div>
                                    @endif
                                </td>
                                <td><span class="pill {{ $class }}">{{ $label }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="Scheduled jobs in the platform" description="Laravel's own scheduler: backups, clean-ups, the outbox, monitoring. Times are in UTC.">
            <div style="overflow-x: auto;">
                <table>
                    <thead><tr><th>Job</th><th>Schedule (cron)</th><th>Last run</th><th>Next run</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($jobs as $job)
                            @php([$label, $class] = $badge($job['state']))
                            <tr>
                                <td style="font-weight: 500;">{{ $job['name'] }}</td>
                                <td class="muted"><code>{{ $job['when'] }}</code></td>
                                <td>
                                    @if ($job['last'])
                                        {{ $ago(\Illuminate\Support\Carbon::parse($job['last']['at'])) }}
                                        @if ($job['last']['seconds'] !== null)<span class="muted small">· {{ $job['last']['seconds'] }} s</span>@endif
                                        @if ($job['last']['error'])<div class="small" style="color: rgb(185 28 28);">{{ $job['last']['error'] }}</div>@endif
                                    @else
                                        <span class="muted">not recorded yet</span>
                                    @endif
                                </td>
                                <td>{{ $job['next']->format('d/m H:i') }}</td>
                                <td><span class="pill {{ $class }}">{{ $label }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

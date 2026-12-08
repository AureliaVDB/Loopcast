@php($colour = fn (string $status) => match ($status) { 'ok' => 'rgb(22 163 74)', 'warn', 'degraded' => 'rgb(217 119 6)', default => 'rgb(220 38 38)' })

<x-filament-widgets::widget>
    <x-filament::section heading="System health" :description="'Overall: '.$health['status'].'. n8n workflow 7 runs the same checks every 5 minutes and mails the admin when this changes.'">
        <table style="width: 100%; font-size: .875rem; border-collapse: collapse;">
            @foreach ($health['checks'] as $name => $check)
                <tr>
                    <td style="padding: .4rem 1rem .4rem 0; border-top: 1px solid rgb(128 128 128 / .2); width: 12rem;">{{ ucfirst($name) }}</td>
                    <td style="padding: .4rem 1rem .4rem 0; border-top: 1px solid rgb(128 128 128 / .2); width: 4rem; font-weight: 600; color: {{ $colour($check['status']) }};">{{ $check['status'] }}</td>
                    <td style="padding: .4rem 0; border-top: 1px solid rgb(128 128 128 / .2); opacity: .75;">{{ $check['detail'] }}</td>
                </tr>
            @endforeach
        </table>
    </x-filament::section>
</x-filament-widgets::widget>

@php($eur = fn (int $cents) => \App\Support\Money::eur($cents))

<x-filament-panels::page>
    {{-- The panel has no Tailwind build of its own, so this page brings its few styles. --}}
    <style>
        .lc-rev table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .lc-rev th { text-align: left; font-weight: 500; opacity: .6; padding: .5rem 1rem .5rem 0; }
        .lc-rev td { padding: .5rem 1rem .5rem 0; border-top: 1px solid rgb(128 128 128 / .2); }
        .lc-rev .num { text-align: right; white-space: nowrap; }
        .lc-rev tr.total td { font-weight: 600; }
        .lc-rev .note { font-size: .75rem; opacity: .6; margin-top: .5rem; }
        .lc-rev .row { display: flex; flex-wrap: wrap; gap: 1.5rem; }
        .lc-rev .row > * { flex: 1 1 22rem; }
        .lc-rev .figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 1rem; font-size: .875rem; }
        .lc-rev .figure { font-size: 1.125rem; font-weight: 600; }
        .lc-rev .muted { opacity: .6; }
        .lc-rev ul { list-style: disc; padding-left: 1.25rem; font-size: .875rem; }
    </style>

    <div class="lc-rev" style="display: flex; flex-direction: column; gap: 1.5rem;">
        <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem;">
            <label style="font-size: .875rem; font-weight: 500;">
                Quarter
                <x-filament::input.wrapper style="margin-top: .25rem; width: 10rem;">
                    <x-filament::input.select wire:model.live="quarter">
                        @foreach ($quarters as $q)
                            <option value="{{ $q->label() }}">{{ $q->label() }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if ($unfinished)
                <p class="muted" style="font-size: .875rem;">This quarter is not finished yet: the figures can still change.</p>
            @endif
        </div>

        <x-filament::section heading="Per month" description="By invoice date, excl. VAT unless stated. Credit notes take their invoice back out. Old-register invoices included.">
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th class="num">Invoices</th>
                            <th class="num">Invoiced</th>
                            <th class="num">Credit notes</th>
                            <th class="num">Revenue</th>
                            <th class="num">VAT</th>
                            <th class="num">Incl. VAT</th>
                            <th class="num">Received</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($months as $label => $row)
                            <tr @class(['total' => $loop->last])>
                                <td>{{ $label }}</td>
                                <td class="num">{{ $row['invoices'] }}</td>
                                <td class="num">{{ $eur($row['invoiced']) }}</td>
                                <td class="num">{{ $eur($row['credited']) }}</td>
                                <td class="num">{{ $eur($row['net']) }}</td>
                                <td class="num">{{ $eur($row['vat']) }}</td>
                                <td class="num">{{ $eur($row['total']) }}</td>
                                <td class="num">{{ $eur($row['received']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="note">Received = payments booked that month and linked to an invoice. A suggested match counts once a person confirms it.</p>
        </x-filament::section>

        <div class="row">
            <x-filament::section heading="Per VAT rule" description="The split for the VAT return.">
                <table>
                    <thead>
                        <tr>
                            <th>VAT rule</th>
                            <th class="num">Documents</th>
                            <th class="num">Excl. VAT</th>
                            <th class="num">VAT</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($vatRules as $rule => $row)
                            <tr>
                                <td>{{ $rule }}</td>
                                <td class="num">{{ $row['invoices'] }}</td>
                                <td class="num">{{ $eur($row['net']) }}</td>
                                <td class="num">{{ $eur($row['vat']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>

            <x-filament::section heading="Today">
                <div class="figures">
                    <div>
                        <div class="muted">Outstanding</div>
                        <div class="figure">{{ $eur($outstanding['amount']) }}</div>
                        <div class="muted">{{ $outstanding['invoices'] }} invoices</div>
                    </div>
                    <div>
                        <div class="muted">Of which overdue</div>
                        <div class="figure" style="color: rgb(220 38 38);">{{ $eur($outstanding['overdue_amount']) }}</div>
                        <div class="muted">{{ $outstanding['overdue_invoices'] }} invoices</div>
                    </div>
                    <div>
                        <div class="muted">Recurring revenue per month</div>
                        <div class="figure">{{ $eur($recurring['per_month']) }}</div>
                        <div class="muted">{{ $recurring['subscriptions'] }} active subscriptions, excl. VAT (yearly price / 12)</div>
                    </div>
                </div>
            </x-filament::section>
        </div>

        <x-filament::section heading="Checks for the accountant">
            <ul>
                <li>Numbers used twice: {{ $checks['duplicates'] === [] ? 'none' : implode(', ', $checks['duplicates']) }}</li>
                <li>Numbers missing: {{ $checks['missing'] === [] ? 'none' : implode(', ', $checks['missing']) }}</li>
            </ul>
            <p class="note">The platform cannot skip or repeat a number; anything listed here comes from the old register.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

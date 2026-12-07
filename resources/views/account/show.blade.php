@php use App\Support\Money; use App\Enums\InvoiceStatus; use App\Enums\InvoiceType; @endphp
<x-layouts.site title="My account">
    <h1 class="text-2xl font-bold">My account</h1>
    <p class="mt-1 text-sm text-slate-600">{{ $user->email }}</p>

    <section class="mt-8">
        <h2 class="text-lg font-semibold">What I can watch</h2>
        @if ($subscriptions->isEmpty() && $purchases->isEmpty())
            <p class="mt-2 text-slate-600">No active plan. <a href="{{ route('pricing') }}" class="underline">See the plans</a>.</p>
        @else
            <ul class="mt-3 space-y-2">
                @foreach ($subscriptions as $subscription)
                    <li class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3">
                        <strong>{{ $subscription->product->name }}</strong>: every course
                        @if ($subscription->ends_on) · until {{ $subscription->ends_on->format('d/m/Y') }} @endif
                        @if ($subscription->customer_id !== $customer?->id) <span class="text-sm text-slate-600">(a seat from your team)</span> @endif
                        <a href="{{ route('courses.index') }}" class="ml-2 text-sm underline">Browse</a>
                    </li>
                @endforeach
                @foreach ($purchases as $purchase)
                    <li class="rounded-md border border-slate-200 px-4 py-3">
                        <a href="{{ route('courses.show', $purchase->course) }}" class="font-medium underline">{{ $purchase->course->title }}</a>: yours for life
                    </li>
                @endforeach
            </ul>
        @endif

        @php $ended = $history->filter(fn ($s) => ! $subscriptions->contains('id', $s->id)); @endphp
        @if ($ended->isNotEmpty())
            <details class="mt-3 text-sm text-slate-600">
                <summary class="cursor-pointer">Earlier plans</summary>
                <ul class="mt-2 list-disc pl-6">
                    @foreach ($ended as $old)
                        <li>{{ $old->product->name }}, {{ $old->starts_on->format('d/m/Y') }}{{ $old->ends_on ? ' – '.$old->ends_on->format('d/m/Y') : '' }} ({{ $old->status->getLabel() }})</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </section>

    @foreach ($teamLicences as $licence)
        <section class="mt-10">
            <livewire:team-seats :licence="$licence" :key="'seats-'.$licence->id" />
        </section>
    @endforeach

    <section class="mt-10">
        <h2 class="text-lg font-semibold">Invoices</h2>
        @if ($invoices->isEmpty())
            <p class="mt-2 text-slate-600">No invoices yet.</p>
        @else
            <table class="mt-3 w-full text-left text-sm">
                <thead class="border-b border-slate-300 text-slate-500">
                <tr><th class="py-2">Number</th><th>Date</th><th class="text-right">Total</th><th>Status</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                @foreach ($invoices as $invoice)
                    <tr>
                        <td class="py-2">{{ $invoice->number }}{{ $invoice->type === InvoiceType::CreditNote ? ' (credit note)' : '' }}</td>
                        <td>{{ $invoice->issued_on->format('d/m/Y') }}</td>
                        <td class="text-right">{{ Money::eur($invoice->total_cents) }}</td>
                        <td>{{ $invoice->status->getLabel() }}
                            @if ($invoice->status === InvoiceStatus::Open && $invoice->payment_reference)
                                <div class="text-xs text-slate-500">pay with {{ $invoice->payment_reference }}</div>
                            @endif
                        </td>
                        <td class="text-right">
                            @if ($invoice->is_legacy)
                                <span class="text-xs text-slate-500">copy via support</span>
                            @else
                                <a href="{{ route('account.invoice', $invoice) }}" class="underline">PDF</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="mt-10">
        <livewire:account-profile />
    </section>
</x-layouts.site>

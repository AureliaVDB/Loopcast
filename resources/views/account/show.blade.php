@php use App\Support\Money; use App\Enums\InvoiceStatus; use App\Enums\InvoiceType; @endphp
<x-layouts.site title="My account">
    <h1 class="text-2xl font-bold">My account</h1>
    <p class="mt-1 text-sm text-slate-600">{{ $user->email }}</p>

    @if ($continue->isNotEmpty())
        <section class="mt-8">
            <h2 class="text-lg font-semibold">Continue watching</h2>
            <ul class="mt-3 space-y-1">
                @foreach ($continue as $item)
                    <li><a href="{{ route('watch', [$item->video->course, $item->video->position]) }}" class="underline">{{ $item->video->title }}</a>
                        <span class="text-sm text-slate-500">at {{ gmdate($item->position_seconds >= 3600 ? 'G:i:s' : 'i:s', $item->position_seconds) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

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
                        @if ($subscription->customer_id === $customer?->id && $subscription->ends_on)
                            <div class="mt-1 text-sm text-slate-600">
                                @if ($subscription->grace_until && $subscription->ends_on->isPast())
                                    Your access continues until {{ $subscription->grace_until->format('d/m/Y') }} while we wait for the payment of the renewal invoice below.
                                @elseif ($subscription->renews)
                                    Renews automatically: you get the invoice {{ $subscription->product->type === \App\Enums\ProductType::Monthly ? 'at the start of the month' : '30 days before the end date' }}.
                                @else
                                    Renewal stopped: your access ends on {{ $subscription->ends_on->format('d/m/Y') }}.
                                @endif
                                <form method="POST" action="{{ route('account.renewal', $subscription) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="renews" value="{{ $subscription->renews ? 0 : 1 }}">
                                    <button type="submit" class="ml-1 underline"
                                        @if ($subscription->renews) onclick="return confirm('Stop the renewal? You keep access until the end date; an open renewal invoice is cancelled.')" @endif>
                                        {{ $subscription->renews ? 'Stop renewal' : 'Keep renewing' }}
                                    </button>
                                </form>
                            </div>
                        @endif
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
                            @if ($invoice->status === InvoiceStatus::Open && ! $invoice->is_legacy && $invoice->order_id)
                                <form method="POST" action="{{ route('account.invoice.pay', $invoice) }}">
                                    @csrf
                                    <button type="submit" class="mt-1 rounded bg-amber-500 px-2 py-0.5 text-xs font-semibold text-white">Pay online</button>
                                </form>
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

    <section class="mt-10">
        <h2 class="text-lg font-semibold">Newsletter</h2>
        <form method="POST" action="{{ route('account.newsletter') }}" class="mt-2 flex flex-wrap items-center gap-3 text-sm">
            @csrf
            <input type="hidden" name="wanted" value="{{ $newsletter ? '0' : '1' }}">
            <span class="text-slate-600">
                {{ $newsletter ? 'You get the weekly newsletter with the new videos.' : 'You do not get the newsletter. One mail a week with the new videos.' }}
            </span>
            <button class="rounded-md border border-slate-300 px-3 py-1.5">{{ $newsletter ? 'Stop the newsletter' : 'Send me the newsletter' }}</button>
        </form>
    </section>

    <section class="mt-10 border-t border-slate-200 pt-8">
        <h2 class="text-lg font-semibold">My data</h2>
        <p class="mt-2 text-sm text-slate-600">
            Download everything we keep about you (a JSON file): your login, details, orders, plans, invoices and viewing progress.
        </p>
        <a href="{{ route('account.export') }}" class="mt-3 inline-block rounded-md border border-slate-300 px-4 py-2 text-sm">Download my data</a>

        <h3 class="mt-8 font-semibold">Delete my account</h3>
        @if ($erasurePending)
            <p class="mt-2 text-sm text-slate-600">Your request to delete your account is being handled. We mail you when it is done.</p>
        @else
            <p class="mt-2 text-sm text-slate-600">
                We delete your login, details and viewing history, and you lose access to your courses.
                Invoices are kept for 7 years, because Belgian accounting law requires it.
                We handle the request within one month.
            </p>
            <form method="POST" action="{{ route('account.delete-request') }}" class="mt-3 max-w-md space-y-3">
                @csrf
                <label class="block text-sm">Your password, to confirm
                    <input type="password" name="password" required autocomplete="current-password" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                </label>
                @error('password') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                <label class="block text-sm">Why are you leaving? (optional)
                    <textarea name="reason" maxlength="1000" rows="2" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">{{ old('reason') }}</textarea>
                </label>
                <button class="rounded-md bg-red-700 px-4 py-2 text-sm text-white">Ask to delete my account</button>
            </form>
        @endif
    </section>
</x-layouts.site>

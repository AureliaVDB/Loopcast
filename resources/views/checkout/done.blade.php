<x-layouts.site title="Thank you">
    <div class="mx-auto max-w-lg text-center">
        @if ($order->paid_at === null)
            {{-- Back from Stripe before its webhook arrived: the order is paid by the webhook only. --}}
            @push('head')<meta http-equiv="refresh" content="3">@endpush
            <h1 class="text-2xl font-bold">Thank you, we are confirming your payment</h1>
            <p class="mt-3 text-slate-700">
                This takes a few seconds and this page refreshes by itself. You also get a mail at
                <strong>{{ $order->customer->email }}</strong> as soon as your access works.
            </p>
        @else
            <h1 class="text-2xl font-bold">Thank you, your access works now</h1>
            <p class="mt-3 text-slate-700">
                We sent a mail to <strong>{{ $order->customer->email }}</strong> with your invoice
                @if ($order->customer->user?->password === null)
                    and a link to choose your password
                @endif.
            </p>
        @endif
        <div class="mt-6 flex justify-center gap-3">
            @auth
                <a href="{{ route('account') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white">Go to my account</a>
            @else
                <a href="{{ route('login') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white">Log in</a>
            @endauth
            <a href="{{ route('courses.index') }}" class="rounded-md border border-slate-300 px-5 py-2.5 font-medium">Browse the courses</a>
        </div>
    </div>
</x-layouts.site>

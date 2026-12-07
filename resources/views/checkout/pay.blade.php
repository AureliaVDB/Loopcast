@php use App\Support\Money; @endphp
<x-layouts.site title="Payment">
    <div class="mx-auto max-w-md rounded-lg border-2 border-dashed border-amber-400 p-6">
        <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Demo payment: no money moves</p>
        <h1 class="mt-2 text-xl font-bold">Pay your order</h1>
        <p class="mt-2 text-slate-700">{{ $order->product->name }}{{ $order->course ? ': '.$order->course->title : '' }}</p>
        <p class="mt-1 text-sm text-slate-600">
            {{ Money::eur($order->price_excl_cents - $order->discount_cents) }} excl. VAT
            @if ($order->discount_code) (code {{ $order->discount_code }}) @endif
        </p>
        <p class="mt-1 text-xs text-slate-500">The VAT is settled on the invoice.</p>

        @error('payment') <p class="mt-3 text-sm text-red-700">{{ $message }}</p> @enderror

        <form method="post" action="{{ URL::temporarySignedRoute('checkout.pay.confirm', now()->addHour(), ['order' => $order]) }}" class="mt-5">
            @csrf
            <button class="w-full rounded-md bg-emerald-600 px-4 py-2.5 font-medium text-white hover:bg-emerald-700">Pay now (demo)</button>
        </form>
    </div>
</x-layouts.site>

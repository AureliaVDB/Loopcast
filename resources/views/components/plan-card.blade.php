@props(['product'])
@php
    $per = match ($product->type) {
        \App\Enums\ProductType::Monthly => 'per month',
        default => 'per year',
    };
    $featured = $product->type === \App\Enums\ProductType::Yearly;
@endphp
<div class="relative flex flex-col rounded-xl border bg-white p-6 shadow-sm {{ $featured ? 'border-indigo-500 ring-2 ring-indigo-500' : 'border-slate-200' }}">
    <h3 class="font-semibold text-slate-900">{{ $product->name }}</h3>
    <p class="mt-3"><span class="text-3xl font-bold text-slate-900">{{ \App\Support\Money::eur((int) $product->price_excl_cents) }}</span>
        <span class="text-sm text-slate-500">{{ $per }}, excl. VAT</span></p>
    <ul class="mt-5 flex-1 space-y-2 text-sm text-slate-600">
        <li class="flex gap-2"><span class="text-indigo-600" aria-hidden="true">✓</span> Every course, every new video</li>
        @if ($product->type === \App\Enums\ProductType::Team)
            <li class="flex gap-2"><span class="text-indigo-600" aria-hidden="true">✓</span> {{ $product->seats }} named seats, managed by you</li>
        @endif
        @if ($featured)
            <li class="flex gap-2"><span class="text-indigo-600" aria-hidden="true">✓</span> Most popular: two months free</li>
        @endif
    </ul>
    <a href="{{ route('checkout', $product) }}" class="mt-6 rounded-md px-4 py-2 text-center text-sm font-medium {{ $featured ? 'bg-indigo-600 text-white hover:bg-indigo-700' : 'border border-indigo-200 text-indigo-700 hover:bg-indigo-50' }}">Choose</a>
</div>

@props(['product'])
@php
    $per = match ($product->type) {
        \App\Enums\ProductType::Monthly => 'per month',
        default => 'per year',
    };
@endphp
<div class="flex flex-col rounded-lg border border-slate-200 p-6 {{ $product->type === \App\Enums\ProductType::Yearly ? 'ring-2 ring-indigo-500' : '' }}">
    <h3 class="font-semibold">{{ $product->name }}</h3>
    <p class="mt-3"><span class="text-3xl font-bold">{{ \App\Support\Money::eur((int) $product->price_excl_cents) }}</span>
        <span class="text-sm text-slate-500">{{ $per }}, excl. VAT</span></p>
    <ul class="mt-4 flex-1 space-y-1 text-sm text-slate-600">
        <li>Every course, every new video</li>
        @if ($product->type === \App\Enums\ProductType::Team)
            <li>{{ $product->seats }} named seats, managed by you</li>
        @endif
        @if ($product->type === \App\Enums\ProductType::Yearly)
            <li>Most popular: two months free</li>
        @endif
    </ul>
    <a href="{{ route('checkout', $product) }}" class="mt-6 rounded-md bg-indigo-600 px-4 py-2 text-center text-sm font-medium text-white hover:bg-indigo-700">Choose</a>
</div>

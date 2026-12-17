@php use App\Support\Money; use App\Services\Vat\VatCheckResult; @endphp
<div class="grid gap-10 lg:grid-cols-3">
    <form wire:submit="submit" class="space-y-6 lg:col-span-2" novalidate>
        <h1 class="text-2xl font-bold">{{ $product->name }}{{ $course ? ': '.$course->title : '' }}</h1>

        @if ($error)
            <div class="rounded-md bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                {{ $error }}
                @if ($accountExists)
                    <a href="{{ route('login') }}" class="font-medium underline">Log in</a>
                    · <a href="{{ route('password.request') }}" class="underline">Forgot password</a>
                @endif
            </div>
        @endif

        <fieldset class="space-y-4">
            <legend class="font-semibold">Your login</legend>
            @if ($loggedIn)
                <p class="rounded-md bg-slate-100 px-3 py-2 text-sm">You are buying as <strong>{{ auth()->user()->name }}</strong>.
                    Not you? <a href="{{ route('login') }}" class="underline">Switch account</a></p>
            @endif
            <div>
                <label for="email" class="block text-sm font-medium">E-mail address</label>
                <input id="email" type="email" wire:model="email" autocomplete="email" @disabled($loggedIn) class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 disabled:bg-slate-100">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                @unless ($loggedIn)
                    <p class="mt-1 text-xs text-slate-500">After payment you get a mail to choose your password. Already a customer? <a href="{{ route('login') }}" class="underline">Log in first</a>.</p>
                @endunless
            </div>
            <div>
                <label for="name" class="block text-sm font-medium">Name</label>
                <input id="name" type="text" wire:model="name" autocomplete="name" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        </fieldset>

        <fieldset class="space-y-4">
            <legend class="font-semibold">Invoice details</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="company" class="block text-sm font-medium">Company <span class="font-normal text-slate-500">(optional)</span></label>
                    <input id="company" type="text" wire:model="company" autocomplete="organization" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                    @error('company') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="vat_number" class="block text-sm font-medium">VAT number <span class="font-normal text-slate-500">(companies)</span></label>
                    <input id="vat_number" type="text" wire:model.blur="vat_number" placeholder="NL123456789B01" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                    @if ($vatStatus === VatCheckResult::Valid)
                        <p class="mt-1 text-sm text-emerald-700">Valid (EU VIES): no Belgian VAT, reverse charged.</p>
                    @elseif ($vatStatus === VatCheckResult::Invalid)
                        <p class="mt-1 text-sm text-amber-700">Not found in the EU VIES register: 21% VAT applies. Check for a typo.</p>
                    @elseif ($vatStatus === VatCheckResult::Unavailable)
                        <p class="mt-1 text-sm text-amber-700">The EU VIES register does not answer right now: 21% VAT applies, it is checked again when the invoice is made.</p>
                    @endif
                </div>
            </div>
            <div>
                <label for="street" class="block text-sm font-medium">Street and number</label>
                <input id="street" type="text" wire:model="street" autocomplete="street-address" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                @error('street') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="postal_code" class="block text-sm font-medium">Postal code</label>
                    <input id="postal_code" type="text" wire:model="postal_code" autocomplete="postal-code" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                    @error('postal_code') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="city" class="block text-sm font-medium">City</label>
                    <input id="city" type="text" wire:model="city" autocomplete="address-level2" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                    @error('city') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="country_code" class="block text-sm font-medium">Country</label>
                    <select id="country_code" wire:model.live="country_code" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                        @foreach ($countries as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label for="po_number" class="block text-sm font-medium">PO number on the invoice <span class="font-normal text-slate-500">(optional)</span></label>
                <input id="po_number" type="text" wire:model="po_number" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
            </div>
        </fieldset>

        <div>
            <label for="discount_code" class="block text-sm font-medium">Discount code <span class="font-normal text-slate-500">(optional)</span></label>
            <input id="discount_code" type="text" wire:model.blur="discount_code" class="mt-1 w-48 rounded-md border border-slate-300 px-3 py-2 uppercase">
            @if ($codeError)
                <p class="mt-1 text-sm text-red-700">{{ $codeError }}</p>
            @elseif ($discount)
                <p class="mt-1 text-sm text-emerald-700">{{ $discount->percent_off }}% off applied.</p>
            @endif
        </div>

        <button type="submit" class="rounded-md bg-indigo-600 px-6 py-2.5 font-medium text-white hover:bg-indigo-700" wire:loading.attr="disabled">
            Continue to payment
        </button>
    </form>

    <aside class="h-fit rounded-lg border border-slate-200 p-5" aria-live="polite">
        <h2 class="font-semibold">Summary</h2>
        <dl class="mt-3 space-y-1.5 text-sm">
            <div class="flex justify-between"><dt>{{ $product->name }}</dt><dd>{{ Money::eur($price) }}</dd></div>
            @if ($discountCents > 0)
                <div class="flex justify-between text-emerald-700"><dt>Discount {{ $discount?->code }}</dt><dd>{{ Money::eur(-$discountCents) }}</dd></div>
            @endif
            <div class="flex justify-between"><dt>VAT {{ rtrim(rtrim($decision->rate(), '0'), '.') }}%</dt><dd>{{ Money::eur($vatCents) }}</dd></div>
            <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-semibold"><dt>Total</dt><dd>{{ Money::eur($total) }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-slate-500">{{ ucfirst($decision->reason) }}.</p>
        @if ($isMonthly)
            <p class="mt-2 text-xs text-slate-500">This pays the first month. Each next month is invoiced separately.</p>
        @endif
    </aside>
</div>

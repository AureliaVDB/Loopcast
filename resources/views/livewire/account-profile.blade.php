<div>
    <h2 class="text-lg font-semibold">Invoice details</h2>
    <p class="mt-1 text-sm text-slate-600">Used for your next invoices. Invoices already made keep the details they had.</p>

    <form wire:submit="save" class="mt-4 grid max-w-2xl gap-4 sm:grid-cols-2">
        @foreach ([
            'name' => ['Name', 'name'], 'company' => ['Company', 'organization'], 'vat_number' => ['VAT number', 'off'],
            'po_number' => ['PO number on invoices', 'off'], 'street' => ['Street and number', 'street-address'],
            'postal_code' => ['Postal code', 'postal-code'], 'city' => ['City', 'address-level2'], 'country_code' => ['Country code (BE, NL, …)', 'country'],
        ] as $field => [$label, $autocomplete])
            <div>
                <label for="profile-{{ $field }}" class="block text-sm font-medium">{{ $label }}</label>
                <input id="profile-{{ $field }}" type="text" wire:model="{{ $field }}" autocomplete="{{ $autocomplete }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                @error($field) <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        @endforeach
        <div class="sm:col-span-2 flex items-center gap-4">
            <button class="rounded-md bg-slate-800 px-4 py-2 text-white">Save</button>
            @if ($saved) <span class="text-sm text-emerald-700" role="status">Saved.</span> @endif
        </div>
    </form>
</div>

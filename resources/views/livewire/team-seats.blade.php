<div>
    <h2 class="text-lg font-semibold">Team seats: {{ $seats->count() }} of {{ $licence->seats }} in use</h2>
    <p class="mt-1 text-sm text-slate-600">Each seat is one person with their own login. A removed seat is free again right away.</p>

    @if ($message)
        <p class="mt-3 rounded-md bg-slate-100 px-3 py-2 text-sm" role="status">{{ $message }}</p>
    @endif

    <ul class="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-200">
        @forelse ($seats as $seat)
            <li class="flex items-center gap-3 px-4 py-2.5 text-sm">
                <span class="flex-1">{{ $seat->name ? $seat->name.' · ' : '' }}{{ $seat->email }}</span>
                <button wire:click="remove({{ $seat->id }})" wire:confirm="Remove the seat of {{ $seat->email }}?" class="text-red-700 hover:underline">Remove</button>
            </li>
        @empty
            <li class="px-4 py-2.5 text-sm text-slate-500">No seats assigned yet.</li>
        @endforelse
    </ul>

    @if ($seats->count() < $licence->seats)
        <form wire:submit="add" class="mt-3 flex flex-wrap items-end gap-3">
            <div>
                <label for="seat-email-{{ $licence->id }}" class="block text-sm font-medium">E-mail</label>
                <input id="seat-email-{{ $licence->id }}" type="email" wire:model="email" class="mt-1 rounded-md border border-slate-300 px-3 py-1.5">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="seat-name-{{ $licence->id }}" class="block text-sm font-medium">Name <span class="font-normal text-slate-500">(optional)</span></label>
                <input id="seat-name-{{ $licence->id }}" type="text" wire:model="name" class="mt-1 rounded-md border border-slate-300 px-3 py-1.5">
            </div>
            <button class="rounded-md bg-slate-800 px-4 py-1.5 text-white">Add seat</button>
        </form>
    @endif
</div>

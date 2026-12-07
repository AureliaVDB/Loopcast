<x-layouts.site title="Choose a new password">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-bold">Choose a new password</h1>
        <p class="mt-2 text-sm text-slate-600">Enter the e-mail address of your login. We mail you a link to choose a new password.</p>
        <form method="post" action="{{ route('password.email') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-sm font-medium">E-mail address</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <button class="w-full rounded-md bg-indigo-600 px-4 py-2.5 font-medium text-white hover:bg-indigo-700">Send the link</button>
        </form>
    </div>
</x-layouts.site>

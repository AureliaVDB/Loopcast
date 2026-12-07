<x-layouts.site title="Log in">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-bold">Log in</h1>
        <form method="post" action="{{ route('login.attempt') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-sm font-medium">E-mail address</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password" class="block text-sm font-medium">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>
            <button class="w-full rounded-md bg-indigo-600 px-4 py-2.5 font-medium text-white hover:bg-indigo-700">Log in</button>
        </form>
        <p class="mt-4 text-sm"><a href="{{ route('password.request') }}" class="underline">Forgot your password, or never chose one?</a></p>
    </div>
</x-layouts.site>

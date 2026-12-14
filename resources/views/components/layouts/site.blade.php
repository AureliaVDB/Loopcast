@props(['title' => null])
<!DOCTYPE html>
<html lang="en" class="h-full bg-white">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}LoopCasts</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="flex min-h-full flex-col text-slate-800 antialiased">
<header class="border-b border-slate-200">
    <nav class="mx-auto flex max-w-6xl items-center gap-6 px-4 py-4">
        <a href="{{ route('home') }}" class="text-lg font-semibold text-indigo-700">LoopCasts</a>
        <a href="{{ route('courses.index') }}" class="text-sm hover:text-indigo-700">Courses</a>
        <a href="{{ route('pricing') }}" class="text-sm hover:text-indigo-700">Pricing</a>
        <form action="{{ route('search') }}" method="get" class="ml-auto hidden sm:block" role="search">
            <label for="site-search" class="sr-only">Search the courses</label>
            <input id="site-search" name="q" type="search" value="{{ request('q') }}" placeholder="Which video explains…"
                   class="w-64 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
        </form>
        @auth
            <a href="{{ route('ask') }}" class="text-sm font-medium hover:text-indigo-700">Ask</a>
            <a href="{{ route('account') }}" class="text-sm font-medium hover:text-indigo-700">My account</a>
            <form action="{{ route('logout') }}" method="post">
                @csrf
                <button class="text-sm text-slate-500 hover:text-slate-800">Log out</button>
            </form>
        @else
            <a href="{{ route('login') }}" class="text-sm font-medium hover:text-indigo-700">Log in</a>
        @endauth
    </nav>
</header>

<main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
    @if (session('status'))
        <div class="mb-6 rounded-md bg-indigo-50 px-4 py-3 text-sm text-indigo-900" role="status">{{ session('status') }}</div>
    @endif
    {{ $slot }}
</main>

<footer class="border-t border-slate-200 py-6 text-center text-xs text-slate-500">
    <form action="{{ route('newsletter.signup') }}" method="post" class="mx-auto mb-4 flex max-w-xl flex-wrap items-end justify-center gap-2">
        @csrf
        <span class="w-full text-sm text-slate-700">The newsletter: one mail a week with the new videos.</span>
        <label class="sr-only" for="nl-first-name">First name</label>
        <input id="nl-first-name" name="first_name" type="text" maxlength="100" placeholder="First name (optional)" class="w-40 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
        <label class="sr-only" for="nl-email">E-mail address</label>
        <input id="nl-email" name="email" type="email" required maxlength="255" placeholder="you@example.org" class="w-56 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
        <button class="rounded-md bg-indigo-700 px-3 py-1.5 text-sm text-white">Sign up</button>
        @error('email') <span class="w-full text-red-700">{{ $message }}</span> @enderror
    </form>
    LoopCasts BV · Fietsstraat 12 bus 2, 9000 Gent · VAT BE 0712.345.678
</footer>
</body>
</html>

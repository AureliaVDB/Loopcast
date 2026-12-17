@props(['title' => null])
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}LoopCasts</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="flex min-h-full flex-col text-slate-800 antialiased">
<header class="sticky top-0 z-10 border-b border-slate-200 bg-white/90 backdrop-blur">
    <nav class="mx-auto flex max-w-6xl items-center gap-2 px-4 py-3">
        <a href="{{ route('home') }}" class="mr-4 flex items-center gap-2 text-lg font-semibold text-slate-900">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white" aria-hidden="true">L</span>
            LoopCasts
        </a>
        <a href="{{ route('courses.index') }}" class="rounded-md px-3 py-1.5 text-sm hover:bg-slate-100 hover:text-indigo-700 {{ request()->routeIs('courses.*') ? 'text-indigo-700 font-medium' : '' }}">Courses</a>
        <a href="{{ route('pricing') }}" class="rounded-md px-3 py-1.5 text-sm hover:bg-slate-100 hover:text-indigo-700 {{ request()->routeIs('pricing') ? 'text-indigo-700 font-medium' : '' }}">Pricing</a>
        <form action="{{ route('search') }}" method="get" class="ml-auto hidden sm:block" role="search">
            <label for="site-search" class="sr-only">Search the courses</label>
            <input id="site-search" name="q" type="search" value="{{ request('q') }}" placeholder="Which video explains…"
                   class="w-64 rounded-full border border-slate-300 px-4 py-1.5 text-sm">
        </form>
        @auth
            <a href="{{ route('ask') }}" class="rounded-md px-3 py-1.5 text-sm font-medium hover:bg-slate-100 hover:text-indigo-700 {{ request()->routeIs('ask') ? 'text-indigo-700' : '' }}">Ask</a>
            <a href="{{ route('account') }}" class="rounded-md px-3 py-1.5 text-sm font-medium hover:bg-slate-100 hover:text-indigo-700 {{ request()->routeIs('account') ? 'text-indigo-700' : '' }}">My account</a>
            <span class="hidden text-sm text-slate-500 md:inline" title="Logged in as {{ auth()->user()->email }}">{{ auth()->user()->name }}</span>
            <form action="{{ route('logout') }}" method="post">
                @csrf
                <button class="rounded-md px-3 py-1.5 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-800">Log out</button>
            </form>
        @else
            <a href="{{ route('login') }}" class="ml-2 rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Log in</a>
        @endauth
    </nav>
</header>

<main class="mx-auto w-full max-w-6xl flex-1 px-4 py-10">
    @if (session('status'))
        <div class="mb-6 rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-3 text-sm text-indigo-900" role="status">{{ session('status') }}</div>
    @endif
    {{ $slot }}
</main>

<footer class="border-t border-slate-200 bg-white">
    <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8 md:flex-row md:items-end md:justify-between">
        <form action="{{ route('newsletter.signup') }}" method="post" class="flex max-w-xl flex-wrap items-end gap-2">
            @csrf
            <span class="w-full text-sm font-medium text-slate-700">The newsletter: one mail a week with the new videos.</span>
            <label class="sr-only" for="nl-first-name">First name</label>
            <input id="nl-first-name" name="first_name" type="text" maxlength="100" placeholder="First name (optional)" class="w-40 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
            <label class="sr-only" for="nl-email">E-mail address</label>
            <input id="nl-email" name="email" type="email" required maxlength="255" placeholder="you@example.org" class="w-56 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
            <button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Sign up</button>
            @error('email') <span class="w-full text-xs text-red-700">{{ $message }}</span> @enderror
        </form>
        <p class="text-xs text-slate-500">LoopCasts BV · Fietsstraat 12 bus 2, 9000 Gent · VAT BE 0712.345.678</p>
    </div>
</footer>
</body>
</html>

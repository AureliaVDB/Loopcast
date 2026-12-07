@php use App\Support\Duration; @endphp
<x-layouts.site title="Search">
    <h1 class="text-2xl font-bold">Search</h1>
    <form method="get" action="{{ route('search') }}" class="mt-4 flex gap-2" role="search">
        <label for="search-q" class="sr-only">Search</label>
        <input id="search-q" name="q" type="search" value="{{ $q }}" placeholder="e.g. webhook retry" class="w-full max-w-md rounded-md border border-slate-300 px-3 py-2">
        <button class="rounded-md bg-slate-800 px-4 py-2 text-white">Search</button>
    </form>

    @if ($q !== '')
        @if ($courses->isEmpty() && $videos->isEmpty())
            <p class="mt-8 text-slate-600">Nothing found for "{{ $q }}". Try fewer or other words.</p>
        @endif

        @if ($courses->isNotEmpty())
            <h2 class="mt-8 font-semibold">Courses</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($courses as $course)
                    <x-course-card :course="$course" />
                @endforeach
            </div>
        @endif

        @if ($videos->isNotEmpty())
            <h2 class="mt-8 font-semibold">Videos</h2>
            <ul class="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-200">
                @foreach ($videos as $video)
                    <li class="flex items-center gap-3 px-4 py-2.5">
                        <a href="{{ route('watch', [$video->course, $video->position]) }}" class="flex-1 hover:text-indigo-700">{{ $video->title }}</a>
                        <a href="{{ route('courses.show', $video->course) }}" class="text-sm text-slate-500 hover:underline">{{ $video->course->title }}</a>
                        <span class="text-sm text-slate-500">{{ Duration::clock($video->duration_seconds) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</x-layouts.site>

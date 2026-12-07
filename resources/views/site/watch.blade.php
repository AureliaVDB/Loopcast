@php use App\Support\Duration; @endphp
<x-layouts.site :title="$video->title">
    <a href="{{ route('courses.show', $course) }}" class="text-sm text-slate-500 hover:underline">&larr; {{ $course->title }}</a>
    <h1 class="mt-2 text-2xl font-bold">{{ $video->position }}. {{ $video->title }}</h1>

    <div class="mt-4 grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($src)
                <video controls preload="metadata" controlslist="nodownload" class="aspect-video w-full rounded-lg bg-black" src="{{ $src }}">
                    Your browser cannot play this video.
                </video>
                <p class="mt-2 text-xs text-slate-500">Video does not start? A company firewall or ad blocker may block it: try another network or pause the blocker for this site.</p>
            @else
                <div class="flex aspect-video w-full items-center justify-center rounded-lg bg-slate-100 p-6 text-center text-slate-600">
                    This video is still being moved from the old video host. It will appear here soon.
                </div>
            @endif

            <div class="mt-4 flex justify-between">
                @if ($previous)
                    <a href="{{ route('watch', [$course, $previous->position]) }}" class="text-sm hover:underline">&larr; {{ $previous->title }}</a>
                @else <span></span> @endif
                @if ($next)
                    <a href="{{ route('watch', [$course, $next->position]) }}" class="text-sm hover:underline">{{ $next->title }} &rarr;</a>
                @endif
            </div>
        </div>

        <ol class="max-h-[32rem] divide-y divide-slate-200 overflow-y-auto rounded-lg border border-slate-200 text-sm">
            @foreach ($videos as $item)
                <li class="flex gap-2 px-3 py-2 {{ $item->is($video) ? 'bg-indigo-50 font-medium' : '' }}">
                    <a href="{{ route('watch', [$course, $item->position]) }}" class="flex-1 hover:text-indigo-700">{{ $item->position }}. {{ $item->title }}</a>
                    <span class="text-slate-500">{{ Duration::clock($item->duration_seconds) }}</span>
                </li>
            @endforeach
        </ol>
    </div>
</x-layouts.site>

@php use App\Support\Duration; @endphp
<x-layouts.site :title="$video->title">
    <a href="{{ route('courses.show', $course) }}" class="text-sm text-slate-500 hover:underline">&larr; {{ $course->title }}</a>
    <h1 class="mt-2 text-2xl font-bold">{{ $video->position }}. {{ $video->title }}</h1>

    <div class="mt-4 grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($src)
                <video id="player" controls preload="metadata" controlslist="nodownload" class="aspect-video w-full rounded-lg bg-black" src="{{ $src }}"
                       data-video-id="{{ $video->id }}" data-start-at="{{ $startAt }}" data-progress-url="{{ route('progress.store') }}">
                    Your browser cannot play this video.
                </video>
                @if ($startAt > 0)
                    <p class="mt-2 text-xs text-slate-500">Continuing where you stopped ({{ Duration::clock($startAt) }}).</p>
                @endif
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

            @if ($video->description || $video->chapters || $video->tools_shown)
                <section class="mt-6 space-y-4 rounded-lg border border-slate-200 p-4">
                    @if ($video->description)
                        <p class="text-slate-700">{{ $video->description }}</p>
                    @endif
                    @if ($video->chapters)
                        <div>
                            <h2 class="text-sm font-semibold">In this lesson</h2>
                            <ol class="mt-1 list-decimal space-y-0.5 pl-5 text-sm text-slate-700">
                                @foreach ($video->chapters as $chapter)
                                    <li>{{ $chapter }}</li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                    @if ($video->tools_shown)
                        <p class="text-xs text-slate-500">Tools shown: {{ $video->tools_shown }}</p>
                    @endif
                </section>
            @endif
        </div>

        <ol class="max-h-[32rem] divide-y divide-slate-200 overflow-y-auto rounded-lg border border-slate-200 text-sm">
            @foreach ($videos as $item)
                <li class="flex gap-2 px-3 py-2 {{ $item->is($video) ? 'bg-indigo-50 font-medium' : '' }}">
                    <a href="{{ route('watch', [$course, $item->position]) }}" class="flex-1 hover:text-indigo-700">{{ $item->position }}. {{ $item->title }}</a>
                    @if ($progress->get($item->id)?->completed_at) <span class="text-emerald-700" title="Watched">✓</span> @endif
                    <span class="text-slate-500">{{ Duration::clock($item->duration_seconds) }}</span>
                </li>
            @endforeach
        </ol>
    </div>

    @if ($src)
        <script>
            // Remembers where you are: every 15 seconds while playing, on pause and at the end.
            (() => {
                const player = document.getElementById('player');
                const token = document.querySelector('meta[name="csrf-token"]').content;
                let lastSent = -1;
                const send = (ended = false) => {
                    const position = Math.floor(player.currentTime);
                    if (!ended && position === lastSent) return;
                    lastSent = position;
                    fetch(player.dataset.progressUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                        body: JSON.stringify({ video_id: Number(player.dataset.videoId), position, ended }),
                        keepalive: true,
                    }).catch(() => {});
                };
                player.addEventListener('loadedmetadata', () => {
                    const startAt = Number(player.dataset.startAt);
                    if (startAt > 0 && startAt < player.duration - 5) player.currentTime = startAt;
                });
                setInterval(() => { if (!player.paused) send(); }, 15000);
                player.addEventListener('pause', () => send());
                player.addEventListener('ended', () => send(true));
            })();
        </script>
    @endif
</x-layouts.site>

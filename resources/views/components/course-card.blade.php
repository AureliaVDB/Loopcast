@props(['course'])
<a href="{{ route('courses.show', $course) }}" class="block rounded-lg border border-slate-200 p-5 hover:border-indigo-400 hover:shadow-sm">
    <div class="text-xs uppercase tracking-wide text-slate-500">{{ $course->level?->getLabel() ?? 'All levels' }}</div>
    <h3 class="mt-1 font-semibold">{{ $course->title }}</h3>
    <p class="mt-2 text-sm text-slate-600">
        {{ $course->videos_count }} videos
        @if ($course->videos_sum_duration_seconds)
            · {{ \App\Support\Duration::human((int) $course->videos_sum_duration_seconds) }}
        @endif
    </p>
</a>

@props(['course'])
<a href="{{ route('courses.show', $course) }}" class="group flex flex-col rounded-xl transition border border-slate-200 bg-white p-5 shadow-sm hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md">
    <span class="w-fit rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">{{ $course->level?->getLabel() ?? 'All levels' }}</span>
    <h3 class="mt-3 font-semibold text-slate-900 group-hover:text-indigo-700">{{ $course->title }}</h3>
    <p class="mt-auto pt-3 text-sm text-slate-500">
        {{ $course->videos_count }} videos
        @if ($course->videos_sum_duration_seconds)
            · {{ \App\Support\Duration::human((int) $course->videos_sum_duration_seconds) }}
        @endif
    </p>
</a>

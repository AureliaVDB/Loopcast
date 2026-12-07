@php use App\Support\Duration; use App\Support\Money; @endphp
<x-layouts.site :title="$course->title">
    <div class="grid gap-10 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="text-sm uppercase tracking-wide text-slate-500">{{ $course->level?->getLabel() ?? 'All levels' }}</div>
            <h1 class="mt-1 text-3xl font-bold">{{ $course->title }}</h1>
            @if ($course->status !== \App\Enums\CourseStatus::Published)
                <p class="mt-2 inline-block rounded bg-amber-100 px-2 py-1 text-xs text-amber-900">{{ $course->status->getLabel() }}: only staff can see this page</p>
            @endif
            @if ($course->description)
                <p class="mt-4 whitespace-pre-line text-slate-700">{{ $course->description }}</p>
            @endif

            <h2 class="mt-8 text-lg font-semibold">{{ $videos->count() }} videos · {{ Duration::human((int) $videos->sum('duration_seconds')) }}
                @if ($canWatch && $completed->isNotEmpty())
                    <span class="ml-2 text-sm font-normal text-emerald-700">{{ $completed->count() }} of {{ $videos->count() }} watched</span>
                @endif
            </h2>
            <ol class="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-200">
                @foreach ($videos as $video)
                    <li class="flex items-center gap-3 px-4 py-2.5">
                        <span class="w-6 text-right text-sm text-slate-400">{{ $video->position }}</span>
                        @if ($canWatch)
                            <a href="{{ route('watch', [$course, $video->position]) }}" class="flex-1 hover:text-indigo-700">{{ $video->title }}</a>
                        @else
                            <span class="flex-1">{{ $video->title }}</span>
                        @endif
                        @if ($completed->contains($video->id)) <span class="text-emerald-700" title="Watched">✓</span> @endif
                        <span class="text-sm text-slate-500">{{ Duration::clock($video->duration_seconds) }}</span>
                    </li>
                @endforeach
            </ol>
        </div>

        <aside class="space-y-4">
            @if ($canWatch)
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-5">
                    <p class="font-medium text-emerald-900">You have access to this course.</p>
                    @if ($videos->isNotEmpty())
                        <a href="{{ route('watch', [$course, $videos->first()->position]) }}" class="mt-3 inline-block rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white">Start watching</a>
                    @endif
                </div>
            @else
                @if ($single)
                    <div class="rounded-lg border border-slate-200 p-5">
                        <p class="font-medium">Just this course</p>
                        <p class="mt-1"><span class="text-2xl font-bold">{{ Money::eur($course->single_price_cents) }}</span> <span class="text-sm text-slate-500">excl. VAT, lifetime access</span></p>
                        <a href="{{ route('checkout', ['product' => $single, 'course' => $course->slug]) }}" class="mt-3 inline-block rounded-md bg-slate-800 px-4 py-2 text-sm font-medium text-white">Buy this course</a>
                    </div>
                @endif
                <div class="rounded-lg border border-indigo-200 bg-indigo-50 p-5">
                    <p class="font-medium">Or every course with a subscription</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($plans as $plan)
                            <li><a class="underline hover:text-indigo-700" href="{{ route('checkout', $plan) }}">{{ $plan->name }}: {{ Money::eur((int) $plan->price_excl_cents) }}</a></li>
                        @endforeach
                    </ul>
                </div>
                @guest
                    <p class="text-sm text-slate-600">Already a customer? <a class="underline" href="{{ route('login') }}">Log in</a> to watch.</p>
                @endguest
            @endif
        </aside>
    </div>
</x-layouts.site>

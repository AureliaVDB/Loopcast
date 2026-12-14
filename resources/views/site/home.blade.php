<x-layouts.site>
    <section class="rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50 via-white to-white px-6 py-12 sm:px-10">
        <p class="text-sm font-semibold uppercase tracking-wide text-indigo-600">Video courses on automation</p>
        <h1 class="mt-2 max-w-3xl text-4xl font-bold tracking-tight text-slate-900 sm:text-5xl">Learn automation, one short video at a time</h1>
        <p class="mt-4 max-w-2xl text-lg text-slate-600">
            {{ $courseCount }} courses on n8n, scripting, APIs and more. Two new videos every Tuesday and Friday.
        </p>
        <div class="mt-6 flex gap-3">
            <a href="{{ route('pricing') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">See the plans</a>
            <a href="{{ route('courses.index') }}" class="rounded-md border border-slate-300 bg-white px-5 py-2.5 font-medium hover:border-indigo-400">Browse the courses</a>
        </div>
    </section>

    <section class="mt-12">
        <div class="flex items-baseline justify-between">
            <h2 class="text-xl font-semibold text-slate-900">New courses</h2>
            <a href="{{ route('courses.index') }}" class="text-sm font-medium text-indigo-700 hover:underline">All courses →</a>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($courses as $course)
                <x-course-card :course="$course" />
            @endforeach
        </div>
    </section>

    <section class="mt-12">
        <div class="flex items-baseline justify-between">
            <h2 class="text-xl font-semibold text-slate-900">Plans</h2>
            <a href="{{ route('pricing') }}" class="text-sm font-medium text-indigo-700 hover:underline">Pricing details →</a>
        </div>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            @foreach ($products as $product)
                <x-plan-card :product="$product" />
            @endforeach
        </div>
    </section>
</x-layouts.site>

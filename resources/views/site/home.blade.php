<x-layouts.site>
    <section class="py-10">
        <h1 class="text-4xl font-bold tracking-tight">Learn automation, one short video at a time</h1>
        <p class="mt-4 max-w-2xl text-lg text-slate-600">
            {{ $courseCount }} courses on n8n, scripting, APIs and more. Two new videos every Tuesday and Friday.
        </p>
        <div class="mt-6 flex gap-3">
            <a href="{{ route('pricing') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">See the plans</a>
            <a href="{{ route('courses.index') }}" class="rounded-md border border-slate-300 px-5 py-2.5 font-medium hover:border-indigo-400">Browse the courses</a>
        </div>
    </section>

    <section class="mt-6">
        <h2 class="text-xl font-semibold">New courses</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($courses as $course)
                <x-course-card :course="$course" />
            @endforeach
        </div>
    </section>

    <section class="mt-12">
        <h2 class="text-xl font-semibold">Plans</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            @foreach ($products as $product)
                <x-plan-card :product="$product" />
            @endforeach
        </div>
    </section>
</x-layouts.site>

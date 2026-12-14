<x-layouts.site title="Courses">
    <h1 class="text-3xl font-bold tracking-tight text-slate-900">Courses</h1>

    <form method="get" action="{{ route('courses.index') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div>
            <label for="q" class="block text-sm text-slate-600">Search</label>
            <input id="q" name="q" type="search" value="{{ $q }}" class="rounded-md border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label for="level" class="block text-sm text-slate-600">Level</label>
            <select id="level" name="level" class="rounded-md border border-slate-300 px-3 py-1.5">
                <option value="">All levels</option>
                @foreach ($levels as $option)
                    <option value="{{ $option->value }}" @selected($level === $option)>{{ $option->getLabel() }}</option>
                @endforeach
            </select>
        </div>
        <button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Filter</button>
    </form>

    @if ($courses->isEmpty())
        <p class="mt-8 text-slate-600">No course matches. Try another word, or <a class="underline" href="{{ route('courses.index') }}">show all courses</a>.</p>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($courses as $course)
                <x-course-card :course="$course" />
            @endforeach
        </div>
        <div class="mt-6">{{ $courses->links() }}</div>
    @endif
</x-layouts.site>

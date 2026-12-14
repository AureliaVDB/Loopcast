<x-layouts.site title="Pricing">
    <div class="text-center">
        <h1 class="text-3xl font-bold tracking-tight text-slate-900">Plans</h1>
        <p class="mx-auto mt-2 max-w-2xl text-slate-600">Prices excl. VAT. EU companies with a valid VAT number pay no Belgian VAT (reverse charge).</p>
    </div>

    <div class="mt-8 grid gap-6 md:grid-cols-3">
        @foreach ($products as $product)
            <x-plan-card :product="$product" />
        @endforeach
    </div>

    <p class="mt-10 rounded-xl border border-slate-200 bg-white px-5 py-4 text-sm text-slate-600">
        Only need one course? Every course page has a "Buy this course" button (lifetime access).
        A workshop for your company? Mail us and Marieke will send you a proposal.
    </p>
</x-layouts.site>

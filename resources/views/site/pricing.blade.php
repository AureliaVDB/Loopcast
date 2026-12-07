<x-layouts.site title="Pricing">
    <h1 class="text-2xl font-bold">Plans</h1>
    <p class="mt-2 text-slate-600">Prices excl. VAT. EU companies with a valid VAT number pay no Belgian VAT (reverse charge).</p>

    <div class="mt-6 grid gap-4 md:grid-cols-3">
        @foreach ($products as $product)
            <x-plan-card :product="$product" />
        @endforeach
    </div>

    <p class="mt-8 text-sm text-slate-600">
        Only need one course? Every course page has a "Buy this course" button (lifetime access).
        A workshop for your company? Mail us and Marieke will send you a proposal.
    </p>
</x-layouts.site>

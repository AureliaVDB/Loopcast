<x-layouts.site title="Newsletter">
    <div class="mx-auto max-w-md py-8 text-center">
        <h1 class="text-2xl font-semibold">LoopCasts newsletter</h1>

        @switch ($state)
            @case('confirm')
                <p class="mt-4 text-slate-600">One mail a week with the new videos. Unsubscribe any time, with one click in every mail.</p>
                <form method="POST" action="{{ route('newsletter.confirm.store', $token) }}" class="mt-6">
                    @csrf
                    <button class="rounded-md bg-indigo-700 px-4 py-2 text-white">Yes, send me the newsletter</button>
                </form>
                @break

            @case('confirmed')
                <p class="mt-4 text-slate-600">Thank you: you are on the list. The next newsletter comes on Thursday.</p>
                @break

            @case('unsubscribe')
                <p class="mt-4 text-slate-600">Do you want to stop getting the newsletter?</p>
                <form method="POST" action="{{ route('newsletter.unsubscribe.store', ['token' => $token, 'n' => $newsletter ?? null]) }}" class="mt-6">
                    @csrf
                    <button class="rounded-md bg-indigo-700 px-4 py-2 text-white">Unsubscribe</button>
                </form>
                @break

            @case('unsubscribed')
                <p class="mt-4 text-slate-600">You are off the list, and we deleted your address from it. You will not get the newsletter again.</p>
                @break

            @default
                <p class="mt-4 text-slate-600">This link does not work (any more). Already off the list? Then there is nothing more to do.</p>
        @endswitch
    </div>
</x-layouts.site>

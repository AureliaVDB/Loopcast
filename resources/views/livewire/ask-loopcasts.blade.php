@php use App\Models\HelpQuestion; @endphp
<div class="mx-auto max-w-3xl">
    <h1 class="text-2xl font-bold">Ask LoopCasts</h1>
    <p class="mt-1 text-slate-600">Which course explains something, a video that does not play, an invoice: ask it here and get an answer right away.</p>

    <form wire:submit="ask" class="mt-6">
        <label for="ask-question" class="block text-sm font-medium">Your question</label>
        <textarea id="ask-question" wire:model="question" rows="3" maxlength="{{ App\Services\Help\HelpAssistant::MAX_QUESTION }}"
                  placeholder="For example: how do I get a message when my website goes down?"
                  class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"></textarea>
        @error('question') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        <div class="mt-2 flex items-center gap-3">
            <button class="rounded-md bg-indigo-700 px-4 py-1.5 text-white disabled:opacity-60" wire:loading.attr="disabled" wire:target="ask">Ask</button>
            <span wire:loading wire:target="ask" class="text-sm text-slate-500">Looking it up…</span>
        </div>
        <p class="mt-2 text-xs text-slate-500">Do not type passwords or bank details. Your question is answered by an AI model (Anthropic) without your name or e-mail address, and kept for one year.</p>
    </form>

    @if ($notice)
        <p class="mt-4 rounded-md bg-slate-100 px-3 py-2 text-sm" role="status">{{ $notice }}</p>
    @endif

    @if ($answer)
        <section class="mt-6 rounded-lg border border-slate-200 p-5" aria-live="polite">
            <p class="text-sm text-slate-500">You asked: “{{ $asked }}”</p>

            @if ($answer->answer)
                <p class="mt-3 whitespace-pre-line">{{ $answer->answer }}</p>
                <p class="mt-1 text-xs text-slate-500">Written by our AI assistant: it can be wrong. The links and the text in the grey box are checked by us.</p>
            @endif

            @if ($card)
                <div class="mt-4 rounded-md bg-slate-50 px-4 py-3 text-sm">
                    <p>{{ $card['text'] }}</p>
                    @if ($card['link'])
                        <a href="{{ $card['link']['url'] }}" class="mt-2 inline-block font-medium text-indigo-700 underline">{{ $card['link']['label'] }}</a>
                    @endif
                </div>
            @endif

            @if ($courses->isNotEmpty())
                <h2 class="mt-5 font-semibold">{{ $answer->source === HelpQuestion::FROM_AI ? 'Courses that explain it' : 'Courses that match your words' }}</h2>
                <ul class="mt-2 space-y-2">
                    @foreach ($courses as $course)
                        <li class="rounded-md border border-slate-200 px-4 py-2.5">
                            <a href="{{ route('courses.show', $course) }}" class="font-medium text-indigo-700 underline">{{ $course->title }}</a>
                            <span class="text-sm text-slate-500">· {{ $course->level?->value }} · {{ $course->videos_count }} lessons</span>
                        </li>
                    @endforeach
                </ul>
            @elseif (! $card)
                <p class="mt-4 text-sm">I could not find a course for this. You can also <a href="{{ route('search') }}" class="underline">search all lessons</a>.</p>
            @endif

            <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-4 text-sm">
                @if ($answer->ticket_id)
                    <span class="text-emerald-700">Sent to support.</span>
                @else
                    @if ($answer->helpful === null)
                        <span class="text-slate-600">Did this help?</span>
                        <button wire:click="helpful(true)" class="rounded-md border border-slate-300 px-3 py-1">Yes</button>
                        <button wire:click="helpful(false)" class="rounded-md border border-slate-300 px-3 py-1">No</button>
                    @endif
                    <button wire:click="toSupport" wire:loading.attr="disabled"
                            class="ml-auto rounded-md px-3 py-1 {{ $answer->suggest_support || $answer->helpful === false ? 'bg-slate-800 text-white' : 'border border-slate-300' }}">
                        Send this question to support
                    </button>
                @endif
            </div>
        </section>
    @endif
</div>

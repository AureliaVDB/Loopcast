<?php

namespace App\Livewire;

use App\Models\Course;
use App\Models\HelpQuestion;
use App\Models\User;
use App\Services\Help\HelpAssistant;
use App\Services\Help\HelpTopics;
use App\Services\Support\SupportConfig;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * "Ask LoopCasts" (/ask): one question, one answer, with course links and the option to send it to support.
 * Only for logged-in customers: the AI costs money per question, and "send to support" needs a known address.
 */
#[Layout('components.layouts.site')]
#[Title('Ask LoopCasts')]
class AskLoopcasts extends Component
{
    public string $question = '';

    #[Locked]
    public ?int $answerId = null;

    /** What the customer typed for the current answer, unmasked: only used for "send to support". */
    #[Locked]
    public string $asked = '';

    public string $notice = '';

    public function ask(HelpAssistant $assistant): void
    {
        $this->validate(['question' => ['required', 'string', 'min:5', 'max:'.HelpAssistant::MAX_QUESTION]]);

        $key = 'ask:'.$this->user()->id;
        if (RateLimiter::tooManyAttempts("{$key}:minute", 5) || RateLimiter::tooManyAttempts("{$key}:day", (int) config('loopcast.help.per_user_daily', 20))) {
            $this->notice = 'You asked a lot of questions in a short time. Please try again later, or mail '.config('loopcast.support_email').'.';

            return;
        }
        RateLimiter::hit("{$key}:minute", 60);
        RateLimiter::hit("{$key}:day", 86400);

        $this->answerId = $assistant->ask($this->user(), $this->question)->id;
        $this->asked = trim($this->question);
        $this->question = '';
        $this->notice = '';
    }

    public function helpful(bool $yes): void
    {
        $this->current()?->update(['helpful' => $yes]);
        $this->notice = $yes ? 'Thanks for letting us know.' : 'Sorry about that. You can send the question to support below.';
    }

    public function toSupport(HelpAssistant $assistant): void
    {
        $current = $this->current();
        if ($current === null || $this->asked === '') {
            return;
        }

        // Support ignores mail from our own addresses (no loops with our own mails), so a staff login gets no ticket.
        if (SupportConfig::isOwnAddress($this->user()->email)) {
            $this->notice = 'You are logged in with a LoopCasts address ('.$this->user()->email.'). Support ignores mail from our own addresses, so no ticket is made. Log in as a customer to try this.';

            return;
        }

        $ticket = $assistant->toSupport($this->user(), $current, $this->asked);
        $this->notice = $ticket !== null
            ? "Sent to support as ticket {$ticket->reference}. You get a confirmation mail now, and an answer within one working day."
            : 'That did not work. Please mail your question to '.config('loopcast.support_email').'.';
    }

    public function render(): View
    {
        $answer = $this->current();
        $courses = collect();
        if ($answer !== null && $answer->course_slugs !== []) {
            $bySlug = Course::whereIn('slug', $answer->course_slugs)->withCount('videos')->get()->keyBy('slug');
            $courses = collect($answer->course_slugs)->map(fn (string $slug) => $bySlug->get($slug))->filter()->values();
        }

        return view('livewire.ask-loopcasts', [
            'answer' => $answer,
            'courses' => $courses,
            'card' => $answer !== null ? HelpTopics::card($answer->topic, $answer->language) : null,
        ]);
    }

    private function current(): ?HelpQuestion
    {
        return $this->answerId === null ? null : HelpQuestion::where('user_id', $this->user()->id)->find($this->answerId);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}

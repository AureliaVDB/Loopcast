<?php

namespace App\Console\Commands;

use App\Enums\MessageDirection;
use App\Enums\TicketCategory;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Support\AiTicketClassifier;
use App\Services\Support\RuleClassifier;
use Illuminate\Console\Command;

/**
 * Sorts the old mailbox twice, with the rules and with the AI, and counts where they agree.
 * This is the evidence for the AI component: does it sort the mails the rules leave in "other"?
 *
 * - Flagged mails (attacks) are skipped: they never go to the AI.
 * - The AI gets the masked text only (the same AiTicketClassifier as live triage).
 * - Nothing is saved, and the output has counts only: no mail text, no addresses.
 */
class SupportCompareAiCommand extends Command
{
    protected $signature = 'support:compare-ai
        {--limit=0 : at most this many mails (0 = all)}
        {--force : do not ask before sending mails to the AI provider}';

    protected $description = 'Sort the old support mails with the rules and with the AI, and count the differences';

    public function handle(RuleClassifier $rules, AiTicketClassifier $ai): int
    {
        if (config('loopcast.ai_driver') === 'fake') {
            $this->warn('AI_DRIVER=fake: the fake has no answers, so every mail falls back to the rules. Set AI_DRIVER=claude and ANTHROPIC_API_KEY for a real comparison.');
        }

        $query = Ticket::query()->whereNotNull('legacy_ref')
            ->where(fn ($q) => $q->whereNull('risk_flags')->orWhereRaw("risk_flags::text in ('null', '[]')"))
            ->orderBy('id');
        if ((int) $this->option('limit') > 0) {
            $query->limit((int) $this->option('limit'));
        }
        $tickets = $query->get();

        if ($tickets->isEmpty()) {
            $this->error('No old support mails found. Import them first: ddev artisan import:legacy');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm("Send {$tickets->count()} masked mails to the AI provider? (a few cents)")) {
            return self::SUCCESS;
        }

        $answered = $failed = $agree = 0;
        $fromOther = 0;
        /** @var array<string, int> $differences */
        $differences = [];

        $this->withProgressBar($tickets, function (Ticket $ticket) use ($rules, $ai, &$answered, &$failed, &$agree, &$fromOther, &$differences) {
            $body = (string) TicketMessage::where('ticket_id', $ticket->id)->where('direction', MessageDirection::In)->orderBy('id')->value('body');
            $byRules = $rules->classify((string) $ticket->subject, $body);
            $byAi = $ai->classify((string) $ticket->subject, $body);

            if ($byAi->source !== 'ai') {
                $failed++;

                return;
            }
            $answered++;
            if ($byAi->category === $byRules->category) {
                $agree++;

                return;
            }
            if ($byRules->category === TicketCategory::Other) {
                $fromOther++;
            }
            $key = "{$byRules->category->value} → {$byAi->category->value}";
            $differences[$key] = ($differences[$key] ?? 0) + 1;
        });
        $this->newLine(2);

        $share = fn (int $n) => $answered === 0 ? '–' : $n.' ('.round(100 * $n / $answered).'%)';
        $this->table(['Figure', 'Value'], [
            ['mails compared (attacks skipped)', $tickets->count()],
            ['answered by the AI', $answered],
            ['AI failed or gave no valid label (rules used)', $failed],
            ['same category as the rules', $share($agree)],
            ['different category', $share($answered - $agree)],
            ['… of which the rules said "other"', $fromOther],
        ]);

        if ($differences !== []) {
            arsort($differences);
            $this->table(['Rules → AI', 'Mails'], collect($differences)->map(fn (int $n, string $pair) => [$pair, $n])->values()->all());
        }

        return self::SUCCESS;
    }
}

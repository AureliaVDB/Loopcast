<?php

namespace App\Mcp\Tools;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('The support queue right now: open tickets per status and per category, how many are past their one-working-day answer time, and the oldest unanswered one. Counts only, no mail content.')]
class TicketSummary extends StaffTool
{
    protected string $name = 'ticket_summary';

    protected function allowed(User $user): bool
    {
        return $user->can('viewAny', Ticket::class);
    }

    protected function answer(Request $request, User $user): Response
    {
        $open = fn () => Ticket::query()->where('status', '!=', TicketStatus::Closed);
        $late = fn () => $open()->whereNull('first_responded_at')->where('first_response_due_at', '<', now());

        $oldest = $open()->whereNull('first_responded_at')->orderBy('received_at')->first();

        return Response::json([
            'open' => $open()->count(),
            'per_status' => $open()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'per_category' => $open()->selectRaw('category, count(*) as n')->groupBy('category')->orderByDesc('n')->pluck('n', 'category'),
            'past_answer_time' => $late()->count(),
            'flagged_as_risky' => $open()->whereNotNull('risk_flags')->count(),
            'oldest_unanswered' => $oldest === null ? null : [
                'reference' => $oldest->reference,
                'category' => $oldest->category->value,
                'received_at' => $oldest->received_at->toDateTimeString(),
            ],
        ]);
    }
}

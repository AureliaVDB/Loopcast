<?php

namespace App\Services\Support;

use App\Enums\MessageDirection;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The spam folder: tickets the risk check flagged (phishing, fake invoices, attacks on the AI).
 * Staff can empty it in one go. A flagged ticket that staff already answered is kept: an answer
 * means a person decided it was a real conversation.
 */
final class SpamTickets
{
    /** @return Builder<Ticket> every flagged ticket */
    public static function all(): Builder
    {
        return Ticket::query()->whereNotNull('risk_flags');
    }

    /** @return Builder<Ticket> flagged tickets without an answer from staff: these may be deleted */
    public static function deletable(): Builder
    {
        return self::all()->whereDoesntHave('messages', fn (Builder $q) => $q->where('direction', MessageDirection::Out->value)->where('kind', TicketMessage::KIND_ANSWER));
    }

    /** Deletes the deletable spam with its mails, and writes one audit entry. Returns how many. */
    public function deleteAll(User $by): int
    {
        return DB::transaction(function () use ($by) {
            $ids = self::deletable()->lockForUpdate()->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }

            // One query: the mails go with it (cascade). Only the references are logged, never the text.
            Ticket::whereKey($ids)->delete();

            activity('support')
                ->causedBy($by)
                ->withProperties(['count' => $ids->count(), 'tickets' => $ids->map(fn (int $id) => Ticket::formatReference($id))->all()])
                ->log('deleted spam tickets');

            return $ids->count();
        });
    }
}

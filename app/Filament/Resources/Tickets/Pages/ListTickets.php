<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Support\SpamTickets;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;

    /**
     * "All" is the normal inbox (flagged tickets show there too, with the shield). "Answered
     * automatically" holds the tickets the platform answered itself (AutoAnswer), whatever their
     * status. "Spam" holds only the flagged ones.
     */
    public function getTabs(): array
    {
        $spam = SpamTickets::all()->count();

        return [
            'all' => Tab::make('All'),
            'auto' => Tab::make('Answered automatically')
                ->icon(Heroicon::OutlinedBolt)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('messages', fn (Builder $q) => $q->where('kind', TicketMessage::KIND_AUTO_ANSWER))),
            'spam' => Tab::make('Spam')
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->badge($spam > 0 ? $spam : null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('risk_flags')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deleteSpam')
                ->label('Delete all spam')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn () => $this->activeTab === 'spam' && $this->user()->can('deleteSpam', Ticket::class))
                ->disabled(fn () => SpamTickets::deletable()->doesntExist())
                ->requiresConfirmation()
                ->modalHeading('Delete all spam?')
                ->modalDescription(function () {
                    $count = SpamTickets::deletable()->count();
                    $kept = SpamTickets::all()->count() - $count;

                    return "This deletes {$count} spam ticket(s) and their mails for good."
                        .($kept > 0 ? " {$kept} flagged ticket(s) that staff already answered are kept." : '');
                })
                ->modalSubmitActionLabel('Delete')
                ->action(function (SpamTickets $spam) {
                    abort_unless($this->user()->can('deleteSpam', Ticket::class), 403);
                    $deleted = $spam->deleteAll($this->user());
                    Notification::make()->success()->title("{$deleted} spam ticket(s) deleted")->send();
                }),
        ];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}

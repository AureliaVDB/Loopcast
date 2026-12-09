<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Models\Newsletter;
use App\Models\User;
use App\Services\Newsletter\NewsletterFlow;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/** The newsletter as written, its status, and the steps: test, approve, cancel. */
class ViewNewsletter extends ViewRecord
{
    protected static string $resource = NewsletterResource::class;

    protected function getHeaderActions(): array
    {
        $newsletter = fn (): Newsletter => $this->getRecord() instanceof Newsletter ? $this->getRecord() : abort(404);
        $staff = function (): User {
            $user = auth()->user();
            abort_unless($user instanceof User, 403);

            return $user;
        };
        $may = fn () => auth()->user()?->can('send', Newsletter::class) ?? false;

        return [
            EditAction::make(),

            Action::make('test')->label('Send me a test')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->visible(fn () => $newsletter()->isEditable())
                ->authorize($may)
                ->action(function () use ($newsletter, $staff) {
                    app(NewsletterFlow::class)->sendTest($newsletter(), $staff());
                    Notification::make()->success()->title('Test sent to '.$staff()->email)->body('Read it in your mailbox, then approve it.')->send();
                }),

            Action::make('approve')->label('Approve and schedule')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->visible(fn () => $newsletter()->isEditable())
                ->authorize($may)
                ->modalDescription(fn () => 'It goes to '.app(NewsletterFlow::class)->audience($newsletter()).' addresses (the list is fixed when the send starts), 90 a minute.')
                ->schema([
                    DateTimePicker::make('send_at')->label('Send at')->seconds(false)->required()->default(self::nextThursday()),
                ])
                ->action(function (array $data) use ($newsletter, $staff) {
                    try {
                        app(NewsletterFlow::class)->approve($newsletter(), $staff(), Carbon::parse($data['send_at']));
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title('Scheduled')->send();
                }),

            Action::make('cancel')->label(fn () => $newsletter()->status === Newsletter::SENDING ? 'Stop sending' : 'Back to draft')
                ->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn () => in_array($newsletter()->status, [Newsletter::SCHEDULED, Newsletter::SENDING], true))
                ->authorize($may)
                ->requiresConfirmation()
                ->modalDescription(fn () => $newsletter()->status === Newsletter::SENDING
                    ? 'The mails that went out cannot be taken back. Nobody else gets it.'
                    : 'It will not be sent. You can change it and approve it again.')
                ->action(fn () => app(NewsletterFlow::class)->cancel($newsletter())),
        ];
    }

    /** The weekly rhythm: Thursday at 10:00. */
    private static function nextThursday(): Carbon
    {
        $at = now()->setTime(10, 0);
        while (! $at->isThursday() || $at->isPast()) {
            $at->addDay();
        }

        return $at;
    }
}

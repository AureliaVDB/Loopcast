<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Support\TicketDesk;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Throwable;

/**
 * One ticket. "Send answer" is the human approval: the suggested answer is only a starting
 * point in the form; it reaches the customer when a staff member reads it and presses send.
 */
class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('answer')->label('Send answer')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize(fn (Ticket $record) => self::staff()?->can('update', $record) ?? false)
                ->visible(fn (Ticket $record) => $record->status !== TicketStatus::Closed)
                ->modalHeading(fn (Ticket $record) => "Answer {$record->reference}")
                ->modalDescription(fn (Ticket $record) => $record->isSuspicious()
                    ? 'This mail looks like an attack. Never send passwords, customer data or payments because of it.'
                    : "Goes to {$record->requester_email}. Check the text: you are sending it, not the system.")
                ->modalSubmitActionLabel('Send to customer')
                ->fillForm(fn (Ticket $record) => ['body' => $record->draft ?? ''])
                ->schema([Textarea::make('body')->label('Answer')->required()->rows(14)->maxLength(20000)])
                ->action(function (Ticket $record, array $data, Action $action) {
                    try {
                        app(TicketDesk::class)->answer($record, self::staff() ?? abort(403), $data['body']);
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->danger()->title('Not sent')->body($e->getMessage())->send();
                        $action->halt();

                        return;
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title('Not sent')->body('The mail server did not accept it. Try again in a minute.')->send();
                        $action->halt();

                        return;
                    }
                    Notification::make()->success()->title('Answer sent')->send();
                }),

            Action::make('assignToMe')->label('Assign to me')
                ->icon(Heroicon::OutlinedHandRaised)->color('gray')
                ->authorize(fn (Ticket $record) => self::staff()?->can('update', $record) ?? false)
                ->visible(fn (Ticket $record) => $record->assigned_to !== Auth::id() && $record->status !== TicketStatus::Closed)
                ->action(function (Ticket $record) {
                    app(TicketDesk::class)->assign($record, self::staff());
                    Notification::make()->success()->title('Assigned to you')->send();
                }),

            ActionGroup::make([
                Action::make('note')->label('Internal note')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (Ticket $record) => self::staff()?->can('update', $record) ?? false)
                    ->modalDescription('Only staff see this; the customer never gets it.')
                    ->schema([Textarea::make('body')->label('Note')->required()->rows(5)->maxLength(5000)])
                    ->action(function (Ticket $record, array $data) {
                        app(TicketDesk::class)->note($record, self::staff() ?? abort(403), $data['body']);
                        Notification::make()->success()->title('Note added')->send();
                    }),

                Action::make('recategorise')->label('Change category')
                    ->icon(Heroicon::OutlinedTag)
                    ->authorize(fn (Ticket $record) => self::staff()?->can('update', $record) ?? false)
                    ->fillForm(fn (Ticket $record) => ['category' => $record->category->value])
                    ->schema([Select::make('category')->options(TicketCategory::class)->required()
                        ->helperText('The team follows the category: invoices go to finance, refunds to the admin.')])
                    ->action(function (Ticket $record, array $data) {
                        app(TicketDesk::class)->recategorise($record, TicketCategory::from($data['category'] instanceof TicketCategory ? $data['category']->value : $data['category']));
                        Notification::make()->success()->title('Category changed')->send();
                    }),

                Action::make('close')->label('Close')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->authorize(fn (Ticket $record) => self::staff()?->can('update', $record) ?? false)
                    ->visible(fn (Ticket $record) => $record->status !== TicketStatus::Closed)
                    ->requiresConfirmation()
                    ->modalDescription('Close without (another) answer: spam, solved by phone, or the customer said thanks.')
                    ->action(function (Ticket $record) {
                        app(TicketDesk::class)->close($record);
                        Notification::make()->success()->title('Ticket closed')->send();
                    }),

                Action::make('reopen')->label('Reopen')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->authorize(fn (Ticket $record) => self::staff()?->can('update', $record) ?? false)
                    ->visible(fn (Ticket $record) => $record->status === TicketStatus::Closed)
                    ->action(function (Ticket $record) {
                        app(TicketDesk::class)->reopen($record);
                        Notification::make()->success()->title('Ticket reopened')->send();
                    }),
            ])->label('More')->button()->color('gray'),
        ];
    }

    private static function staff(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}

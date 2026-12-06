<?php

namespace App\Filament\Resources\Subscriptions\RelationManagers;

use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Services\Subscriptions\SeatManager;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The named seats of a team licence. Support adds and removes them; the seat limit is enforced. */
class SeatsRelationManager extends RelationManager
{
    protected static string $relationship = 'seatAssignments';

    protected static ?string $title = 'Seats';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Subscription && $ownerRecord->product->code === 'team' && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    private function canChangeSeats(): bool
    {
        return (bool) auth()->user()?->can('update', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('added_on', 'desc')
            ->columns([
                TextColumn::make('email')->searchable(),
                TextColumn::make('name')->placeholder('-'),
                IconColumn::make('has_login')->label('Has login')->boolean()->state(fn (SubscriptionSeat $record) => $record->user_id !== null),
                TextColumn::make('added_on')->label('Added')->date(),
                TextColumn::make('removed_on')->label('Removed')->date()->placeholder('active'),
            ])
            ->filters([
                TernaryFilter::make('active')->label('Active seats')->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('removed_on'),
                        false: fn (Builder $query) => $query->whereNotNull('removed_on'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->headerActions([
                Action::make('addSeat')->label('Add seat')->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn () => $this->canChangeSeats())
                    ->schema([
                        TextInput::make('email')->label('E-mail')->email()->required(),
                        TextInput::make('name'),
                    ])
                    ->action(function (array $data, Action $action) {
                        /** @var Subscription $licence */
                        $licence = $this->getOwnerRecord();

                        try {
                            app(SeatManager::class)->add($licence, $data['email'], $data['name'] ?? null);
                            Notification::make()->success()->title('Seat added')->send();
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('Seat not added')->body($e->getMessage())->send();
                            $action->halt();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('removeSeat')->label('Remove')->icon(Heroicon::OutlinedUserMinus)->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The person loses access from today. The seat stays in the history.')
                    ->visible(fn (SubscriptionSeat $record) => $record->removed_on === null && $this->canChangeSeats())
                    ->action(function (SubscriptionSeat $record) {
                        app(SeatManager::class)->remove($record);
                        Notification::make()->success()->title('Seat removed')->send();
                    }),
            ]);
    }
}

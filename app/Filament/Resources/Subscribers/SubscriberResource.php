<?php

namespace App\Filament\Resources\Subscribers;

use App\Filament\Resources\Subscribers\Pages\ListSubscribers;
use App\Models\Subscriber;
use App\Services\Newsletter\SubscriberList;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The newsletter list, with the basis for each address. No "add" button: an address only gets on the
 * list through its owner (sign-up form, account page). Staff can take someone off, for example after
 * a "please remove me" reply that arrived as a support ticket.
 */
class SubscriberResource extends Resource
{
    protected static ?string $model = Subscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Newsletter list';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->searchable()->placeholder('(deleted)'),
                TextColumn::make('first_name')->placeholder('-'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    Subscriber::SUBSCRIBED => 'success', Subscriber::PENDING => 'warning', default => 'gray',
                }),
                TextColumn::make('source')->badge()->color('gray')->formatStateUsing(fn (string $state) => match ($state) {
                    Subscriber::FROM_IMPORT_CUSTOMER => 'old list, customer',
                    Subscriber::FROM_IMPORT_RECONFIRM => 'old list',
                    Subscriber::FROM_SIGNUP => 'sign-up form',
                    Subscriber::FROM_ACCOUNT => 'account page',
                    default => $state,
                }),
                TextColumn::make('consent_note')->label('Basis')->placeholder('-')->limit(50)->toggleable(),
                TextColumn::make('consent_at')->label('Consent')->dateTime()->placeholder('-')->toggleable(),
                TextColumn::make('confirm_sent_at')->label('Confirm mail')->dateTime()->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('unsubscribed_at')->label('Unsubscribed')->dateTime()->placeholder('-')->toggleable(),
                TextColumn::make('unsubscribe_reason')->label('How')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    Subscriber::SUBSCRIBED => 'subscribed', Subscriber::PENDING => 'waiting for a confirm click', Subscriber::UNSUBSCRIBED => 'unsubscribed',
                ]),
                SelectFilter::make('source')->options([
                    Subscriber::FROM_IMPORT_CUSTOMER => 'old list, customer', Subscriber::FROM_IMPORT_RECONFIRM => 'old list',
                    Subscriber::FROM_SIGNUP => 'sign-up form', Subscriber::FROM_ACCOUNT => 'account page',
                ]),
            ])
            ->recordActions([
                Action::make('unsubscribe')->label('Unsubscribe')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (Subscriber $record) => $record->status !== Subscriber::UNSUBSCRIBED)
                    ->authorize(fn (Subscriber $record) => auth()->user()?->can('update', $record) ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('The address and name are deleted from the list at once. Only a fingerprint (hash) stays, so it is never mailed or imported again.')
                    ->action(function (Subscriber $record) {
                        app(SubscriberList::class)->unsubscribe($record, 'staff');
                        activity('newsletter')->causedBy(auth()->user())->withProperties(['subscriber_id' => $record->id])->log('Unsubscribed from the newsletter by staff');
                        Notification::make()->success()->title('Off the list')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscribers::route('/')];
    }
}

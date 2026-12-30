<?php

namespace App\Filament\Resources\AssistantActions;

use App\Enums\AssistantActionStatus;
use App\Enums\AssistantActionType;
use App\Filament\Resources\AssistantActions\Pages\ListAssistantActions;
use App\Filament\Resources\AssistantActions\Pages\ViewAssistantAction;
use App\Models\AssistantAction;
use App\Models\User;
use App\Services\Assistant\AssistantActions;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * What the staff AI assistant asked to do. One click to approve or reject; approving re-checks everything
 * and does it once. A person only sees the kinds of request their role could also do by hand.
 */
class AssistantActionResource extends Resource
{
    protected static ?string $model = AssistantAction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Assistant requests';

    protected static ?string $modelLabel = 'assistant request';

    public static function getEloquentQuery(): Builder
    {
        $user = self::staff();
        $types = $user === null ? [] : array_map(fn (AssistantActionType $t) => $t->value, AssistantActionType::allowedFor($user));

        return parent::getEloquentQuery()->with(['target', 'customer', 'requester'])->whereIn('type', $types);
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = self::waiting(self::getEloquentQuery())->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Request')->columns(3)->schema([
                TextEntry::make('summary')->label('What will happen')->columnSpanFull()->weight('bold')
                    ->state(fn (AssistantAction $record) => app(AssistantActions::class)->summary($record)),
                TextEntry::make('reason')->label('Why (written by the AI)')->columnSpanFull(),
                TextEntry::make('customer.name')->label('Customer')->placeholder('-'),
                TextEntry::make('requester.name')->label('Asked by (through the assistant)'),
                TextEntry::make('created_at')->label('Asked on')->dateTime(),
                TextEntry::make('status')->badge()->state(fn (AssistantAction $record) => $record->shownStatus()),
                TextEntry::make('expires_at')->label('Valid until')->dateTime(),
            ]),
            Section::make('Decision')->columns(3)->schema([
                TextEntry::make('decider.name')->label('By')->placeholder('-'),
                TextEntry::make('decided_at')->label('On')->dateTime()->placeholder('-'),
                TextEntry::make('result')->placeholder('-'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Asked')->since()->sortable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('summary')->label('What will happen')->wrap()
                    ->state(fn (AssistantAction $record) => app(AssistantActions::class)->summary($record)),
                TextColumn::make('requester.name')->label('Asked by'),
                TextColumn::make('status')->badge()->state(fn (AssistantAction $record) => $record->shownStatus()),
            ])
            ->filters([
                SelectFilter::make('state')->label('Status')->default('waiting')
                    ->options(['waiting' => 'Waiting for approval', 'decided' => 'Done or rejected', 'expired' => 'Expired'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'waiting' => self::waiting($query),
                        'decided' => $query->whereIn('status', [AssistantActionStatus::Done, AssistantActionStatus::Rejected]),
                        'expired' => $query->where(fn (Builder $q) => $q->where('status', AssistantActionStatus::Expired)
                            ->orWhere(fn (Builder $q) => $q->where('status', AssistantActionStatus::Pending)->where('expires_at', '<=', now()))),
                        default => $query,
                    }),
                SelectFilter::make('type')->options(AssistantActionType::class),
            ])
            ->recordActions([self::approveAction(), self::rejectAction(), ViewAction::make()]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('Approve')
            ->icon(Heroicon::OutlinedCheck)->color('success')
            ->authorize(fn (AssistantAction $record) => self::staff()?->can('decide', $record) ?? false)
            ->requiresConfirmation()
            ->modalHeading('Approve this request?')
            ->modalDescription(fn (AssistantAction $record) => app(AssistantActions::class)->summary($record).'.')
            ->action(function (AssistantAction $record, Action $action) {
                try {
                    $done = app(AssistantActions::class)->approve($record, self::staff() ?? abort(403));
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('Nothing was done')->body($e->getMessage())->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Done')->body($done->result)->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->label('Reject')
            ->icon(Heroicon::OutlinedXMark)->color('gray')
            ->authorize(fn (AssistantAction $record) => self::staff()?->can('decide', $record) ?? false)
            ->requiresConfirmation()
            ->modalHeading('Reject this request?')
            ->modalDescription('Nothing is sent or changed.')
            ->action(function (AssistantAction $record) {
                app(AssistantActions::class)->reject($record, self::staff() ?? abort(403));
                Notification::make()->success()->title('Rejected')->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssistantActions::route('/'),
            'view' => ViewAssistantAction::route('/{record}'),
        ];
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>
     */
    private static function waiting(Builder $query): Builder
    {
        return $query->where('status', AssistantActionStatus::Pending)->where('expires_at', '>', now());
    }

    private static function staff(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}

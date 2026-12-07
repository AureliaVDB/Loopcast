<?php

namespace App\Filament\Resources\AutomationEvents;

use App\Enums\AutomationEventStatus;
use App\Filament\Resources\AutomationEvents\Pages\ListAutomationEvents;
use App\Models\AutomationEvent;
use App\Models\User;
use App\Services\Automation\Outbox;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Events sent to n8n (the outbox). A failed one means n8n did not receive it after every retry:
 * fix n8n, then "Send again". Shows ids only, never customer data.
 */
class AutomationEventResource extends Resource
{
    protected static ?string $model = AutomationEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Automation events';

    public static function getNavigationBadge(): ?string
    {
        $failed = AutomationEvent::where('status', AutomationEventStatus::Failed)->count();

        return $failed > 0 ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('subject_id')->label('Record')->formatStateUsing(fn (AutomationEvent $record) => class_basename($record->subject_type).' #'.$record->subject_id),
                TextColumn::make('status')->badge(),
                TextColumn::make('attempts')->label('Tries'),
                TextColumn::make('next_attempt_at')->label('Next try')->dateTime()->placeholder('-'),
                TextColumn::make('processed_at')->label('Workflow done')->dateTime()->placeholder('-'),
                TextColumn::make('last_error')->limit(60)->tooltip(fn (AutomationEvent $record) => $record->last_error)->placeholder('-')->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->options(AutomationEventStatus::class),
            ])
            ->recordActions([
                Action::make('retry')->label('Send again')->icon(Heroicon::OutlinedArrowPath)
                    ->authorize(fn (AutomationEvent $record) => self::staff()?->can('retry', $record) ?? false)
                    ->requiresConfirmation()
                    ->action(function (AutomationEvent $record) {
                        $ok = app(Outbox::class)->retry($record);
                        ($ok ? Notification::make()->success()->title('Delivered to n8n')
                            : Notification::make()->warning()->title('Still failing')->body('It will be tried again automatically.'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAutomationEvents::route('/')];
    }

    private static function staff(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}

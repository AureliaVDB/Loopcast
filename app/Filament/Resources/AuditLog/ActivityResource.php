<?php

namespace App\Filament\Resources\AuditLog;

use App\Filament\Resources\AuditLog\Pages\ListActivities;
use App\Filament\Resources\AuditLog\Pages\ViewActivity;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/** Who changed what, and when (spatie/activitylog). Read-only; admin only. */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $modelLabel = 'audit entry';

    protected static ?string $slug = 'audit-log';

    protected static ?int $navigationSort = 2;

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Activity ? "{$record->description} #{$record->getKey()}" : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('created_at')->label('When')->dateTime(),
                TextEntry::make('causer.email')->label('Who')->placeholder('the system (import, automation)'),
                TextEntry::make('description')->label('What'),
                TextEntry::make('subject_type')->label('Record type')->formatStateUsing(fn (?string $state) => $state ? class_basename($state) : '-'),
                TextEntry::make('subject_id')->label('Record id')->placeholder('-'),
                TextEntry::make('log_name')->label('Log'),
            ]),
            Section::make('Changes')->columns(2)->schema([
                KeyValueEntry::make('old')->label('Before')
                    ->state(fn (Activity $record) => self::flat($record->properties['old'] ?? [])),
                KeyValueEntry::make('attributes')->label('After')
                    ->state(fn (Activity $record) => self::flat($record->properties['attributes'] ?? [])),
                TextEntry::make('other')->label('Other details')->columnSpanFull()
                    ->state(fn (Activity $record) => json_encode($record->properties->except(['old', 'attributes']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))
                    ->fontFamily('mono')
                    ->visible(fn (Activity $record) => $record->properties->except(['old', 'attributes'])->isNotEmpty()),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>|mixed  $values
     * @return array<string, string>
     */
    private static function flat(mixed $values): array
    {
        return collect(is_array($values) ? $values : [])
            ->map(fn ($v) => is_scalar($v) || $v === null ? var_export($v, true) : (string) json_encode($v))
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('causer.email')->label('Who')->placeholder('system'),
                TextColumn::make('description')->label('What')->searchable(),
                TextColumn::make('subject_type')->label('Record')
                    ->formatStateUsing(fn (?string $state, Activity $record) => $state ? class_basename($state)." #{$record->subject_id}" : '-'),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label('Record type')
                    ->options(fn () => Activity::query()->whereNotNull('subject_type')->distinct()->pluck('subject_type')
                        ->mapWithKeys(fn (string $type) => [$type => class_basename($type)])->all()),
                SelectFilter::make('event')->options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted']),
                SelectFilter::make('log_name')->label('Log')
                    ->options(fn () => Activity::query()->distinct()->pluck('log_name', 'log_name')->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'view' => ViewActivity::route('/{record}'),
        ];
    }
}

<?php

namespace App\Filament\Resources\DataRequests;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Filament\Resources\DataRequests\Pages\ListDataRequests;
use App\Filament\Resources\DataRequests\Pages\ViewDataRequest;
use App\Models\DataRequest;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * GDPR requests (export = handled automatically, erasure = handled here), and the record of
 * what was done: this list is the part of the GDPR register that shows requests were answered
 * within the legal month.
 */
class DataRequestResource extends Resource
{
    protected static ?string $model = DataRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'GDPR requests';

    protected static ?string $modelLabel = 'GDPR request';

    public static function getNavigationBadge(): ?string
    {
        $open = DataRequest::where('status', DataRequestStatus::Open)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Request')->columns(4)->schema([
                TextEntry::make('type')->badge()->color('gray'),
                TextEntry::make('status')->badge(),
                TextEntry::make('created_at')->label('Received')->dateTime(),
                TextEntry::make('deadline')->label('Legal deadline')
                    ->state(fn (DataRequest $record) => $record->created_at->copy()->addMonth())->date(),
                TextEntry::make('user.email')->label('Login')->placeholder('(deleted)'),
                TextEntry::make('reason')->label('What the customer wrote')->placeholder('-')->columnSpan(3),
            ]),
            Section::make('Handled')->columns(3)->schema([
                TextEntry::make('handler.name')->label('By')->placeholder('-'),
                TextEntry::make('handled_at')->label('On')->dateTime()->placeholder('-'),
                TextEntry::make('outcome')->placeholder('-'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Received')->date()->sortable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('status')->badge(),
                TextColumn::make('user.email')->label('Login')->placeholder('(deleted)')->searchable(),
                TextColumn::make('age')->label('Days open')
                    ->state(fn (DataRequest $record) => $record->status === DataRequestStatus::Open ? (int) $record->created_at->diffInDays(now()) : null)
                    ->color(fn (?int $state) => $state !== null && $state >= 21 ? 'danger' : null)
                    ->placeholder('-'),
                TextColumn::make('handled_at')->label('Handled')->date()->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(DataRequestStatus::class)->default(DataRequestStatus::Open->value),
                SelectFilter::make('type')->options(DataRequestType::class),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDataRequests::route('/'),
            'view' => ViewDataRequest::route('/{record}'),
        ];
    }
}

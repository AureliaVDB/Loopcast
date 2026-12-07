<?php

namespace App\Filament\Resources\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Subscriptions\Pages\EditSubscription;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\RelationManagers\SeatsRelationManager;
use App\Models\Product;
use App\Models\Subscription;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Who has access, and until when. Renewal invoices, reminders and expiry are automatic
 * (App\Services\Billing\BillingRun, n8n workflow 2); "Renews automatically" off = the plan stops
 * at its end date and an open renewal invoice is credited.
 */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 2;

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Subscription ? "{$record->product->name} – {$record->customer->email}" : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                Select::make('status')->options(SubscriptionStatus::class)->required(),
                DatePicker::make('ends_on')->label('Access until')
                    ->afterOrEqual('starts_on')
                    ->helperText('Leave empty only for a monthly subscription that renews.'),
                TextInput::make('seats')->numeric()->minValue(1)->maxValue(100)->required()
                    ->visible(fn (?Subscription $record) => $record?->product->code === 'team'),
                Toggle::make('renews')->label('Renews automatically')
                    ->helperText('Off: no new invoice; access ends on the end date; an open renewal invoice is credited in the next billing round. The customer can switch this on their account page too.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('customer.email')->label('Customer')
                    ->url(fn (Subscription $record) => CustomerResource::getUrl('view', ['record' => $record->customer_id])),
                TextEntry::make('product.name'),
                TextEntry::make('status')->badge(),
                TextEntry::make('starts_on')->label('From')->date(),
                TextEntry::make('ends_on')->label('Until')->date()->placeholder('open-ended (monthly)'),
                TextEntry::make('grace_until')->label('Grace until')->date()->placeholder('-')
                    ->helperText('Access after the end date while a renewal invoice is open')
                    ->visible(fn (Subscription $record) => $record->grace_until !== null),
                IconEntry::make('renews')->label('Renews automatically')->boolean(),
                TextEntry::make('seats_used')->label('Seats in use')
                    ->state(fn (Subscription $record) => $record->seatAssignments()->whereNull('removed_on')->count()." of {$record->seats}")
                    ->visible(fn (Subscription $record) => $record->product->code === 'team'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ends_on', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'product']))
            ->columns([
                TextColumn::make('customer.email')->label('Customer')->searchable(),
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('status')->badge(),
                TextColumn::make('starts_on')->label('From')->date()->sortable(),
                TextColumn::make('ends_on')->label('Until')->date()->sortable()->placeholder('open-ended')
                    ->color(fn (Subscription $record) => $record->status === SubscriptionStatus::Active && $record->ends_on?->isBefore(now()->addDays(30)) ? 'warning' : null),
                IconColumn::make('renews')->label('Renews')->boolean()->toggleable(),
                TextColumn::make('grace_until')->label('Grace until')->date()->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('seats')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(SubscriptionStatus::class)->default(SubscriptionStatus::Active->value),
                SelectFilter::make('product_id')->label('Product')
                    ->options(fn () => Product::whereIn('code', ['monthly', 'yearly', 'team'])->pluck('name', 'id')->all()),
                Filter::make('ends_soon')->label('Ends within 30 days')
                    ->query(fn (Builder $query) => $query->whereBetween('ends_on', [today(), today()->addDays(30)])),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SeatsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'view' => ViewSubscription::route('/{record}'),
            'edit' => EditSubscription::route('/{record}/edit'),
        ];
    }
}

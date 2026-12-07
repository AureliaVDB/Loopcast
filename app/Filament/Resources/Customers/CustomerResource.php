<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\CoursePurchasesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Customers\RelationManagers\SubscriptionsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\TicketsRelationManager;
use App\Models\Customer;
use App\Support\Countries;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Customer 360: billing data, login, orders, subscriptions, invoices and courses on one screen. */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'email';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['email', 'name', 'company', 'vat_number'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contact')->columns(2)->schema([
                TextInput::make('name')->maxLength(255),
                TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true)
                    ->helperText('The e-mail is the customer\'s identity; it is stored in lower case.'),
            ]),
            Section::make('Billing')->columns(2)->schema([
                TextInput::make('company')->maxLength(255),
                TextInput::make('vat_number')->label('VAT number')->maxLength(20)
                    ->helperText('Spaces and dots are removed on save. Checked in VIES before 0% VAT applies.'),
                TextInput::make('country_code')->label('Country (ISO code)')->regex('/^[A-Za-z]{2}$/')
                    ->helperText('Two letters, e.g. BE, NL, DE, US.'),
                TextInput::make('po_number')->label('PO number')->helperText('Printed on every invoice.'),
                TextInput::make('street')->columnSpanFull(),
                TextInput::make('postal_code'),
                TextInput::make('city'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contact')->columns(2)->schema([
                TextEntry::make('name')->placeholder('unknown'),
                TextEntry::make('email')->label('E-mail')->copyable(),
            ]),
            Section::make('Billing')->columns(3)->schema([
                TextEntry::make('company')->placeholder('private customer'),
                TextEntry::make('vat_number')->label('VAT number')->placeholder('-'),
                IconEntry::make('vat_valid')->label('VAT number valid (VIES)')->boolean()->placeholder('not checked yet'),
                TextEntry::make('country_code')->label('Country')->placeholder('unknown'),
                TextEntry::make('address')->state(fn (Customer $record) => collect([$record->street, trim("{$record->postal_code} {$record->city}")])->filter()->implode(', '))->placeholder('-'),
                TextEntry::make('po_number')->label('PO number')->placeholder('-'),
            ]),
            Section::make('Login')->columns(3)->schema([
                TextEntry::make('user.email')->label('Login')->placeholder('no login'),
                TextEntry::make('user.last_login_at')->label('Last login')->dateTime()->placeholder('never (on the new platform)'),
                TextEntry::make('password_state')->label('Password')->badge()
                    ->state(fn (Customer $record) => match (true) {
                        $record->user === null => null,
                        $record->user->password === null => 'Reset needed (old MD5 password)',
                        default => 'Set',
                    })
                    ->color(fn (?string $state) => $state === 'Set' ? 'success' : 'warning')
                    ->placeholder('-'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->placeholder('-'),
                TextColumn::make('email')->label('E-mail')->searchable()->sortable(),
                TextColumn::make('company')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('vat_number')->label('VAT')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('country_code')->label('Country')->sortable()->placeholder('-'),
                TextColumn::make('orders_count')->counts('orders')->label('Orders')->sortable(),
                TextColumn::make('active_subscriptions_count')->label('Active subs')
                    ->counts(['subscriptions as active_subscriptions_count' => fn (Builder $query) => $query->where('status', 'active')])
                    ->sortable(),
                TextColumn::make('created_at')->label('Since')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('country_code')->label('Country')
                    ->options(fn () => Customer::query()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code', 'country_code')->all()),
                TernaryFilter::make('company')->label('Company')->nullable()
                    ->trueLabel('Companies')->falseLabel('Private customers'),
                Filter::make('eu_company_without_vat')->label('EU company without VAT number')
                    ->query(fn (Builder $query) => $query->whereNotNull('company')->whereNull('vat_number')->whereIn('country_code', Countries::EU)),
                TernaryFilter::make('user_id')->label('Has a login')->nullable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            SubscriptionsRelationManager::class,
            OrdersRelationManager::class,
            InvoicesRelationManager::class,
            CoursePurchasesRelationManager::class,
            TicketsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}

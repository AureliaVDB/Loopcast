<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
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
use Filament\Tables\Table;
use UnitEnum;

/**
 * What LoopCasts sells. The five products are created by the seeder and referred to by code,
 * so they are edited (name, price, seats, on sale) but not created or deleted here.
 * A price change applies to new orders only; existing orders and invoices keep their price.
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('price_excl_cents')->label('Price excl. VAT')
                    ->numeric()->prefix('€')->minValue(0)->step('0.01')
                    ->helperText('Empty = on quote (workshops). Applies to new orders only.')
                    ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
                    ->dehydrateStateUsing(fn ($state) => blank($state) ? null : (int) round((float) $state * 100)),
                TextInput::make('seats')->numeric()->minValue(1)->required(),
                Toggle::make('active')->label('On sale'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('code'),
                TextEntry::make('name'),
                TextEntry::make('type')->badge()->color('gray'),
                TextEntry::make('billing_period')->badge()->color('gray'),
                TextEntry::make('price_excl_cents')->label('Price excl. VAT')->money('EUR', divideBy: 100)->placeholder('on quote'),
                TextEntry::make('seats'),
                IconEntry::make('active')->label('On sale')->boolean(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code'),
                TextColumn::make('name'),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('billing_period')->label('Billed')->badge()->color('gray'),
                TextColumn::make('price_excl_cents')->label('Price excl. VAT')->money('EUR', divideBy: 100)->placeholder('on quote'),
                TextColumn::make('seats'),
                IconColumn::make('active')->label('On sale')->boolean(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'view' => ViewProduct::route('/{record}'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}

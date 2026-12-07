<?php

namespace App\Filament\Resources\DiscountCodes;

use App\Enums\ProductType;
use App\Filament\Resources\DiscountCodes\Pages\CreateDiscountCode;
use App\Filament\Resources\DiscountCodes\Pages\EditDiscountCode;
use App\Filament\Resources\DiscountCodes\Pages\ListDiscountCodes;
use App\Models\DiscountCode;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Discount codes used in the checkout (before: only text in order mails).
 * A code is switched off rather than deleted: old orders still refer to it.
 */
class DiscountCodeResource extends Resource
{
    protected static ?string $model = DiscountCode::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('code')->required()->maxLength(50)->unique(ignoreRecord: true)
                    ->helperText('Customers type it in the checkout; upper or lower case does not matter.'),
                TextInput::make('percent_off')->label('Discount')->suffix('%')->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                Select::make('product_type')->label('Valid for')->options(ProductType::class)->placeholder('every product'),
                Toggle::make('active')->label('Can be used')->default(true),
                DatePicker::make('valid_from')->label('From'),
                DatePicker::make('valid_until')->label('Until (inclusive)')->afterOrEqual('valid_from'),
                TextInput::make('note')->maxLength(255)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->weight('bold'),
                TextColumn::make('percent_off')->label('Discount')->suffix('%'),
                TextColumn::make('product_type')->label('Valid for')->badge()->color('gray')->placeholder('every product'),
                TextColumn::make('valid_from')->label('From')->date()->placeholder('-'),
                TextColumn::make('valid_until')->label('Until')->date()->placeholder('-'),
                IconColumn::make('active')->label('Can be used')->boolean(),
                TextColumn::make('note')->limit(50)->toggleable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscountCodes::route('/'),
            'create' => CreateDiscountCode::route('/create'),
            'edit' => EditDiscountCode::route('/{record}/edit'),
        ];
    }
}

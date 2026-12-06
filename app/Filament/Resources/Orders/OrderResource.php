<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
use UnitEnum;

/** Orders. They come from the checkout or the legacy import; staff can only change the status and the remark. */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record === null ? null : "Order #{$record->getKey()}";
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('status')->options(OrderStatus::class)->required()
                    ->helperText('Normally set by the payment flow. Change it by hand only with a reason in the remark; the change is logged.'),
                Textarea::make('remark')->rows(4),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Order')->columns(3)->schema([
                TextEntry::make('customer.email')->label('Customer')
                    ->url(fn (Order $record) => CustomerResource::getUrl('view', ['record' => $record->customer_id])),
                TextEntry::make('ordered_at')->label('Date')->dateTime(),
                TextEntry::make('status')->badge(),
                TextEntry::make('product.name'),
                TextEntry::make('course.title')->placeholder('-'),
                TextEntry::make('source')->badge()->color('gray'),
            ]),
            Section::make('Amounts')->columns(4)->schema([
                TextEntry::make('price_excl_cents')->label('Price excl. VAT')->money('EUR', divideBy: 100),
                TextEntry::make('discount_code')->placeholder('-'),
                TextEntry::make('vat_cents')->label('VAT')->money('EUR', divideBy: 100)->placeholder('not invoiced yet'),
                TextEntry::make('total_cents')->label('Total')->money('EUR', divideBy: 100)->placeholder('not invoiced yet'),
            ]),
            Section::make('Notes')->columns(2)->schema([
                TextEntry::make('remark')->placeholder('-')->columnSpanFull(),
                TextEntry::make('legacy_ref')->label('Imported from')->placeholder('-'),
                TextEntry::make('legacy_invoice_number')->label('Invoice nr in the old sheet')->placeholder('-'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordered_at', 'desc')
            ->columns([
                TextColumn::make('ordered_at')->label('Date')->date()->sortable(),
                TextColumn::make('customer.email')->label('Customer')->searchable(),
                TextColumn::make('customer.company')->label('Company')->placeholder('-')->toggleable(),
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('course.title')->placeholder('-')->toggleable(),
                TextColumn::make('price_excl_cents')->label('Excl. VAT')->money('EUR', divideBy: 100)->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('source')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('discount_code')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('product_id')->label('Product')->options(fn () => Product::pluck('name', 'id')->all()),
                SelectFilter::make('source')->options(OrderSource::class),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}

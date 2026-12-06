<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordered_at', 'desc')
            ->recordUrl(fn (Order $record) => OrderResource::canView($record) ? OrderResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('ordered_at')->label('Date')->date()->sortable(),
                TextColumn::make('product.name'),
                TextColumn::make('course.title')->placeholder('-'),
                TextColumn::make('price_excl_cents')->label('Price excl. VAT')->money('EUR', divideBy: 100),
                TextColumn::make('status')->badge(),
                TextColumn::make('legacy_invoice_number')->label('Invoice nr (old sheet)')->placeholder('-')->toggleable(),
            ]);
    }
}

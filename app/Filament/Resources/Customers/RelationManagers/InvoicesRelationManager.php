<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('issued_on', 'desc')
            ->recordUrl(fn (Invoice $record) => InvoiceResource::canView($record) ? InvoiceResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('number')->searchable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('issued_on')->label('Date')->date(),
                TextColumn::make('total_cents')->label('Total')->money('EUR', divideBy: 100),
                TextColumn::make('status')->badge(),
                TextColumn::make('due_on')->label('Due')->date(),
            ]);
    }
}

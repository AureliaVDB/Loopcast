<?php

namespace App\Filament\Resources\Invoices\RelationManagers;

use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Payment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Payment $record) => PaymentResource::canView($record) ? PaymentResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('booked_on')->label('Date')->date(),
                TextColumn::make('counterparty_name')->label('From'),
                TextColumn::make('amount_cents')->label('Amount')->money('EUR', divideBy: 100),
                TextColumn::make('message')->placeholder('-'),
                TextColumn::make('match_status')->label('Match')->badge(),
            ]);
    }
}

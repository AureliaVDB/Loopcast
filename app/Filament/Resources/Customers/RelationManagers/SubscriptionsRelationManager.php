<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Subscription;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->recordUrl(fn (Subscription $record) => SubscriptionResource::canView($record) ? SubscriptionResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('product.name'),
                TextColumn::make('status')->badge(),
                TextColumn::make('starts_on')->label('From')->date(),
                TextColumn::make('ends_on')->label('Until')->date()->placeholder('open-ended'),
                TextColumn::make('seats'),
            ]);
    }
}

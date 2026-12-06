<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Single courses bought for life. */
class CoursePurchasesRelationManager extends RelationManager
{
    protected static string $relationship = 'coursePurchases';

    protected static ?string $title = 'Single courses';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('course.title'),
                TextColumn::make('created_at')->label('Bought')->date(),
            ]);
    }
}

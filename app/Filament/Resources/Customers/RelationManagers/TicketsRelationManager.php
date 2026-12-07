<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Customer 360: the support history next to orders and invoices. */
class TicketsRelationManager extends RelationManager
{
    protected static string $relationship = 'tickets';

    protected static ?string $title = 'Support tickets';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Ticket::class);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('received_at', 'desc')
            ->recordUrl(fn (Ticket $record) => TicketResource::canView($record) ? TicketResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('id')->label('Ticket')->formatStateUsing(fn (Ticket $record) => $record->reference),
                TextColumn::make('received_at')->label('Received')->date(),
                TextColumn::make('subject')->limit(50),
                TextColumn::make('category')->badge(),
                TextColumn::make('status')->badge(),
            ]);
    }
}

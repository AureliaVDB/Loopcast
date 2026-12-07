<?php

namespace App\Filament\Resources\BankStatements;

use App\Filament\Resources\BankStatements\Pages\ListBankStatements;
use App\Models\BankStatement;
use App\Services\Payments\BankStatementUpload;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The uploaded bank statements and what each import did. Shows counts only; the payments
 * themselves are under Finance > Payments.
 */
class BankStatementResource extends Resource
{
    protected static ?string $model = BankStatement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Bank statements';

    public static function table(Table $table): Table
    {
        $count = fn (string $key) => fn (BankStatement $record) => $record->summary[$key] ?? null;

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('uploader'))
            ->columns([
                TextColumn::make('created_at')->label('Uploaded')->dateTime()->sortable(),
                TextColumn::make('file_name')->label('File')->limit(40),
                TextColumn::make('uploader.name')->label('By')->placeholder('-'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    BankStatement::DONE => 'success', BankStatement::FAILED => 'danger', default => 'warning',
                })->formatStateUsing(fn (string $state) => match ($state) {
                    BankStatement::UPLOADED => 'waiting for n8n', default => $state,
                }),
                TextColumn::make('new')->label('New')->state($count('new'))->placeholder('-'),
                TextColumn::make('matched')->label('Matched')->state($count('matched'))->placeholder('-'),
                TextColumn::make('orders_completed')->label('Orders completed')->state($count('orders_completed'))->placeholder('-')->toggleable(),
                TextColumn::make('suggested')->label('To confirm')->state($count('suggested'))->placeholder('-'),
                TextColumn::make('unmatched')->label('Not linked')->state($count('unmatched'))->placeholder('-'),
                TextColumn::make('known')->label('Already known')->state($count('known'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('error')->placeholder('-')->limit(60)->toggleable(),
            ])
            ->recordActions([
                Action::make('retry')->label('Import again')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (BankStatement $record) => $record->status === BankStatement::FAILED)
                    ->authorize(fn () => auth()->user()?->can('payments.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('Sends the statement to n8n again. Lines that were already imported are skipped.')
                    ->action(function (BankStatement $record) {
                        try {
                            app(BankStatementUpload::class)->retry($record);
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return;
                        }
                        Notification::make()->success()->title('Sent to n8n again')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBankStatements::route('/')];
    }
}

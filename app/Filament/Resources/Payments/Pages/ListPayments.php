<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\BankStatements\BankStatementResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\BankStatement;
use App\Services\Payments\BankStatementUpload;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/** Payments come from the bank statements finance uploads here, or from the payment provider. */
class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('uploadStatement')->label('Upload bank statement')->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize(fn () => auth()->user()?->can('payments.manage'))
                ->modalDescription('The KBC export (CSV) of the business account. n8n imports it right away; you get a mail with the result.')
                ->schema([
                    FileUpload::make('file')->label('KBC export (CSV, max. 5 MB)')->required()
                        ->disk(BankStatement::DISK)->directory(BankStatement::DIRECTORY.'/incoming')->visibility('private')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->maxSize(5120)->storeFileNamesIn('file_name')
                        ->helperText('An export that overlaps an earlier one is fine: lines already imported are skipped.'),
                ])
                ->action(function (array $data) {
                    try {
                        app(BankStatementUpload::class)->store($data['file'], (string) ($data['file_name'] ?? 'statement.csv'), auth()->user());
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Not uploaded')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Bank statement uploaded')
                        ->body('n8n imports it now. The result is under Finance > Bank statements, and you get a mail.')->send();
                }),
            Action::make('statements')->label('Bank statements')->color('gray')
                ->url(BankStatementResource::getUrl('index'))
                ->visible(fn () => BankStatementResource::canViewAny()),
        ];
    }
}

<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\Invoicing\InvoiceIssuer;
use App\Services\Invoicing\InvoicePdf;
use App\Services\Vat\CustomerVatCheck;
use App\Services\Vat\VatCalculator;
use App\Services\Vat\VatCheckResult;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The panel buttons that touch money. Each one only asks a service; the rules live in the service. */
final class MoneyActions
{
    public static function issueInvoice(): Action
    {
        return Action::make('issueInvoice')->label('Issue invoice')
            ->icon(Heroicon::OutlinedDocumentPlus)->color('primary')
            ->authorize(fn (Order $record) => self::user()?->can('issueFor', [Invoice::class, $record]) ?? false)
            ->requiresConfirmation()
            ->modalDescription(fn (Order $record) => 'The invoice gets the next number and cannot be changed afterwards. VAT rule: '
                .app(VatCalculator::class)->decide($record->customer)->reason.' (the VAT number is checked with VIES first).')
            ->action(function (Order $record, Action $action) {
                try {
                    $invoice = app(InvoiceIssuer::class)->forOrder($record);
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('No invoice issued')->body($e->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title("Invoice {$invoice->number} issued")->send();
                $action->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
            });
    }

    public static function creditNote(): Action
    {
        return Action::make('creditNote')->label('Cancel with credit note')
            ->icon(Heroicon::OutlinedReceiptRefund)->color('danger')
            ->authorize(fn (Invoice $record) => self::user()?->can('credit', $record) ?? false)
            ->requiresConfirmation()
            ->modalDescription(fn (Invoice $record) => "A credit note for the full amount of {$record->number} is issued with the next number. "
                .'The invoice itself stays as it is, marked "credited". Refunding money is a separate decision.')
            ->action(function (Invoice $record, Action $action) {
                try {
                    $creditNote = app(InvoiceIssuer::class)->creditNote($record);
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('No credit note issued')->body($e->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title("Credit note {$creditNote->number} issued")->send();
                $action->redirect(InvoiceResource::getUrl('view', ['record' => $creditNote]));
            });
    }

    /** Old invoices were made in Word: there is no platform PDF for them, so the button is hidden. */
    public static function downloadPdf(): Action
    {
        return Action::make('downloadPdf')->label('PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->authorize(fn (Invoice $record) => self::user()?->can('view', $record) ?? false)
            ->visible(fn (Invoice $record) => ! $record->is_legacy)
            ->action(function (Invoice $record): StreamedResponse {
                $disk = Storage::disk(InvoicePdf::DISK);

                if ($record->pdf_path === null || ! $disk->exists($record->pdf_path)) {
                    app(InvoicePdf::class)->render($record);
                }

                return $disk->download((string) $record->pdf_path, "{$record->number}.pdf");
            });
    }

    public static function checkVat(): Action
    {
        return Action::make('checkVat')->label('Check VAT number (VIES)')
            ->icon(Heroicon::OutlinedShieldCheck)->color('gray')
            ->authorize(fn (Customer $record) => self::user()?->can('update', $record) ?? false)
            ->visible(fn (Customer $record) => $record->vat_number !== null)
            ->action(function (Customer $record) {
                $result = app(CustomerVatCheck::class)->refresh($record, force: true);

                $notification = match ($result) {
                    VatCheckResult::Valid => Notification::make()->success()->title('VIES: valid')->body('EU invoices for this customer are reverse charged (0%).'),
                    VatCheckResult::Invalid => Notification::make()->danger()->title('VIES: not valid')->body('This customer pays 21% until the number is corrected.'),
                    VatCheckResult::Unavailable => Notification::make()->warning()->title('VIES did not answer')->body('Nothing changed. Try again later.'),
                };
                $notification->send();
            });
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}

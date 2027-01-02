<?php

namespace App\Filament\Resources\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Pages\ViewPayment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\InvoiceAlreadyPaid;
use App\Services\Payments\PaymentMatcher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Payment review queue (human-in-the-loop). The matcher links payments automatically only when
 * the reference or invoice number AND the amount are right; everything else waits here:
 *  - Confirm: the suggested invoice is right -> invoice paid
 *  - Link to invoice: pick the right invoice yourself -> invoice paid
 *  - Ignore: not a customer payment
 * A payment for an invoice that is already paid (the customer paid twice) shows a warning and
 * has no Confirm: finance refunds it and ignores it, or links it to another invoice.
 * Every decision records who made it and when, and is in the audit log.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 2;

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Payment ? "Payment {$record->booked_on->toDateString()} – {$record->counterparty_name}" : null;
    }

    /** The number of payments waiting for a person, shown next to the menu item. */
    public static function getNavigationBadge(): ?string
    {
        $waiting = Payment::whereIn('match_status', [PaymentMatchStatus::Suggested, PaymentMatchStatus::Unmatched])->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Bank line')->columns(3)->schema([
                TextEntry::make('booked_on')->label('Date')->date(),
                TextEntry::make('amount_cents')->label('Amount')->money('EUR', divideBy: 100)->weight('bold'),
                TextEntry::make('source')->badge()->color('gray'),
                TextEntry::make('counterparty_name')->label('From')->placeholder('-'),
                TextEntry::make('counterparty_iban')->label('Account')->placeholder('-'),
                TextEntry::make('message')->label('Message')->placeholder('(empty)'),
            ]),
            Section::make('Match')->columns(3)->schema([
                TextEntry::make('match_status')->label('Status')->badge(),
                TextEntry::make('invoice.number')->label('Invoice')->placeholder('-')
                    ->url(fn (Payment $record) => $record->invoice_id ? InvoiceResource::getUrl('view', ['record' => $record->invoice_id]) : null)
                    ->helperText(fn (Payment $record) => self::paidTwice($record) ? self::PAID_TWICE : null)->color(fn (Payment $record) => self::paidTwice($record) ? 'danger' : null),
                TextEntry::make('invoice.total_cents')->label('Invoice total')->money('EUR', divideBy: 100)->placeholder('-'),
                TextEntry::make('match_method')->label('How')->placeholder('-'),
                TextEntry::make('match_confidence')->label('Confidence')->suffix('%')->placeholder('-'),
                TextEntry::make('matchedBy.email')->label('Decided by')->placeholder('the matcher'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('booked_on', 'asc')
            ->columns([
                TextColumn::make('booked_on')->label('Date')->date()->sortable(),
                TextColumn::make('counterparty_name')->label('From')->searchable(),
                TextColumn::make('amount_cents')->label('Amount')->money('EUR', divideBy: 100)->sortable(),
                TextColumn::make('message')->searchable()->placeholder('(empty)')->limit(30),
                TextColumn::make('match_status')->label('Match')->badge(),
                TextColumn::make('invoice.number')->label('Invoice')->placeholder('-')
                    ->description(fn (Payment $record) => self::paidTwice($record) ? 'already paid: paid twice?' : null)
                    ->color(fn (Payment $record) => self::paidTwice($record) ? 'danger' : null),
                TextColumn::make('invoice.billing_name')->label('Invoice name')->placeholder('-')->toggleable(),
                TextColumn::make('match_method')->label('How')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('match_confidence')->label('Conf.')->suffix('%')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('match_status')->label('Match')->options(PaymentMatchStatus::class)->multiple()
                    ->default([PaymentMatchStatus::Suggested->value, PaymentMatchStatus::Unmatched->value]),
                SelectFilter::make('source')->options(PaymentSource::class),
            ])
            ->recordActions([
                ViewAction::make(),
                self::confirmAction(),
                self::linkAction(),
                self::ignoreAction(),
            ])
            ->toolbarActions([
                BulkAction::make('confirmSelected')->label('Confirm selected suggestions')
                    ->icon(Heroicon::OutlinedCheck)->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Only payments with status "suggested" are confirmed; the others are left alone, and so is a payment for an invoice that is already paid.')
                    ->authorize(fn () => auth()->user()?->can('payments.manage'))
                    ->action(function (Collection $records) {
                        $matcher = app(PaymentMatcher::class);
                        [$confirmed, $paidTwice] = [0, 0];

                        foreach ($records as $payment) {
                            if ($payment instanceof Payment && $payment->match_status === PaymentMatchStatus::Suggested && $payment->invoice !== null) {
                                try {
                                    $matcher->confirm($payment, $payment->invoice, (int) auth()->id());
                                    $confirmed++;
                                } catch (InvoiceAlreadyPaid) {
                                    $paidTwice++;
                                }
                            }
                        }

                        Notification::make()->success()->title("{$confirmed} payments confirmed")
                            ->body($paidTwice > 0 ? "{$paidTwice} left alone: the invoice is already paid (paid twice?)." : null)->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function confirmAction(): Action
    {
        return Action::make('confirm')->label('Confirm')->icon(Heroicon::OutlinedCheck)->color('success')
            ->visible(fn (Payment $record) => $record->match_status === PaymentMatchStatus::Suggested && $record->invoice_id !== null && ! self::paidTwice($record))
            ->authorize(fn (Payment $record) => auth()->user()?->can('review', $record))
            ->requiresConfirmation()
            ->modalDescription(fn (Payment $record) => sprintf(
                'Link %s from %s to invoice %s (%s) and mark the invoice paid?',
                number_format($record->amount_cents / 100, 2, ',', '.'),
                $record->counterparty_name,
                $record->invoice?->number,
                number_format((int) $record->invoice?->total_cents / 100, 2, ',', '.'),
            ))
            ->action(function (Payment $record) {
                try {
                    app(PaymentMatcher::class)->confirm($record, $record->invoice, (int) auth()->id());
                } catch (InvoiceAlreadyPaid) {   // paid by another payment since the page was opened
                    Notification::make()->danger()->title("Invoice {$record->invoice?->number} is already paid")->body(self::PAID_TWICE)->send();

                    return;
                }

                Notification::make()->success()->title("Invoice {$record->invoice?->number} marked paid")->send();
            });
    }

    public static function linkAction(): Action
    {
        return Action::make('link')->label('Link to invoice')->icon(Heroicon::OutlinedLink)
            ->visible(fn (Payment $record) => in_array($record->match_status, [PaymentMatchStatus::Suggested, PaymentMatchStatus::Unmatched], true))
            ->authorize(fn (Payment $record) => auth()->user()?->can('review', $record))
            ->schema([
                Select::make('invoice_id')->label('Invoice')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Invoice::query()
                        ->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid])
                        ->where(fn ($q) => $q->where('number', 'ilike', "%{$search}%")
                            ->orWhere('billing_name', 'ilike', "%{$search}%")
                            ->orWhere('billing_company', 'ilike', "%{$search}%"))
                        ->orderByDesc('issued_on')->limit(20)->get()
                        ->mapWithKeys(fn (Invoice $i) => [$i->id => self::invoiceLabel($i)])->all())
                    ->getOptionLabelUsing(fn ($value) => ($i = Invoice::find($value)) ? self::invoiceLabel($i) : null)
                    ->helperText('Search by invoice number, name or company.'),
            ])
            ->action(function (Payment $record, array $data) {
                $invoice = Invoice::findOrFail($data['invoice_id']);

                try {
                    app(PaymentMatcher::class)->confirm($record, $invoice, (int) auth()->id());
                } catch (InvoiceAlreadyPaid) {
                    Notification::make()->danger()->title("Invoice {$invoice->number} is already paid")->body(self::PAID_TWICE)->send();

                    return;
                }

                if ($invoice->total_cents !== $record->amount_cents) {
                    Notification::make()->warning()->title("Linked to {$invoice->number}, but the amount differs")
                        ->body('The invoice is marked partially paid until the rest arrives.')->send();

                    return;
                }

                Notification::make()->success()->title("Linked to {$invoice->number}")->send();
            });
    }

    public static function ignoreAction(): Action
    {
        return Action::make('ignore')->label('Ignore')->icon(Heroicon::OutlinedEyeSlash)->color('gray')
            ->visible(fn (Payment $record) => in_array($record->match_status, [PaymentMatchStatus::Suggested, PaymentMatchStatus::Unmatched], true))
            ->authorize(fn (Payment $record) => auth()->user()?->can('review', $record))
            ->requiresConfirmation()
            ->modalDescription('Use this for bank lines that are not a customer payment. The line stays, marked as ignored.')
            ->action(function (Payment $record) {
                app(PaymentMatcher::class)->ignore($record, (int) auth()->id());
                Notification::make()->success()->title('Payment ignored')->send();
            });
    }

    private const PAID_TWICE = 'This invoice is already paid, so this looks like a second payment. Refund it and press Ignore, or link it to another invoice.';

    /** The payment points at an invoice that is already paid without it. */
    private static function paidTwice(Payment $record): bool
    {
        return $record->invoice !== null
            && in_array($record->match_status, [PaymentMatchStatus::Suggested, PaymentMatchStatus::Unmatched], true)
            && app(PaymentMatcher::class)->isPaidWithout($record->invoice, $record);
    }

    private static function invoiceLabel(Invoice $invoice): string
    {
        return sprintf('%s · %s · %s · %s', $invoice->number, $invoice->billing_company ?? $invoice->billing_name ?? '-', number_format($invoice->total_cents / 100, 2, ',', '.'), $invoice->status->getLabel());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
            'view' => ViewPayment::route('/{record}'),
        ];
    }
}

<?php

namespace App\Filament\Resources\Invoices;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VatScheme;
use App\Filament\Actions\MoneyActions;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\PaymentsRelationManager;
use App\Models\Invoice;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Invoices, read-only: an issued invoice never changes (Belgian rules, the accountant, 7-year retention).
 * Issuing invoices and credit notes is done by the platform (step 3), never typed in here.
 */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Invoice')->columns(4)->schema([
                TextEntry::make('number'),
                TextEntry::make('type')->badge()->color('gray'),
                TextEntry::make('status')->badge(),
                IconEntry::make('is_legacy')->label('From the old register')->boolean(),
                TextEntry::make('issued_on')->label('Date')->date(),
                TextEntry::make('due_on')->label('Due')->date(),
                TextEntry::make('paid_at')->label('Paid on')->date()->placeholder('-'),
                TextEntry::make('creditedInvoice.number')->label('Corrects invoice')->placeholder('-'),
            ]),
            Section::make('Amounts')->columns(4)->schema([
                TextEntry::make('amount_excl_cents')->label('Excl. VAT')->money('EUR', divideBy: 100),
                TextEntry::make('vat_scheme')->label('VAT rule')->badge()->color('gray'),
                TextEntry::make('vat_cents')->label(fn (Invoice $record) => "VAT ({$record->vat_rate}%)")->money('EUR', divideBy: 100),
                TextEntry::make('total_cents')->label('Total')->money('EUR', divideBy: 100)->weight('bold'),
            ]),
            Section::make('Billed to')->columns(3)->schema([
                TextEntry::make('customer.email')->label('Customer')
                    ->url(fn (Invoice $record) => CustomerResource::getUrl('view', ['record' => $record->customer_id])),
                TextEntry::make('billing_name')->label('Name')->placeholder('-'),
                TextEntry::make('billing_company')->label('Company')->placeholder('-'),
                TextEntry::make('billing_vat_number')->label('VAT number')->placeholder('-'),
                TextEntry::make('billing_country')->label('Country')->placeholder('-'),
                TextEntry::make('po_number')->label('PO number')->placeholder('-'),
                TextEntry::make('payment_reference')->label('Structured reference')->placeholder('-')->copyable(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('issued_on', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('issued_on')->label('Date')->date()->sortable(),
                TextColumn::make('billing_name')->label('Name')->searchable()->placeholder('-'),
                TextColumn::make('billing_company')->label('Company')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('total_cents')->label('Total')->money('EUR', divideBy: 100)->sortable(),
                TextColumn::make('vat_scheme')->label('VAT rule')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->badge(),
                TextColumn::make('due_on')->label('Due')->date()->sortable()
                    ->color(fn (Invoice $record) => $record->status === InvoiceStatus::Open && $record->due_on->isPast() ? 'danger' : null),
                IconColumn::make('is_legacy')->label('Old register')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(InvoiceStatus::class)->multiple(),
                SelectFilter::make('type')->options(InvoiceType::class),
                SelectFilter::make('vat_scheme')->label('VAT rule')->options(VatScheme::class),
                Filter::make('overdue')->label('Overdue')
                    ->query(fn (Builder $query) => $query->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid])->where('due_on', '<', today())),
                SelectFilter::make('kind')->label('Series')
                    ->options(['numbered' => 'Numbered (2026-NNNN)', 'monthly' => 'Monthly (M26-MM-NNN)'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'numbered' => $query->where('series', 'not like', 'M%'),
                        'monthly' => $query->where('series', 'like', 'M%'),
                        default => $query,
                    }),
                TernaryFilter::make('is_legacy')->label('From the old register'),
            ])
            ->recordActions([ViewAction::make(), MoneyActions::downloadPdf()]);
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}

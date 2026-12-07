<?php

namespace App\Filament\Resources\BillingNotices;

use App\Enums\NoticeType;
use App\Filament\Resources\BillingNotices\Pages\ListBillingNotices;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\BillingNotice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Every renewal and reminder mail the billing round decided on, and whether n8n sent it.
 * Answers "did this customer get a reminder?" without searching a mailbox.
 */
class BillingNoticeResource extends Resource
{
    protected static ?string $model = BillingNotice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Billing mails';

    protected static ?string $modelLabel = 'billing mail';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('invoice.customer'))
            ->columns([
                TextColumn::make('created_at')->label('Decided')->dateTime()->sortable(),
                TextColumn::make('type')->badge()->color(fn (BillingNotice $record) => match ($record->type) {
                    NoticeType::Overdue21 => 'danger', NoticeType::Overdue7, NoticeType::Renewal0 => 'warning', default => 'gray',
                }),
                TextColumn::make('invoice.number')->label('Invoice')->searchable()
                    ->url(fn (BillingNotice $record) => InvoiceResource::canView($record->invoice) ? InvoiceResource::getUrl('view', ['record' => $record->invoice]) : null),
                TextColumn::make('invoice.customer.email')->label('Customer')->searchable()->toggleable(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    BillingNotice::SENT => 'success', BillingNotice::PENDING => 'warning', default => 'gray',
                }),
                TextColumn::make('sent_at')->label('Sent')->dateTime()->placeholder('-'),
                TextColumn::make('skip_reason')->label('Not sent because')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(NoticeType::class),
                SelectFilter::make('status')->options([BillingNotice::PENDING => 'Waiting for n8n', BillingNotice::SENT => 'Sent', BillingNotice::SKIPPED => 'Not needed']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBillingNotices::route('/')];
    }
}

<?php

namespace App\Filament\Resources\Tickets;

use App\Enums\MessageDirection;
use App\Enums\SupportTeam;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Support\AiDraftWriter;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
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
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * The support inbox, replacing the shared Outlook mailbox: every mail is a ticket with an
 * owner, a deadline (1 working day) and a suggested answer. Suspicious mails are marked
 * and get no suggestion.
 */
class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Tickets';

    public static function getNavigationBadge(): ?string
    {
        $waiting = Ticket::whereIn('status', TicketStatus::needsAnswer())->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return Ticket::whereIn('status', TicketStatus::needsAnswer())->whereNull('first_responded_at')
            ->where('first_response_due_at', '<', now())->exists() ? 'danger' : 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Careful: this mail looks like an attack')
                ->icon(Heroicon::OutlinedShieldExclamation)->iconColor('danger')
                ->description('No receipt was sent, there is no suggested answer, and it never goes to an AI.')
                ->visible(fn (Ticket $record) => $record->isSuspicious())
                ->schema([
                    TextEntry::make('risk_flags')->hiddenLabel()->listWithLineBreaks()->color('danger')
                        ->state(fn (Ticket $record) => array_map(fn ($flag) => $flag->getLabel().': '.$flag->advice(), $record->riskFlags())),
                ]),
            Section::make('Ticket')->columns(4)->schema([
                TextEntry::make('reference')->label('Ticket'),
                TextEntry::make('status')->badge(),
                TextEntry::make('category')->badge()
                    ->helperText(fn (Ticket $record) => match ($record->category_source) {
                        'ai' => 'sorted by AI', 'staff' => 'set by staff', default => 'sorted by rules',
                    }),
                TextEntry::make('team')->badge()->color('gray'),
                TextEntry::make('language')->label('Language of the mail')->badge()->color('gray')
                    ->formatStateUsing(fn (?string $state) => ['en' => 'English', 'nl' => 'Dutch', 'fr' => 'French'][$state] ?? 'English'),
                TextEntry::make('requester_email')->label('From')->copyable(),
                TextEntry::make('customer.name')->label('Customer')->placeholder('not a known customer')
                    ->url(fn (Ticket $record) => $record->customer && CustomerResource::canView($record->customer)
                        ? CustomerResource::getUrl('view', ['record' => $record->customer]) : null),
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('nobody yet'),
                TextEntry::make('received_at')->label('Received')->dateTime(),
                TextEntry::make('first_response_due_at')->label('Answer before')->dateTime()
                    ->color(fn (Ticket $record) => $record->isOverdue() ? 'danger' : null),
                TextEntry::make('first_responded_at')->label('First answer')->dateTime()->placeholder('-'),
                TextEntry::make('closed_at')->label('Closed')->dateTime()->placeholder('-'),
                TextEntry::make('legacy_answered_by')->label('Old mailbox: answered by')->placeholder('nobody')
                    ->visible(fn (Ticket $record) => $record->legacy_ref !== null),
            ]),
            Section::make('Suggested answer')
                ->description(fn (Ticket $record) => (str_starts_with((string) $record->draft_source, AiDraftWriter::SOURCE_PREFIX)
                    ? 'Written by AI (Claude) from the mail and our own data: check the facts. '
                    : 'Fixed text with the customer\'s data. ')
                    .'Not sent. Use "Send answer" to check, edit and send it.')
                ->visible(fn (Ticket $record) => $record->draft !== null)
                ->collapsible()
                ->schema([
                    TextEntry::make('draft')->hiddenLabel()->extraAttributes(['class' => 'whitespace-pre-line']),
                ]),
            Section::make('Conversation')->schema([
                RepeatableEntry::make('messages')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('direction')->hiddenLabel()->badge()
                        ->formatStateUsing(fn (TicketMessage $record) => match ($record->direction) {
                            MessageDirection::In => 'Customer',
                            MessageDirection::Out => match ($record->kind) {
                                TicketMessage::KIND_RECEIPT => 'Receipt (automatic)',
                                TicketMessage::KIND_AUTO_ANSWER => 'Answer (automatic)',
                                default => 'Answer',
                            },
                            MessageDirection::Note => 'Internal note',
                        })
                        ->color(fn (TicketMessage $record) => match ($record->direction) {
                            MessageDirection::In => 'info', MessageDirection::Out => 'success', MessageDirection::Note => 'warning',
                        }),
                    TextEntry::make('from_email')->hiddenLabel()
                        ->state(fn (TicketMessage $record) => $record->author->name ?? $record->from_email),
                    TextEntry::make('sent_at')->hiddenLabel()->dateTime(),
                    TextEntry::make('subject')->hiddenLabel()->placeholder(''),
                    // Plain text, escaped: customer HTML or scripts are never rendered.
                    TextEntry::make('body')->hiddenLabel()->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line']),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('first_response_due_at')
            ->columns([
                TextColumn::make('id')->label('Ticket')->formatStateUsing(fn (Ticket $record) => $record->reference)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereKey((int) preg_replace('/\D/', '', $search))),
                IconColumn::make('suspicious')->label('')->state(fn (Ticket $record) => $record->isSuspicious())
                    ->icon(fn (bool $state) => $state ? Heroicon::OutlinedShieldExclamation : null)->color('danger')
                    ->tooltip(fn (Ticket $record) => $record->isSuspicious() ? 'Looks like an attack: read the warning first' : null),
                TextColumn::make('subject')->limit(50)->searchable()->description(fn (Ticket $record) => $record->requester_email),
                TextColumn::make('category')->badge(),
                TextColumn::make('team')->badge()->color('gray')->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('assignee.name')->label('Assigned')->placeholder('-'),
                TextColumn::make('first_response_due_at')->label('Answer before')->since()->sortable()
                    ->color(fn (Ticket $record) => $record->isOverdue() ? 'danger' : null)
                    ->tooltip(fn (Ticket $record) => $record->first_response_due_at->format('d/m/Y H:i')),
                IconColumn::make('draft')->label('Draft')->state(fn (Ticket $record) => $record->draft !== null)->boolean()->toggleable(),
                TextColumn::make('received_at')->label('Received')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Default "New & Open": the work to do. The "Answered automatically" and "Spam" tabs show
                // their tickets whatever the status (the tab count includes closed ones), so the filter steps aside there.
                SelectFilter::make('status')->multiple()->options(TicketStatus::class)
                    ->default([TicketStatus::New->value, TicketStatus::Open->value])
                    ->query(fn (Builder $query, array $data, $livewire) => in_array($livewire->activeTab ?? null, ['auto', 'spam'], true) || empty($data['values'])
                        ? $query
                        : $query->whereIn('status', $data['values']))
                    ->indicateUsing(fn (array $data, $livewire) => in_array($livewire->activeTab ?? null, ['auto', 'spam'], true) || empty($data['values'])
                        ? null
                        : 'Status: '.collect($data['values'])->map(fn (string $value) => TicketStatus::from($value)->getLabel())->join(' & ')),
                SelectFilter::make('team')->options(SupportTeam::class),
                SelectFilter::make('category')->options(TicketCategory::class),
                TernaryFilter::make('suspicious')->label('Suspicious')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('risk_flags'),
                        false: fn (Builder $query) => $query->whereNull('risk_flags'),
                    ),
                Filter::make('mine')->label('Assigned to me')->query(fn (Builder $query) => $query->where('assigned_to', Auth::id())),
                Filter::make('overdue')->label('Overdue')->query(fn (Builder $query) => $query
                    ->whereIn('status', TicketStatus::needsAnswer())->whereNull('first_responded_at')->where('first_response_due_at', '<', now())),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}

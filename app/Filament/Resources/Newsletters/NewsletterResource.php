<?php

namespace App\Filament\Resources\Newsletters;

use App\Filament\Resources\Newsletters\Pages\CreateNewsletter;
use App\Filament\Resources\Newsletters\Pages\EditNewsletter;
use App\Filament\Resources\Newsletters\Pages\ListNewsletters;
use App\Filament\Resources\Newsletters\Pages\ViewNewsletter;
use App\Models\Newsletter;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Write a newsletter, test it, approve it with a send time. n8n workflow 6 sends it in batches.
 * Replaces the 69 BCC mails every Thursday (~3 hours) and the CC leak risk.
 */
class NewsletterResource extends Resource
{
    protected static ?string $model = Newsletter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'subject';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('subject')->required()->maxLength(150),
                Textarea::make('body')->required()->rows(18)->maxLength(20000)
                    ->helperText('Plain text. [FIRST_NAME] becomes the first name ("there" when it is unknown). The unsubscribe link and the company details are added below it automatically.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Status')->columns(4)->schema([
                TextEntry::make('status')->badge()->color(fn (string $state) => self::statusColor($state)),
                TextEntry::make('kind')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state === Newsletter::RECONFIRM ? 'confirm mail to the old list' : 'newsletter'),
                TextEntry::make('send_at')->label('Send at')->dateTime()->placeholder('not approved yet'),
                TextEntry::make('approver.name')->label('Approved by')->placeholder('-'),
                TextEntry::make('test_sent_at')->label('Test mail sent')->dateTime()->placeholder('not yet'),
                TextEntry::make('recipients')->placeholder('fixed when the send starts'),
                TextEntry::make('sent_count')->label('Sent'),
                TextEntry::make('failed_count')->label('Failed'),
                TextEntry::make('unsubscribes_count')->label('Unsubscribed after it')->state(fn (Newsletter $record) => $record->unsubscribes()->count()),
                TextEntry::make('started_at')->label('Started')->dateTime()->placeholder('-'),
                TextEntry::make('finished_at')->label('Finished')->dateTime()->placeholder('-'),
                TextEntry::make('author.name')->label('Written by')->placeholder('-'),
            ]),
            Section::make('Text')->schema([
                TextEntry::make('subject'),
                TextEntry::make('body')->hiddenLabel()->extraAttributes(['style' => 'white-space: pre-wrap;']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('subject')->searchable()->limit(60),
                TextColumn::make('kind')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state === Newsletter::RECONFIRM ? 'old list: confirm' : 'newsletter'),
                TextColumn::make('status')->badge()->color(fn (string $state) => self::statusColor($state)),
                TextColumn::make('send_at')->label('Send at')->dateTime()->placeholder('-')->sortable(),
                TextColumn::make('recipients')->placeholder('-'),
                TextColumn::make('sent_count')->label('Sent'),
                TextColumn::make('failed_count')->label('Failed')->toggleable(),
                TextColumn::make('unsubscribes_count')->label('Unsubscribed')->counts('unsubscribes'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            Newsletter::SENT => 'success',
            Newsletter::SENDING, Newsletter::SCHEDULED => 'warning',
            Newsletter::CANCELLED => 'danger',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsletters::route('/'),
            'create' => CreateNewsletter::route('/create'),
            'view' => ViewNewsletter::route('/{record}'),
            'edit' => EditNewsletter::route('/{record}/edit'),
        ];
    }
}

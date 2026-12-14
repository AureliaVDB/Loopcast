<?php

namespace App\Filament\Resources\HelpQuestions;

use App\Enums\TicketCategory;
use App\Filament\Resources\HelpQuestions\Pages\ListHelpQuestions;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\HelpQuestion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * What customers asked "Ask LoopCasts" and what it answered, read-only. Useful to spot wrong answers
 * (thumbs down), missing courses (course requests) and questions that keep coming back.
 * The question is stored masked; the customer's name is not shown.
 */
class HelpQuestionResource extends Resource
{
    protected static ?string $model = HelpQuestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Ask LoopCasts';

    protected static ?string $modelLabel = 'question';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Asked')->dateTime()->sortable(),
                TextColumn::make('question')->wrap()->limit(300)->searchable(),
                TextColumn::make('topic')->badge(),
                TextColumn::make('answer')->wrap()->limit(300)->placeholder('(keyword rules, no AI text)')->toggleable(),
                TextColumn::make('course_slugs')->label('Courses shown')->badge()->color('gray')->placeholder('-'),
                TextColumn::make('source')->label('By')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state === HelpQuestion::FROM_AI ? 'AI' : 'rules'),
                IconColumn::make('helpful')->boolean()->placeholder('-'),
                TextColumn::make('ticket.reference')->label('Ticket')->placeholder('-')
                    ->url(fn (HelpQuestion $record) => $record->ticket_id ? TicketResource::getUrl('view', ['record' => $record->ticket_id]) : null),
            ])
            ->filters([
                SelectFilter::make('topic')->options(TicketCategory::class),
                TernaryFilter::make('helpful'),
                TernaryFilter::make('ticket_id')->label('Sent to support')->nullable(),
                SelectFilter::make('source')->label('By')->options([HelpQuestion::FROM_AI => 'AI', HelpQuestion::FROM_RULES => 'rules']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListHelpQuestions::route('/')];
    }
}

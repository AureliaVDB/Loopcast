<?php

namespace App\Filament\Resources\SocialPosts;

use App\Filament\Resources\SocialPosts\Pages\ListSocialPosts;
use App\Models\SocialPost;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Draft posts for new lessons (workflow 4). Human in the loop: nothing is posted from here.
 * Marketing reads and edits each draft, copies it to the platform and marks it as posted.
 */
class SocialPostResource extends Resource
{
    protected static ?string $model = SocialPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Social posts';

    public static function getNavigationBadge(): ?string
    {
        $drafts = SocialPost::where('status', SocialPost::DRAFT)->count();

        return $drafts > 0 ? (string) $drafts : null;
    }

    public static function table(Table $table): Table
    {
        $may = fn (SocialPost $record) => auth()->user()?->can('update', $record) ?? false;

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('video.course'))
            ->columns([
                TextColumn::make('video.title')->label('Lesson')->searchable()->wrap()
                    ->description(fn (SocialPost $record) => $record->video->course->title),
                TextColumn::make('platform')->badge()->formatStateUsing(fn (string $state) => SocialPost::label($state)),
                TextColumn::make('text')->label('Post (click to copy)')->wrap()->limit(400)
                    ->copyable()->copyableState(fn (SocialPost $record) => $record->text)->copyMessage('Copied: paste it on the platform'),
                TextColumn::make('length')->label('Characters')
                    ->state(fn (SocialPost $record) => mb_strlen($record->text).' / '.SocialPost::limit($record->platform))
                    ->color(fn (SocialPost $record) => mb_strlen($record->text) > SocialPost::limit($record->platform) ? 'danger' : 'gray'),
                TextColumn::make('source')->label('Written by')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state, SocialPost $record) => ($state === SocialPost::FROM_AI ? 'AI' : 'standard text').($record->edited ? ', edited' : '')),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    SocialPost::DRAFT => 'warning', SocialPost::POSTED => 'success', default => 'gray',
                }),
                TextColumn::make('posted_at')->label('Posted')->dateTime()->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->default(SocialPost::DRAFT)->options([
                    SocialPost::DRAFT => 'to check', SocialPost::POSTED => 'posted', SocialPost::DISCARDED => 'discarded',
                ]),
                SelectFilter::make('platform')->options(collect(SocialPost::PLATFORMS)->map(fn (array $p) => $p[0])->all()),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (SocialPost $record) => $record->status === SocialPost::DRAFT)
                    ->authorize($may)
                    ->fillForm(fn (SocialPost $record) => ['text' => $record->text])
                    ->schema(fn (SocialPost $record) => [
                        Textarea::make('text')->label(SocialPost::label($record->platform))->required()->rows(10)
                            ->maxLength(SocialPost::limit($record->platform)),
                    ])
                    ->action(function (SocialPost $record, array $data) {
                        $record->update(['text' => trim($data['text']), 'edited' => true]);
                        Notification::make()->success()->title('Saved')->send();
                    }),

                Action::make('posted')->label('Mark as posted')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (SocialPost $record) => $record->status === SocialPost::DRAFT)
                    ->authorize($may)
                    ->requiresConfirmation()
                    ->modalDescription('Only after you pasted it on the platform yourself: the platform does not post anything.')
                    ->action(function (SocialPost $record) {
                        $record->update(['status' => SocialPost::POSTED, 'posted_at' => now(), 'posted_by' => auth()->id()]);
                        Notification::make()->success()->title('Marked as posted')->send();
                    }),

                Action::make('discard')->label('Discard')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (SocialPost $record) => $record->status === SocialPost::DRAFT)
                    ->authorize($may)
                    ->requiresConfirmation()
                    ->action(fn (SocialPost $record) => $record->update(['status' => SocialPost::DISCARDED])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSocialPosts::route('/')];
    }
}

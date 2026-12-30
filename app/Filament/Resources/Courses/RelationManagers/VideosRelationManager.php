<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Models\Video;
use App\Services\Content\LessonPage;
use App\Services\Content\LessonScript;
use App\Services\Content\LessonWriter;
use App\Services\Social\SocialRequests;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Unique;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The lessons of a course: content staff keep titles, order and publish dates right, and can attach the file.
 * A lesson added here starts workflow 4: draft social posts for marketing, from the title and the summary.
 * "Write page from script" lets the lesson writer draft the summary, description, chapters and tools from the
 * lesson script; content staff check the draft and save it.
 */
class VideosRelationManager extends RelationManager
{
    protected static string $relationship = 'videos';

    public function isReadOnly(): bool
    {
        return false;   // content staff edit lessons from the course page too
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('position')->label('Lesson number')->numeric()->minValue(1)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('course_id', $this->getOwnerRecord()->getKey())),
            TextInput::make('title')->required()->maxLength(255),
            Textarea::make('summary')->label('What the lesson shows')->rows(3)->maxLength(1500)->columnSpanFull()
                ->helperText('A few lines in your own words. The social post drafts are written from the title and this text; no customer data here.'),
            ...self::pageFields(),
            TextInput::make('duration_seconds')->label('Duration (seconds)')->numeric()->minValue(0),
            FileUpload::make('storage_path')->label('Video file (MP4, max. 100 MB)')
                ->disk('s3')->directory(fn () => 'videos/'.$this->getOwnerRecord()->getKey())->visibility('private')
                ->acceptedFileTypes(['video/mp4'])->maxSize(102400)->columnSpanFull()
                ->helperText('Stored in the private bucket; viewers get a link that expires after 15 minutes.'),
            DateTimePicker::make('published_at')->label('Published at')
                ->helperText('New lessons go live on Tuesday or Friday.'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->recordTitleAttribute('title')
            ->columns([
                TextColumn::make('position')->label('#')->sortable(),
                TextColumn::make('title')->searchable(),
                TextColumn::make('duration_seconds')->label('Duration')
                    ->formatStateUsing(fn (?int $state) => $state === null ? '-' : sprintf('%d:%02d', intdiv($state, 60), $state % 60)),
                IconColumn::make('has_captions')->label('Captions')->boolean(),
                IconColumn::make('has_file')->label('File')->boolean()->state(fn (Video $record) => $record->storage_path !== null),
                TextColumn::make('published_at')->label('Published')->date()->placeholder('not yet'),
            ])
            ->headerActions([
                CreateAction::make()->after(function (Video $record) {
                    app(SocialRequests::class)->request($record);
                    Notification::make()->success()->title('Lesson added')->body('Marketing gets draft social posts for it in a minute.')->send();
                }),
            ])
            ->recordActions([
                $this->writeFromScriptAction(),
                EditAction::make(),
                Action::make('socialDrafts')->label('Draft social posts')->icon(Heroicon::OutlinedMegaphone)->color('gray')
                    ->authorize(fn (Video $record) => auth()->user()?->can('update', $record) ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('New drafts replace the ones nobody edited yet. Posts that were edited or posted stay.')
                    ->action(function (Video $record) {
                        app(SocialRequests::class)->request($record);
                        Notification::make()->success()->title('Asked for new drafts')->body('They appear under Marketing > Social posts.')->send();
                    }),
            ]);
    }

    /**
     * The lesson page fields, in the lesson form and in the writer's check step.
     *
     * @return list<Field>
     */
    private static function pageFields(): array
    {
        return [
            Textarea::make('description')->label('Description for customers')->rows(3)->maxLength(2000)->columnSpanFull()
                ->helperText('Shown on the lesson page, above the chapters.'),
            Textarea::make('chapters')->label('Chapters, one per line')->rows(5)->columnSpanFull()
                ->formatStateUsing(fn ($state) => is_array($state) ? implode("\n", $state) : $state)
                ->dehydrateStateUsing(fn (?string $state) => LessonPage::lines($state) ?: null)
                ->helperText('In the order they happen in the video. At most 12.'),
            TextInput::make('tools_shown')->label('Tools and versions shown')->maxLength(255)->columnSpanFull()
                ->placeholder('n8n 1.82, Slack')
                ->helperText('Add the version you used: when a tool changes, this shows which lessons to re-record.'),
        ];
    }

    /** Upload or paste the script, check what the writer made of it, save. */
    private function writeFromScriptAction(): Action
    {
        return Action::make('writeFromScript')->label('Write page from script')->icon(Heroicon::OutlinedSparkles)->color('gray')
            ->authorize(fn (Video $record) => auth()->user()?->can('update', $record) ?? false)
            ->modalDescription('Upload the lesson script. You get a draft of the summary, description, chapters and tools to check before saving.')
            ->steps([
                Step::make('Script')->schema([
                    FileUpload::make('script_file')->label('Lesson script (.docx, .txt or .md)')
                        ->storeFiles(false)->maxSize(LessonScript::MAX_UPLOAD_KB)
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'text/plain', 'text/markdown', 'text/x-markdown',
                        ])
                        ->helperText('The SHOW / SAY / DO script. It is read once and not kept.'),
                    Textarea::make('script_text')->label('Or paste the script')->rows(8)->maxLength(LessonScript::MAX_CHARS)
                        ->required(fn (Get $get) => blank($get('script_file')))
                        ->validationMessages(['required' => 'Upload the script, or paste it here.']),
                ])->afterValidation(function (Get $get, Set $set, Video $record) {
                    $page = app(LessonWriter::class)->write($record, $this->scriptText($get('script_file'), (string) $get('script_text')));

                    $set('summary', $page->summary);
                    $set('description', $page->description);
                    $set('chapters', implode("\n", $page->chapters));
                    $set('tools_shown', $page->tools !== '' ? $page->tools : ($record->tools_shown ?? ''));
                    $set('page_source', $page->source);
                }),
                Step::make('Check and save')->schema([
                    Text::make(fn (Get $get) => $get('page_source') === LessonPage::FROM_AI
                        ? 'Written by AI from the script. Read it, change what is not right, then save.'
                        : 'AI is not available now, so this is filled from the script\'s SAY and DO lines. Edit it, then save.')
                        ->color(fn (Get $get) => $get('page_source') === LessonPage::FROM_AI ? 'success' : 'warning'),
                    Hidden::make('page_source'),
                    Textarea::make('summary')->label('What the lesson shows (for staff and the social posts)')->rows(3)->maxLength(1500)->required(),
                    ...self::pageFields(),
                    Toggle::make('redo_social')->label('Ask for new social post drafts with this summary')->default(true)
                        ->helperText('Drafts that marketing edited or posted stay.'),
                ]),
            ])
            ->action(function (array $data, Video $record) {
                $record->update([
                    'summary' => $data['summary'],
                    'description' => $data['description'] ?: null,
                    'chapters' => $data['chapters'] ?: null,
                    'tools_shown' => $data['tools_shown'] ?: null,
                    'page_source' => $data['page_source'] ?: null,
                ]);
                if ($data['redo_social'] ?? false) {
                    app(SocialRequests::class)->request($record);
                }
                Notification::make()->success()->title('Lesson page saved')
                    ->body(($data['redo_social'] ?? false) ? 'Marketing gets new social post drafts in a minute.' : null)->send();
            });
    }

    /** The uploaded file wins over pasted text. */
    private function scriptText(mixed $upload, string $pasted): string
    {
        $file = Arr::first(Arr::wrap($upload));
        if (! $file instanceof TemporaryUploadedFile) {
            return $pasted;
        }

        try {
            return LessonScript::read((string) $file->getRealPath(), $file->getClientOriginalName());
        } catch (InvalidArgumentException $e) {
            Notification::make()->danger()->title('The script could not be read')->body($e->getMessage())->send();

            throw new Halt;
        }
    }
}

<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Models\Video;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * The lessons of a course. Uploading the file to MinIO, transcripts and chapters come with the
 * customer side and the video pipeline; here content staff keep titles, order and publish dates right.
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
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make()]);
    }
}

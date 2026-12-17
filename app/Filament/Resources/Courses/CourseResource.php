<?php

namespace App\Filament\Resources\Courses;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Course;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/** The one course catalogue (replaces course catalogue.xlsx and the hand-made HTML pages). */
class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(255)->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, Set $set, string $operation) {
                        if ($operation === 'create') {
                            $set('slug', Str::slug((string) $state));
                        }
                    }),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash()
                    ->helperText('Part of the web address, filled in from the title. Changing it breaks old links.'),
                Select::make('level')->options(CourseLevel::class)->placeholder('not set yet'),
                Select::make('status')->options(CourseStatus::class)->required()->default(CourseStatus::Draft->value)
                    ->helperText('Customers only see published courses. A draft is visible to admin and content staff only.'),
                DatePicker::make('published_on')->label('Published on'),
                TextInput::make('single_price_cents')->label('Price as a single course (excl. VAT)')
                    ->numeric()->prefix('€')->minValue(0)->step('0.01')->required()->default(39)
                    ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
                    ->dehydrateStateUsing(fn ($state) => (int) round((float) $state * 100)),
                Textarea::make('description')->rows(5)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('title'),
                TextEntry::make('level')->badge()->color('gray')->placeholder('not set'),
                TextEntry::make('status')->badge(),
                TextEntry::make('published_on')->date()->placeholder('-'),
                TextEntry::make('single_price_cents')->label('Single course price')->money('EUR', divideBy: 100),
                TextEntry::make('duration')->label('Total duration')
                    ->state(fn (Course $record) => gmdate('G\h i\m', $record->totalDurationSeconds())),
                TextEntry::make('description')->placeholder('-')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('level')->badge()->color('gray')->placeholder('not set'),
                TextColumn::make('status')->badge(),
                TextColumn::make('videos_count')->counts('videos')->label('Videos')->sortable(),
                TextColumn::make('published_on')->date()->sortable()->placeholder('-'),
                TextColumn::make('single_price_cents')->label('Price')->money('EUR', divideBy: 100)->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(CourseStatus::class),
                SelectFilter::make('level')->options(CourseLevel::class),
                TernaryFilter::make('level_missing')->label('Level missing')
                    ->queries(true: fn (Builder $query) => $query->whereNull('level'), false: fn (Builder $query) => $query->whereNotNull('level'), blank: fn (Builder $query) => $query),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [VideosRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourses::route('/'),
            'create' => CreateCourse::route('/create'),
            'view' => ViewCourse::route('/{record}'),
            'edit' => EditCourse::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources\AutomationRuns;

use App\Enums\AutomationRunStatus;
use App\Filament\Resources\AutomationRuns\Pages\ListAutomationRuns;
use App\Models\AutomationRun;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use UnitEnum;

/** What n8n reported: finished runs and, through the error workflow, every failure. */
class AutomationRunResource extends Resource
{
    protected static ?string $model = AutomationRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 21;

    protected static ?string $navigationLabel = 'Automation runs';

    public static function getNavigationBadge(): ?string
    {
        $errors = AutomationRun::where('status', AutomationRunStatus::Error)->where('created_at', '>=', Carbon::now()->subDay())->count();

        return $errors > 0 ? (string) $errors : null;   // errors in the last 24 hours
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('workflow')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('node')->label('Failed at')->placeholder('-'),
                TextColumn::make('message')->limit(80)->tooltip(fn (AutomationRun $record) => $record->message)->placeholder('-')->wrap(),
                TextColumn::make('event.type')->label('Event')->badge()->color('gray')->placeholder('-'),
                TextColumn::make('execution_id')->label('n8n run')->placeholder('-')
                    ->url(fn (AutomationRun $record) => $record->execution_id ? rtrim((string) config('loopcast.n8n.editor_url'), '/').'/home/executions' : null, shouldOpenInNewTab: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(AutomationRunStatus::class),
                SelectFilter::make('workflow')->options(fn () => AutomationRun::query()->distinct()->orderBy('workflow')->pluck('workflow', 'workflow')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAutomationRuns::route('/')];
    }
}

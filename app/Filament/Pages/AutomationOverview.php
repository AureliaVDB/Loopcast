<?php

namespace App\Filament\Pages;

use App\Filament\Resources\AutomationEvents\AutomationEventResource;
use App\Filament\Resources\AutomationRuns\AutomationRunResource;
use App\Services\Automation\AutomationOverview as Overview;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * What runs by itself, and whether it does: every n8n workflow and every scheduled job on one page.
 * Read-only; it refreshes every 30 seconds. For admin and the developer (automation.view).
 */
class AutomationOverview extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Automation overview';

    protected static ?string $title = 'Automation overview';

    protected string $view = 'filament.pages.automation-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('automation.view') ?? false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $overview = app(Overview::class);

        return [
            'workflows' => $overview->workflows(),
            'jobs' => $overview->scheduledJobs(),
            'outbox' => $overview->outbox(),
            'runsUrl' => AutomationRunResource::getUrl(),
            'eventsUrl' => AutomationEventResource::getUrl(),
            'n8nUrl' => (string) config('loopcast.n8n.editor_url'),
        ];
    }
}

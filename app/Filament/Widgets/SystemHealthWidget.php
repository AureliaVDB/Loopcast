<?php

namespace App\Filament\Widgets;

use App\Services\Monitoring\HealthCheck;
use Filament\Widgets\Widget;

/** The same checks as n8n workflow 7, on the dashboard: for admin and the developer (automation.view). */
class SystemHealthWidget extends Widget
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.system-health';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('automation.view') ?? false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['health' => app(HealthCheck::class)->run()];
    }
}

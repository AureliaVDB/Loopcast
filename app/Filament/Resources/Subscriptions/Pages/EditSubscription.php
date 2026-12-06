<?php

namespace App\Filament\Resources\Subscriptions\Pages;

use App\Filament\Resources\Subscriptions\SubscriptionResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/** No delete button: records are never deleted from the panel (see App\Policies\StaffPolicy). */
class EditSubscription extends EditRecord
{
    protected static string $resource = SubscriptionResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }
}

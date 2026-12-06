<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        activity()->performedOn($this->getRecord())->causedBy(auth()->user())->event('updated')
            ->withProperties(['attributes' => ['roles' => EditUser::roleNames($this->getRecord())]])
            ->log('roles assigned');
    }
}

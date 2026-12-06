<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Role changes are stored in a pivot table, which the model's audit trail does not see,
 * so they are logged here explicitly. No delete button: logins are disabled, not deleted.
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    private array $rolesBefore = [];

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function beforeSave(): void
    {
        $this->rolesBefore = self::roleNames($this->getRecord());
    }

    protected function afterSave(): void
    {
        $user = $this->getRecord();
        $after = self::roleNames($user);

        if ($after !== $this->rolesBefore) {
            activity()->performedOn($user)->causedBy(auth()->user())->event('updated')
                ->withProperties(['old' => ['roles' => $this->rolesBefore], 'attributes' => ['roles' => $after]])
                ->log('roles changed');
        }
    }

    /** @return list<string> */
    public static function roleNames(mixed $user): array
    {
        return $user instanceof User ? $user->roles()->pluck('name')->sort()->values()->all() : [];
    }
}

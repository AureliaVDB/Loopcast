<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Roles (spatie/laravel-permission). Staff roles open the /admin panel. */
enum Role: string implements HasLabel
{
    case Admin = 'admin';
    case Finance = 'finance';
    case Support = 'support';
    case Content = 'content';
    case Marketing = 'marketing';
    case Developer = 'developer';
    case Customer = 'customer';
    case TeamOwner = 'team_owner';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Finance => 'Finance',
            self::Support => 'Support',
            self::Content => 'Content',
            self::Marketing => 'Marketing',
            self::Developer => 'Developer',
            self::Customer => 'Customer',
            self::TeamOwner => 'Team owner',
        };
    }

    /** @return list<self> */
    public static function staff(): array
    {
        return [self::Admin, self::Finance, self::Support, self::Content, self::Marketing, self::Developer];
    }
}

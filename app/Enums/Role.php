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

    /** Parts of the staff panel. Each has a "{area}.view" and a "{area}.manage" permission. */
    public const AREAS = ['customers', 'orders', 'subscriptions', 'invoices', 'payments', 'courses', 'products', 'users', 'audit', 'automation', 'support', 'newsletter', 'social'];

    /**
     * The access matrix: what each role may do in the staff panel. "manage" includes "view".
     * Least privilege: a role only sees customer data when its daily work needs it
     * (content, marketing and the developer never do).
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => array_map(fn (string $area) => "{$area}.manage", self::AREAS),
            self::Finance => ['customers.manage', 'orders.manage', 'subscriptions.view', 'invoices.manage', 'payments.manage', 'products.view', 'courses.view', 'support.manage'],
            self::Support => ['customers.manage', 'orders.view', 'subscriptions.manage', 'invoices.view', 'courses.view', 'support.manage'],
            self::Content => ['courses.manage'],
            self::Marketing => ['courses.view', 'newsletter.manage', 'social.manage'],
            self::Developer => ['courses.view', 'products.view', 'automation.view'],
            self::Customer, self::TeamOwner => [],
        };
    }
}

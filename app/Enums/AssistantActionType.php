<?php

namespace App\Enums;

use App\Models\Invoice;
use App\Models\User;
use Filament\Support\Contracts\HasLabel;

/**
 * What the staff AI assistant may ask for. Small, everyday support tasks only: nothing that moves money,
 * deletes data or mails an address the customer did not give us.
 */
enum AssistantActionType: string implements HasLabel
{
    case ResendInvoice = 'resend_invoice';
    case SendPasswordLink = 'send_password_link';
    case ExtendAccess = 'extend_access';

    public function getLabel(): string
    {
        return match ($this) {
            self::ResendInvoice => 'Send invoice copy',
            self::SendPasswordLink => 'Send password link',
            self::ExtendAccess => 'Extra days of access',
        };
    }

    /** Who may ask for it (through the assistant) and approve it (in the panel): the same people who could do it by hand. */
    public function allows(User $user): bool
    {
        if ($user->disabled_at !== null || ! $user->isStaff()) {
            return false;
        }

        return match ($this) {
            self::ResendInvoice => $user->can('viewAny', Invoice::class),
            self::SendPasswordLink => $user->can('customers.manage'),
            self::ExtendAccess => $user->can('subscriptions.manage'),
        };
    }

    /** @return list<self> */
    public static function allowedFor(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->allows($user)));
    }
}

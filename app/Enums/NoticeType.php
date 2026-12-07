<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The mails of the billing round (App\Services\Billing\BillingRun), decided by Laravel and
 * sent by n8n workflow 2. Each one at most once per invoice.
 */
enum NoticeType: string implements HasLabel
{
    case RenewalInvoice = 'renewal_invoice';   // yearly/team: the renewal invoice, 30 days before the end
    case Renewal14 = 'renewal_14';             // still unpaid 14 days before the end
    case Renewal0 = 'renewal_0';               // still unpaid on the last day
    case MonthlyInvoice = 'monthly_invoice';   // monthly: this month's invoice, on the 1st
    case Overdue7 = 'overdue_7';               // friendly: 7 days past the due date
    case Overdue21 = 'overdue_21';             // firm: 21 days past the due date

    public function getLabel(): string
    {
        return match ($this) {
            self::RenewalInvoice => 'Renewal invoice',
            self::Renewal14 => 'Renewal: 14 days left',
            self::Renewal0 => 'Renewal: last day',
            self::MonthlyInvoice => 'Monthly invoice',
            self::Overdue7 => 'Reminder (7 days overdue)',
            self::Overdue21 => 'Second reminder (21 days overdue)',
        };
    }
}

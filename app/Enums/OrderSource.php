<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where an order came from. */
enum OrderSource: string implements HasLabel
{
    case LegacyImport = 'legacy_import';
    case Webshop = 'webshop';
    case Mail = 'mail';
    case Phone = 'phone';
    case Renewal = 'renewal';   // made by the billing round (App\Services\Billing\BillingRun)
    case Simulation = 'simulation';   // demo:simulate, local only: kept apart in the reports

    public function getLabel(): string
    {
        return match ($this) {
            self::LegacyImport => 'Imported from Excel',
            self::Webshop => 'Webshop checkout',
            self::Mail => 'E-mail (confirmed by staff)',
            self::Phone => 'Phone (entered by staff)',
            self::Renewal => 'Automatic renewal',
            self::Simulation => 'Simulated customer (demo)',
        };
    }
}

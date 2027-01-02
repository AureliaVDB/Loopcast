<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** "What needs me today": each tile only shows for roles that may act on it. */
class WorkQueueWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('payments.view') || $user->can('invoices.view') || $user->can('subscriptions.view'));
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $stats = [];

        if ($user?->can('payments.view')) {
            $stats[] = Stat::make('Payments to review', Payment::whereIn('match_status', [PaymentMatchStatus::Suggested, PaymentMatchStatus::Unmatched])->count())
                ->description('suggested or not linked')
                ->color('warning')
                ->url(PaymentResource::getUrl());
        }

        if ($user?->can('invoices.view')) {
            // Only the invoices the platform chases (the reminders skip old ones). The old invoices
            // from the Excel register that are still open are counted apart; the Revenue page has the full total.
            $overdue = Invoice::whereIn('status', [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid])->where('due_on', '<', today());
            $platform = (clone $overdue)->where('is_legacy', false);
            $old = (clone $overdue)->where('is_legacy', true);
            $oldCount = (clone $old)->count();
            $stats[] = Stat::make('Overdue invoices', (clone $platform)->count())
                ->description(self::eur((clone $platform)->sum('total_cents')).' outstanding'
                    .($oldCount > 0 ? " · plus {$oldCount} old from the Excel register (".self::eur((clone $old)->sum('total_cents')).'), not chased' : ''))
                ->color('danger')
                ->url(InvoiceResource::getUrl());
        }

        if ($user?->can('subscriptions.view')) {
            $stats[] = Stat::make('Ending within 30 days', Subscription::where('status', SubscriptionStatus::Active)->whereBetween('ends_on', [today(), today()->addDays(30)])->count())
                ->description('renewal reminders')
                ->url(SubscriptionResource::getUrl());
            $stats[] = Stat::make('Active subscriptions', Subscription::where('status', SubscriptionStatus::Active)->count());
        }

        return $stats;
    }

    private static function eur(int|float $cents): string
    {
        return '€ '.number_format($cents / 100, 2, ',', '.');
    }
}

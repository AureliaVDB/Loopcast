<?php

namespace App\Filament\Pages;

use App\Models\Invoice;
use App\Models\User;
use App\Services\Invoicing\InvoicePdf;
use App\Services\Reports\AccountantExport;
use App\Services\Reports\RevenueReport;
use App\Support\Quarter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Revenue per quarter and the accountant's ZIP: replaces summing green rows by hand (two people, two totals)
 * and collecting PDFs for the accountant. Finance and admin only.
 */
class Revenue extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.revenue';

    public string $quarter = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('export', Invoice::class) ?? false;
    }

    public function mount(): void
    {
        $this->quarter = Quarter::current()->label();
    }

    public function selectedQuarter(): Quarter
    {
        try {
            return Quarter::parse($this->quarter);
        } catch (InvalidArgumentException) {
            return Quarter::current();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = new RevenueReport($this->selectedQuarter());

        return [
            'quarters' => Quarter::recent(),
            'months' => $report->months(),
            'vatRules' => $report->byVatRule(),
            'checks' => $report->numberChecks(),
            'outstanding' => RevenueReport::outstanding(),
            'recurring' => RevenueReport::recurring(),
            'unfinished' => $this->selectedQuarter()->end()->isFuture(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Download for the accountant')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->authorize(fn () => auth()->user()?->can('export', Invoice::class) ?? false)
                ->requiresConfirmation()
                ->modalHeading(fn () => 'Accountant export '.$this->selectedQuarter()->label())
                ->modalDescription('A ZIP with invoices.csv, payments.csv, summary.txt and the invoice PDFs of this quarter. It holds customer names and VAT numbers: send it to the accountant only.')
                ->modalSubmitActionLabel('Make and download')
                ->action(function (): StreamedResponse {
                    $user = auth()->user();
                    $result = app(AccountantExport::class)->build($this->selectedQuarter(), $user instanceof User ? $user : null);

                    return Storage::disk(InvoicePdf::DISK)->download($result['path'], 'loopcasts-'.$this->selectedQuarter()->label().'.zip');
                }),
        ];
    }
}

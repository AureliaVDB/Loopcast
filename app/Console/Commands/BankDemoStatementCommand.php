<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Writes a KBC-style CSV that pays some open invoices, for a demo of workflow 5. It covers every
 * case of the matcher: structured reference, invoice number with a wrong amount, amount + name
 * without any reference, an unknown payment and a cost. Local and test environments only.
 */
class BankDemoStatementCommand extends Command
{
    protected $signature = 'bank:demo-statement {--paid=3 : how many open invoices to pay with their structured reference}';

    protected $description = 'Write a demo KBC export that pays some open invoices (local only)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Only in the local or testing environment.');

            return self::FAILURE;
        }

        $paid = max(0, (int) $this->option('paid'));
        /** @var Collection<int, Invoice> $open */
        $open = Invoice::query()->where('type', InvoiceType::Invoice)->where('status', InvoiceStatus::Open)
            ->where('is_legacy', false)->whereNotNull('payment_reference')->whereNotNull('billing_name')
            ->orderBy('id')->limit($paid + 2)->get();

        if ($open->count() < $paid + 2) {
            $this->error('Not enough open invoices from the platform. Run `ddev artisan billing:run` first, or buy a plan with bank transfer.');

            return self::FAILURE;
        }

        $account = (string) config('loopcast.company.iban');
        $date = now()->format('d/m/Y');
        $balance = 20000_00 + random_int(0, 9999);
        $rows = [];
        $add = function (int $cents, string $name, string $iban, string $message) use (&$rows, &$balance, $account, $date) {
            $balance += $cents;
            $rows[] = [$account, $date, $this->amount($cents), 'EUR', $name, $iban, $message, $this->amount($balance)];
        };

        foreach ($open->take($paid) as $invoice) {
            $add($invoice->total_cents, (string) $invoice->billing_name, 'BE00 0000 0000 0001', (string) $invoice->payment_reference);
        }
        $wrongAmount = $open[$paid];
        $add($wrongAmount->total_cents - 1000, (string) $wrongAmount->billing_name, 'BE00 0000 0000 0002', "factuur {$wrongAmount->number}");
        $noReference = $open[$paid + 1];
        $add($noReference->total_cents, (string) $noReference->billing_name, 'BE00 0000 0000 0003', 'loopcasts');
        $add(5000, 'Demo Unknown', 'BE00 0000 0000 0004', 'gift');
        $add(-7500, 'Vimeo.com Inc', 'US00 0000 0000 0000', 'Vimeo Pro');

        $dir = storage_path('app/demo');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/kbc-demo-'.now()->format('Ymd-His').'.csv';
        $lines = ['Rekeningnummer;Datum;Bedrag;Munt;Naam tegenpartij;Rekening tegenpartij;Vrije mededeling;Saldo'];
        foreach ($rows as $row) {
            $lines[] = implode(';', $row);
        }
        file_put_contents($path, implode("\r\n", $lines)."\r\n");

        $this->info("Written: {$path}");
        $this->line("{$paid} paid with their reference, 1 with a wrong amount, 1 without reference, 1 unknown payment, 1 cost.");
        $this->line('Upload it in /admin > Finance > Payments > "Upload bank statement".');

        return self::SUCCESS;
    }

    private function amount(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }
}

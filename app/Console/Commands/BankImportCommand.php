<?php

namespace App\Console\Commands;

use App\Models\BankStatement;
use App\Services\Payments\BankStatementImport;
use Illuminate\Console\Command;
use Throwable;

/**
 * Imports uploaded bank statements by hand. Normally n8n workflow 5 starts the import right after
 * the upload; use this when n8n is down. Safe to run again: finished statements are skipped.
 * The result mail is not sent from here: the counts are printed and shown in the panel.
 */
class BankImportCommand extends Command
{
    protected $signature = 'bank:import {statement? : the id of one statement (default: every statement that waits or failed)}';

    protected $description = 'Import uploaded bank statements that n8n has not imported (normally started by n8n)';

    public function handle(BankStatementImport $import): int
    {
        $statements = $this->argument('statement')
            ? BankStatement::whereKey($this->argument('statement'))->get()
            : BankStatement::whereIn('status', [BankStatement::UPLOADED, BankStatement::FAILED])->orderBy('id')->get();

        if ($statements->isEmpty()) {
            $this->info('Nothing to import.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($statements as $statement) {
            try {
                $statement = $import->run($statement);
            } catch (Throwable $e) {
                $failed++;
                $this->error("#{$statement->id} {$statement->file_name}: {$e->getMessage()}");

                continue;
            }
            $this->info("#{$statement->id} {$statement->file_name}: {$statement->status}");
            if ($statement->summary !== null) {
                $this->table(['Count', 'Value'], collect($statement->summary)->map(fn (int $n, string $k) => [str_replace('_', ' ', $k), $n])->values()->all());
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Automation\AutomationTokens;
use Illuminate\Console\Command;

/**
 * A token for trying the API by hand (the Bruno collection in bruno/). It has exactly the abilities of one
 * workflow's token and ends after an hour. n8n's own tokens are not touched.
 */
class AutomationTryTokenCommand extends Command
{
    protected $signature = 'automation:try-token
        {workflow? : one of the workflows in AutomationTokens, for example kpi or support}
        {--minutes=60 : how long the token works (at most 480)}
        {--revoke : end all try-out tokens now}';

    protected $description = 'Make a short-lived API token with one workflow\'s abilities, for Bruno';

    public function handle(AutomationTokens $tokens): int
    {
        if (app()->isProduction()) {
            $this->error('Not on production: try the API on a local copy.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $this->info($tokens->revokeTryTokens().' try-out token(s) ended.');

            return self::SUCCESS;
        }

        $workflow = (string) $this->argument('workflow');
        $workflows = array_keys(AutomationTokens::WORKFLOWS);
        if (! in_array($workflow, $workflows, true)) {
            $this->error('Give a workflow: '.implode(', ', $workflows).'.');

            return self::FAILURE;
        }

        $minutes = (int) $this->option('minutes');
        if ($minutes < 1 || $minutes > 480) {
            $this->error('--minutes must be between 1 and 480.');

            return self::FAILURE;
        }

        $token = $tokens->issueForTrying($workflow, $minutes);

        $this->line('Abilities: '.implode(', ', AutomationTokens::WORKFLOWS[$workflow]));
        $this->line("Works for {$minutes} minutes. Paste it into Bruno as the secret variable \"token\" (it is shown only once):");
        $this->newLine();
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}

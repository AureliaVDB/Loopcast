<?php

namespace App\Console\Commands;

use App\Services\Automation\AutomationTokens;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Issues fresh API tokens for the n8n workflows and writes them, with the webhook secret and
 * the Mailpit SMTP settings, as an n8n credentials file for `n8n import:credentials`.
 * Used by `ddev n8n-setup`, which imports the file and deletes it straight away.
 *
 * Secrets never go to the terminal, to git or to the workflow JSON: only to this short-lived
 * file (mode 600, in a git-ignored folder) and from there into n8n's encrypted credential store.
 */
class AutomationCredentialsCommand extends Command
{
    protected $signature = 'automation:credentials
        {--output= : where to write the n8n credentials file}
        {--write-env : also store a new webhook secret in .env (local setup)}';

    protected $description = 'Issue n8n API tokens and write them as an n8n credentials file';

    /** Fixed n8n credential ids: the workflow JSON in n8n/workflows/ refers to these. */
    public const CREDENTIAL_IDS = [
        'onboarding' => 'lcApiOnboarding1',
        'billing' => 'lcApiBilling0001',
        'bank' => 'lcApiBank0000001',
        'support' => 'lcApiSupport0001',
        'social' => 'lcApiSocial00001',
        'newsletter' => 'lcApiNewsletter1',
        'monitoring' => 'lcApiMonitor0001',
        'errors' => 'lcApiErrors00001',
        'kpi' => 'lcApiKpiReport01',
        'webhook' => 'lcWebhookSecret1',
        'smtp' => 'lcMailpitSmtp001',
    ];

    public function handle(AutomationTokens $tokens): int
    {
        $output = (string) $this->option('output');
        if ($output === '') {
            $this->error('Give --output=<file>. Tokens are never printed.');

            return self::FAILURE;
        }

        $secret = (string) config('loopcast.n8n.webhook_secret');
        if ($this->option('write-env')) {
            $secret = AutomationTokens::newWebhookSecret();
            $this->writeEnv('N8N_WEBHOOK_SECRET', $secret);
        }
        if ($secret === '') {
            $this->error('N8N_WEBHOOK_SECRET is empty. Set it in .env, or use --write-env.');

            return self::FAILURE;
        }

        $credentials = [];
        foreach (array_keys(AutomationTokens::WORKFLOWS) as $workflow) {
            $credentials[] = [
                'id' => self::CREDENTIAL_IDS[$workflow],
                'name' => "LoopCasts API ({$workflow})",
                'type' => 'httpHeaderAuth',
                'data' => ['name' => 'Authorization', 'value' => 'Bearer '.$tokens->issue($workflow)->plainTextToken],
            ];
        }
        $credentials[] = [
            'id' => self::CREDENTIAL_IDS['webhook'],
            'name' => 'LoopCasts webhook secret',
            'type' => 'httpHeaderAuth',
            'data' => ['name' => 'X-Loopcast-Token', 'value' => $secret],
        ];
        $credentials[] = [
            'id' => self::CREDENTIAL_IDS['smtp'],
            'name' => 'Mailpit SMTP',
            'type' => 'smtp',
            'data' => ['user' => '', 'password' => '', 'host' => config('loopcast.n8n.smtp_host'), 'port' => (int) config('loopcast.n8n.smtp_port'), 'secure' => false, 'disableStartTls' => true],
        ];

        File::ensureDirectoryExists(dirname($output), 0700);
        File::put($output, (string) json_encode($credentials, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        chmod($output, 0600);

        $this->info(count($credentials).' credentials written. Import them into n8n, then delete the file.');

        return self::SUCCESS;
    }

    private function writeEnv(string $key, string $value): void
    {
        $path = base_path('.env');
        $env = File::exists($path) ? File::get($path) : '';
        $line = "{$key}={$value}";
        $env = preg_match("/^{$key}=.*$/m", $env) === 1
            ? (string) preg_replace("/^{$key}=.*$/m", $line, $env)
            : rtrim($env, "\n")."\n{$line}\n";
        File::put($path, $env);
        config(['loopcast.n8n.webhook_secret' => $value]);
    }
}

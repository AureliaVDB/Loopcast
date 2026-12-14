<?php

namespace App\Demo;

use App\Demo\Commands\AutomationTryTokenCommand;
use App\Demo\Commands\BankDemoStatementCommand;
use App\Demo\Commands\DemoSimulateCommand;
use App\Demo\Commands\SupportSendTestCommand;

/**
 * The tools in app/Demo exist for trying and showing the platform, not for running it. Their commands are only
 * registered on a local copy and in the tests (AppServiceProvider): on a real server they do not exist.
 * Each command also checks the environment itself, in case one is ever registered by mistake.
 */
final class DemoTools
{
    public const COMMANDS = [
        DemoSimulateCommand::class,         // demo:simulate: simulated customers
        BankDemoStatementCommand::class,    // bank:demo-statement: a demo KBC export
        SupportSendTestCommand::class,      // support:send-test: a mail to support as if a customer wrote it
        AutomationTryTokenCommand::class,   // automation:try-token: a one-hour API token for Bruno
    ];

    public static function allowedIn(string $environment): bool
    {
        return in_array($environment, ['local', 'testing'], true);
    }
}

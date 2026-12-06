<?php

/**
 * Worker for InvoiceNumberConcurrencyTest: a separate PHP process with its own database connection.
 *
 *   php tests/Support/take-invoice-numbers.php <series> <count> <start-at-unix-time> <fail-every>
 *       waits until the start time (so all workers start together), then commits <count> numbers
 *       of <series>, one transaction each, and prints them. Every <fail-every>-th attempt takes a
 *       number and then fails, so its transaction rolls back.
 *   php tests/Support/take-invoice-numbers.php --cleanup <series>
 *       removes the counter of the series again (the test's own transaction cannot see or undo it).
 */

use App\Services\Invoicing\InvoiceNumberer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? '') === '--cleanup') {
    DB::table('invoice_sequences')->where('series', $argv[2])->delete();
    exit(0);
}

[, $series, $count, $startAt, $failEvery] = $argv;
$numberer = $app->make(InvoiceNumberer::class);

time_sleep_until((float) $startAt);

$committed = 0;
$attempt = 0;

while ($committed < (int) $count) {
    $attempt++;

    try {
        $number = DB::transaction(function () use ($numberer, $series, $attempt, $failEvery) {
            $number = $numberer->next($series);
            usleep(random_int(0, 2000));   // the work between taking a number and committing

            if ($attempt % (int) $failEvery === 0) {
                throw new RuntimeException('simulated failure after taking a number');
            }

            return $number;
        });
    } catch (RuntimeException) {
        continue;
    }

    echo $number, PHP_EOL;
    $committed++;
}

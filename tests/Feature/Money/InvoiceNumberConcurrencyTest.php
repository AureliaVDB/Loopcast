<?php

use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * The accountant's rule, tested the hard way: 4 separate processes, each with its own
 * database connection, take invoice numbers from the same series at the same moment.
 * About one attempt in four fails after taking a number. The committed numbers must be
 * exactly 1..N: no number twice, no number missing.
 */
it('hands out gapless, unique numbers to parallel requests, also when some of them fail', function () {
    $series = 'T'.Str::upper(Str::random(8));   // committed by the workers, so kept away from real series
    $workers = 4;
    $perWorker = 40;
    $startAt = microtime(true) + 2.0;          // every worker boots first, then all start together

    $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '', 'DB_DATABASE' => config('database.connections.pgsql.database')];
    $script = base_path('tests/Support/take-invoice-numbers.php');

    try {
        $results = Process::pool(function (Pool $pool) use ($env, $workers, $script, $series, $perWorker, $startAt) {
            foreach (range(1, $workers) as $i) {
                $pool->env($env)->timeout(60)->command([PHP_BINARY, $script, $series, (string) $perWorker, (string) $startAt, '4']);
            }
        })->start()->wait();

        $numbers = [];
        foreach ($results as $result) {
            expect($result->successful())->toBeTrue($result->errorOutput());
            $taken = array_map('intval', array_filter(explode("\n", trim($result->output()))));
            expect($taken)->toHaveCount($perWorker);
            array_push($numbers, ...$taken);
        }

        sort($numbers);
        expect($numbers)->toBe(range(1, $workers * $perWorker));
    } finally {
        Process::env($env)->run([PHP_BINARY, $script, '--cleanup', $series]);
    }
});

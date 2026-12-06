<?php

namespace App\Imports\Support;

use Illuminate\Database\Eloquent\Model;

/** Counts what an updateOrCreate did, so a second run of an import shows "unchanged" instead of "created". */
final class Tally
{
    public static function record(ImportReport $report, string $what, Model $model): void
    {
        $report->count(match (true) {
            $model->wasRecentlyCreated => "{$what} created",
            $model->wasChanged() => "{$what} updated",
            default => "{$what} unchanged",
        });
    }
}

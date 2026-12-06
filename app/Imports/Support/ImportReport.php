<?php

namespace App\Imports\Support;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * What an import did: counters (created, updated, skipped, ...) and findings per row.
 *
 * Findings have a level:
 *  - fixed:  the value was cleaned automatically (date format, country spelling, ...)
 *  - skipped: the row was not imported (duplicate, unreadable e-mail, ...)
 *  - review: imported, but a person should look at it (missing VAT number, gap in the numbering, ...)
 *
 * The console shows counts and a few examples; the full list goes to a CSV in storage/app/private/import-reports
 * (git-ignored: it holds customer data).
 */
final class ImportReport
{
    public const FIXED = 'fixed';

    public const SKIPPED = 'skipped';

    public const REVIEW = 'review';

    /** @var array<string, int> */
    private array $counters = [];

    /** @var list<array{level: string, topic: string, ref: string, detail: string}> */
    private array $findings = [];

    public function __construct(public readonly string $name) {}

    public function count(string $counter, int $by = 1): void
    {
        $this->counters[$counter] = ($this->counters[$counter] ?? 0) + $by;
    }

    public function note(string $level, string $topic, string $ref, string $detail = ''): void
    {
        $this->findings[] = ['level' => $level, 'topic' => $topic, 'ref' => $ref, 'detail' => $detail];
    }

    /** @return array<string, int> */
    public function counters(): array
    {
        return $this->counters;
    }

    public function counter(string $counter): int
    {
        return $this->counters[$counter] ?? 0;
    }

    /** @return list<array{level: string, topic: string, ref: string, detail: string}> */
    public function findings(?string $level = null, ?string $topic = null): array
    {
        return array_values(array_filter(
            $this->findings,
            fn (array $f) => ($level === null || $f['level'] === $level) && ($topic === null || $f['topic'] === $topic),
        ));
    }

    /** Count per level + topic, e.g. ['skipped' => ['duplicate order' => 10]]. */
    public function summary(): array
    {
        $summary = [];

        foreach ($this->findings as $f) {
            $summary[$f['level']][$f['topic']] = ($summary[$f['level']][$f['topic']] ?? 0) + 1;
        }

        return $summary;
    }

    public function render(Command $command, int $examples = 3): void
    {
        $command->newLine();
        $command->info("Import report: {$this->name}");
        $command->table(['Counter', 'Rows'], collect($this->counters)->map(fn ($n, $k) => [$k, $n])->values()->all());

        foreach ([self::SKIPPED, self::REVIEW, self::FIXED] as $level) {
            $topics = $this->summary()[$level] ?? [];

            if ($topics === []) {
                continue;
            }

            $command->line('<comment>'.ucfirst($level).'</comment>');

            foreach ($topics as $topic => $n) {
                $command->line("  {$n} × {$topic}");

                foreach (array_slice($this->findings($level, $topic), 0, $examples) as $f) {
                    $command->line("      {$f['ref']}".($f['detail'] !== '' ? ": {$f['detail']}" : ''));
                }
            }
        }
    }

    /** Writes every finding to a CSV on the private local disk and returns its path. */
    public function save(): string
    {
        $path = 'import-reports/'.now()->format('Y-m-d_His').'_'.$this->name.'.csv';
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['level', 'topic', 'ref', 'detail'], escape: '');

        foreach ($this->findings as $f) {
            fputcsv($handle, array_values($f), escape: '');
        }

        rewind($handle);
        Storage::disk('local')->put($path, (string) stream_get_contents($handle));
        fclose($handle);

        return Storage::disk('local')->path($path);
    }
}

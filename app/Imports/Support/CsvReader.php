<?php

namespace App\Imports\Support;

use Generator;
use RuntimeException;

/** CSV rows as header => value arrays; handles a BOM and Windows-1252 exports. */
final class CsvReader
{
    /**
     * @return Generator<int, array{line: int, raw: string, values: array<string, string>}>
     */
    public static function rows(string $path, string $delimiter = ','): Generator
    {
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new RuntimeException("File not found: {$path}");
        }

        $headers = null;
        $line = 0;

        while (($raw = fgets($handle)) !== false) {
            $line++;
            $raw = rtrim($raw, "\r\n");

            if ($line === 1) {
                $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
            }

            if (! mb_check_encoding($raw, 'UTF-8')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            }

            if (trim($raw) === '') {
                continue;
            }

            $cells = str_getcsv($raw, $delimiter, '"', '');

            if ($headers === null) {
                $headers = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $cells);

                continue;
            }

            $cells = array_pad(array_slice($cells, 0, count($headers)), count($headers), '');

            yield ['line' => $line, 'raw' => $raw, 'values' => array_combine($headers, array_map(fn ($c) => trim((string) $c), $cells))];
        }

        fclose($handle);
    }
}

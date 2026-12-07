<?php

namespace App\Services\Payments;

use App\Imports\Support\CsvReader;
use App\Imports\Support\Normalise;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Reads a KBC CSV export: `;`-separated, comma decimals, Dutch headers
 * (Rekeningnummer;Datum;Bedrag;Munt;Naam tegenpartij;Rekening tegenpartij;Vrije mededeling;Saldo).
 * Used by the upload (workflow 5) and by the one-time legacy import, so both read a file the same way.
 *
 * KBC gives no transaction id, so a line is identified by a hash of the whole line. The running
 * balance makes every line unique, so the same line in two overlapping exports is the same payment.
 */
final class KbcStatement
{
    public const HEADERS = ['rekeningnummer', 'datum', 'bedrag', 'munt', 'naam tegenpartij', 'rekening tegenpartij', 'vrije mededeling', 'saldo'];

    /**
     * Checks the file before anything is stored: a KBC export, of the company's own account.
     *
     * @return ?string what is wrong, or null when the file is fine
     */
    public static function problem(string $path, string $ownIban): ?string
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            return 'The file cannot be read.';
        }
        $header = (string) fgets($handle);
        $first = (string) fgets($handle);
        fclose($handle);

        $header = preg_replace('/^\xEF\xBB\xBF/', '', trim($header)) ?? '';
        $columns = array_map(fn ($h) => mb_strtolower(trim($h)), explode(';', $header));
        if (array_diff(self::HEADERS, $columns) !== []) {
            return 'This is not a KBC export: the columns should be '.implode(';', self::HEADERS).'.';
        }
        if (trim($first) === '') {
            return 'The file has no bank lines.';
        }

        $account = self::normaliseIban(explode(';', $first)[array_search('rekeningnummer', $columns, true)] ?? '');
        if ($account !== self::normaliseIban($ownIban)) {
            return 'This export is not from the LoopCasts business account. Nothing was stored.';
        }

        return null;
    }

    /**
     * One array per line. A line without a readable date or amount comes back with 'skip' set.
     *
     * @return Generator<int, array{line: int, raw: string, hash: string, skip: ?string, date: ?string, date_note: ?string, cents: ?int, currency: string, name: ?string, iban: ?string, message: ?string}>
     */
    public static function lines(string $path, CarbonImmutable $reference): Generator
    {
        foreach (CsvReader::rows($path, ';') as $row) {
            $v = $row['values'];
            $cents = Normalise::cents($v['bedrag'] ?? null);
            [$date, $note] = Normalise::date($v['datum'] ?? null, $reference->year, $reference->addYear());

            yield [
                'line' => $row['line'],
                'raw' => $row['raw'],
                'hash' => sha1($row['raw']),
                'skip' => $cents === null || $date === null ? 'no readable date or amount' : null,
                'date' => $date,
                'date_note' => $note,
                'cents' => $cents,
                'currency' => strtoupper((string) Normalise::text($v['munt'] ?? null) ?: 'EUR'),
                'name' => Normalise::text($v['naam tegenpartij'] ?? null),
                'iban' => Normalise::text($v['rekening tegenpartij'] ?? null),
                'message' => Normalise::text($v['vrije mededeling'] ?? null),
            ];
        }
    }

    private static function normaliseIban(string $iban): string
    {
        return strtoupper(preg_replace('/\s+/', '', $iban) ?? '');
    }
}

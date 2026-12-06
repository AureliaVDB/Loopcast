<?php

namespace App\Imports\Support;

use RuntimeException;

/**
 * Reads the phpMyAdmin export of the old members table without running it:
 * the INSERT tuples are parsed as data, so nothing in the file can execute.
 */
final class LegacyUsersDump
{
    /**
     * @return list<array{id: int, email: string, md5: string, product: ?string, start: ?string, end: ?string, active: bool}>
     */
    public static function read(string $path): array
    {
        $sql = is_file($path) ? file_get_contents($path) : false;

        if ($sql === false) {
            throw new RuntimeException("File not found: {$path}");
        }

        if (! mb_check_encoding($sql, 'UTF-8')) {
            $sql = mb_convert_encoding($sql, 'UTF-8', 'ISO-8859-1');   // the table was latin1
        }

        $value = "(NULL|'(?:[^'\\\\]|\\\\.|'')*')";
        preg_match_all("/\(\s*(\d+)\s*,\s*{$value}\s*,\s*{$value}\s*,\s*{$value}\s*,\s*{$value}\s*,\s*{$value}\s*,\s*'?(\d)'?\s*\)/", $sql, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m) => [
            'id' => (int) $m[1],
            'email' => (string) self::unquote($m[2]),
            'md5' => strtolower((string) self::unquote($m[3])),
            'product' => self::unquote($m[4]),
            'start' => self::unquote($m[5]),
            'end' => self::unquote($m[6]),
            'active' => $m[7] === '1',
        ], $matches);
    }

    private static function unquote(string $value): ?string
    {
        if ($value === 'NULL') {
            return null;
        }

        $text = str_replace(["\\'", "''", '\\\\'], ["'", "'", '\\'], substr($value, 1, -1));

        return trim($text) === '' ? null : $text;
    }
}

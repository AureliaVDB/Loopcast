<?php

namespace App\Imports\Support;

use App\Enums\CourseLevel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Turns the hand-typed values of the old sheets into clean values.
 * Every method that has to guess returns a note, so the import report can say what it changed.
 */
final class Normalise
{
    /** Month abbreviations in Dutch and English ("6 jan", "8 mei", "13 mrt", "24 okt"). */
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mrt' => 3, 'maa' => 3, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5,
        'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /** Trimmed text, or null when empty. */
    public static function text(mixed $value): ?string
    {
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** Lower-case and trimmed; null when it is not a valid e-mail address. */
    public static function email(mixed $value): ?string
    {
        $email = mb_strtolower((string) self::text($value));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * Repairs the typing slips seen in the sheets: "name@@example.com", "name@example,com", spaces.
     * Returns null when the address is still invalid after that.
     */
    public static function repairEmail(mixed $value): ?string
    {
        $email = (string) preg_replace('/\s+/', '', mb_strtolower((string) self::text($value)));
        $email = (string) preg_replace('/@+/', '@', $email);

        if (substr_count($email, '@') === 1) {
            [$local, $domain] = explode('@', $email);
            $email = $local.'@'.str_replace(',', '.', $domain);
        }

        return self::email($email);
    }

    /**
     * A date typed in any of the ways found in the sheets.
     *
     * Day/month is the default (Belgium). A date is read as month/day only when day/month
     * is impossible (04/17/2026) or later than $latest (05/08/2026 in a June export = 8 May).
     *
     * @return array{0: ?CarbonImmutable, 1: ?string} the date and a note when it had to guess
     */
    public static function date(mixed $value, int $defaultYear, CarbonImmutable $latest): array
    {
        $value = $value instanceof RichText ? $value->getPlainText() : $value;

        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d{5}(\.\d+)?$/', trim($value)))) {
            return [CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay(), null];
        }

        $text = mb_strtolower(trim((string) $value));

        if ($text === '' || $text === '?') {
            return [null, 'empty date'];
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return [CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3]), null];
        }

        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', $text, $m)) {
            $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
            [$a, $b] = [(int) $m[1], (int) $m[2]];

            $dayMonth = checkdate($b, $a, $year) ? CarbonImmutable::create($year, $b, $a) : null;
            $monthDay = checkdate($a, $b, $year) ? CarbonImmutable::create($year, $a, $b) : null;

            if ($dayMonth !== null && $dayMonth->lte($latest)) {
                return [$dayMonth, null];
            }

            if ($monthDay !== null && $monthDay->lte($latest)) {
                return [$monthDay, "read \"{$text}\" as month/day: {$monthDay->toDateString()}"];
            }

            return $dayMonth !== null
                ? [$dayMonth, "\"{$text}\" is later than the export date"]
                : [null, "unreadable date \"{$text}\""];
        }

        if (preg_match('/^(\d{1,2})\s*([a-z]{3})[a-z]*\.?(?:\s+(\d{4}))?$/', $text, $m) && isset(self::MONTHS[$m[2]])) {
            $year = isset($m[3]) ? (int) $m[3] : $defaultYear;

            if (checkdate(self::MONTHS[$m[2]], (int) $m[1], $year)) {
                $date = CarbonImmutable::create($year, self::MONTHS[$m[2]], (int) $m[1]);

                return [$date, isset($m[3]) ? null : "\"{$text}\" has no year, assumed {$year}"];
            }
        }

        return [null, "unreadable date \"{$text}\""];
    }

    /** Euro amount to cents: 149, 3.15, "149,00", "€ 149", "149.00", "-31,29", "1.234,50". */
    public static function cents(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 100);
        }

        $text = str_replace(['€', 'EUR', ' ', "\u{00A0}"], '', (string) self::text($value));

        if ($text === '') {
            return null;
        }

        if (str_contains($text, ',')) {
            $text = str_replace(['.', ','], ['', '.'], $text);    // Belgian notation: 1.234,50
        }

        return is_numeric($text) ? (int) round((float) $text * 100) : null;
    }

    /** A plain whole number, also when typed as text ("12"). */
    public static function integer(mixed $value): ?int
    {
        $text = (string) self::text($value);

        return preg_match('/^\d+$/', $text) ? (int) $text : null;
    }

    /** "1h20", "1h 15", "55 min", "52min", "1:45:00", "68" (minutes) to seconds; null for "?" or empty. */
    public static function durationSeconds(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 60);
        }

        $text = mb_strtolower((string) self::text($value));

        return match (true) {
            (bool) preg_match('/^(\d+):(\d{2}):(\d{2})$/', $text, $m) => (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3],
            (bool) preg_match('/^(\d+)\s*h\s*(\d{1,2})?$/', $text, $m) => (int) $m[1] * 3600 + (int) ($m[2] ?? 0) * 60,
            (bool) preg_match('/^(\d+)\s*(min)?$/', $text, $m) => (int) $m[1] * 60,
            default => null,
        };
    }

    /** beginner / intermediate / advanced plus the synonyms in the catalogue; null when empty or unknown. */
    public static function level(mixed $value): ?CourseLevel
    {
        return match (mb_strtolower((string) self::text($value))) {
            'beginner', 'easy', 'basic' => CourseLevel::Beginner,
            'intermediate', 'medium' => CourseLevel::Intermediate,
            'advanced', 'expert' => CourseLevel::Advanced,
            default => null,
        };
    }

    /** Lower-case ASCII with single spaces, for comparing names ("JULIE LAMBERT" = "Julie  Lambert"). */
    public static function name(?string $value): string
    {
        return (string) preg_replace('/\s+/', ' ', trim(mb_strtolower(Str::ascii((string) $value))));
    }
}

<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** A calendar quarter, written "2026-Q4": the period the accountant and the VAT return work with. */
final readonly class Quarter
{
    public function __construct(public int $year, public int $number)
    {
        if ($number < 1 || $number > 4 || $year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('A quarter looks like 2026-Q4.');
        }
    }

    public static function parse(string $value): self
    {
        if (preg_match('/^(\d{4})-Q([1-4])$/i', trim($value), $m) !== 1) {
            throw new InvalidArgumentException('A quarter looks like 2026-Q4.');
        }

        return new self((int) $m[1], (int) $m[2]);
    }

    public static function containing(CarbonImmutable $date): self
    {
        return new self($date->year, $date->quarter);
    }

    public static function current(): self
    {
        return self::containing(CarbonImmutable::today());
    }

    /** The last finished quarter: the one the accountant asks for. */
    public static function previous(): self
    {
        return self::containing(CarbonImmutable::today()->startOfQuarter()->subDay());
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, ($this->number - 1) * 3 + 1, 1)->startOfDay();
    }

    public function end(): CarbonImmutable
    {
        return $this->start()->endOfQuarter()->startOfDay();
    }

    /** @return list<CarbonImmutable> the first day of each month */
    public function months(): array
    {
        return [$this->start(), $this->start()->addMonth(), $this->start()->addMonths(2)];
    }

    public function label(): string
    {
        return "{$this->year}-Q{$this->number}";
    }

    /**
     * The quarters to choose from, newest first.
     *
     * @return list<self>
     */
    public static function recent(int $count = 8): array
    {
        $quarters = [];
        $date = CarbonImmutable::today()->startOfQuarter();
        for ($i = 0; $i < $count; $i++) {
            $quarters[] = self::containing($date);
            $date = $date->subMonths(3);
        }

        return $quarters;
    }
}

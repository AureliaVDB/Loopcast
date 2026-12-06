<?php

namespace App\Imports\Support;

use Generator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Reads the old Excel sheets including what was only stored as formatting:
 * the cell fill colour (order status, paid status) and cell comments (team seats).
 */
final class SheetReader
{
    /**
     * @return Generator<int, array{row: int, values: array<string, mixed>, fill: ?string, comments: array<string, string>}>
     */
    public static function rows(string $path, ?string $sheet = null): Generator
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }

        $book = IOFactory::load($path);
        $ws = $sheet === null ? $book->getSheet(0) : $book->getSheetByName($sheet);

        if (! $ws instanceof Worksheet) {
            throw new RuntimeException("Sheet \"{$sheet}\" not found in {$path}");
        }

        $headers = [];

        foreach ($ws->getRowIterator(1, 1)->current()->getCellIterator() as $cell) {
            $name = mb_strtolower(trim((string) self::raw($cell->getValue())));

            if ($name !== '') {
                $headers[$cell->getColumn()] = $name;
            }
        }

        $last = $ws->getHighestDataRow();

        for ($r = 2; $r <= $last; $r++) {
            $values = [];
            $comments = [];
            $fill = null;

            foreach ($headers as $col => $name) {
                $coordinate = $col.$r;
                $values[$name] = self::raw($ws->getCell($coordinate)->getValue());

                $style = $ws->getStyle($coordinate)->getFill();

                if ($fill === null && $style->getFillType() !== null && $style->getFillType() !== 'none') {
                    $fill = strtoupper($style->getStartColor()->getRGB());
                }

                if ($ws->getComments() !== [] && isset($ws->getComments()[$coordinate])) {
                    $comments[$name] = trim($ws->getComment($coordinate)->getText()->getPlainText());
                }
            }

            if (array_filter($values, fn ($v) => $v !== null && $v !== '') === []) {
                continue;
            }

            yield ['row' => $r, 'values' => $values, 'fill' => $fill, 'comments' => $comments];
        }

        $book->disconnectWorksheets();
    }

    private static function raw(mixed $value): mixed
    {
        return $value instanceof RichText ? $value->getPlainText() : $value;
    }
}

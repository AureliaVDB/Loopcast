<?php

namespace App\Services\Content;

use InvalidArgumentException;
use ZipArchive;

/**
 * The plain text of a lesson script that content staff upload (.docx, .txt or .md).
 * The file is read once for the lesson writer and never stored.
 */
final class LessonScript
{
    public const MAX_UPLOAD_KB = 2048;

    /** What is sent to the model at most: a 10-minute lesson script is about 1,500 words. */
    public const MAX_CHARS = 20000;

    private const MAX_XML_BYTES = 10 * 1024 * 1024;

    /** @throws InvalidArgumentException with a message for the person who uploaded the file */
    public static function read(string $path, string $filename): string
    {
        $text = match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'docx' => self::docx($path),
            'txt', 'md' => (string) file_get_contents($path, length: self::MAX_UPLOAD_KB * 1024),
            default => throw new InvalidArgumentException('Upload a .docx, .txt or .md file.'),
        };

        $text = self::clean($text);
        if ($text === '') {
            throw new InvalidArgumentException('The file has no text in it.');
        }

        return $text;
    }

    /** UTF-8, no control characters, at most one empty line in a row. */
    public static function clean(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');   // a .txt saved by an old Notepad
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[^\P{C}\n\t]/u', '', $text);
        $text = (string) preg_replace("/[ \t]+\n/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    private static function docx(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('This .docx file could not be opened.');
        }

        try {
            $stat = $zip->statName('word/document.xml');
            if ($stat === false) {
                throw new InvalidArgumentException('This is not a Word document.');
            }
            if ($stat['size'] > self::MAX_XML_BYTES) {   // a "zip bomb" would unpack to gigabytes
                throw new InvalidArgumentException('This document is too large for a lesson script.');
            }
            $xml = (string) $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }

        // Only the text between the tags is needed, so no XML parser: a regex can't be tricked into
        // loading outside files (XXE), whatever the document contains.
        $xml = str_replace('<w:tab/>', "\t", $xml);
        $xml = (string) preg_replace('~<w:br\b[^>]*/>|</w:p>~', "\n", $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

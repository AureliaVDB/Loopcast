<?php

namespace App\Imports;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Imports\Support\CsvReader;
use App\Imports\Support\ImportReport;
use App\Imports\Support\Normalise;
use App\Imports\Support\SheetReader;
use App\Imports\Support\Tally;
use App\Models\Course;
use App\Models\Video;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * course catalogue.xlsx + the Vimeo export -> courses and videos.
 *
 * The catalogue gives title, level, status, publish date and price; the Vimeo export gives the
 * real videos and durations. Where the two disagree (number of videos, total duration) the
 * videos win and the course is listed for review: that is the "site and Excel disagree" problem.
 */
final class CatalogueImporter
{
    public const CATALOGUE = 'Courses/course catalogue.xlsx';

    public const VIMEO = 'Courses/vimeo export 2026-06-30.csv';

    public function __construct(private ImportReport $report, private CarbonImmutable $snapshot) {}

    public function run(string $dir): void
    {
        $videos = $this->readVimeo($dir.'/'.self::VIMEO);
        $this->importCourses($dir.'/'.self::CATALOGUE, $videos);
        $this->importVideos($videos);
    }

    /** @return array<string, list<array<string, string>>> Vimeo rows grouped by course slug */
    private function readVimeo(string $path): array
    {
        $bySlug = [];

        foreach (CsvReader::rows($path) as $row) {
            $bySlug[Str::slug($row['values']['folder'])][] = $row['values'] + ['_line' => (string) $row['line']];
        }

        return $bySlug;
    }

    /** @param array<string, list<array<string, string>>> $videos */
    private function importCourses(string $path, array $videos): void
    {
        $seen = [];

        foreach (SheetReader::rows($path) as $row) {
            $v = $row['values'];
            $ref = "catalogue row {$row['row']}";
            $title = Normalise::text($v['title'] ?? null);

            if ($title === null) {
                $this->report->note(ImportReport::SKIPPED, 'course without a title', $ref);

                continue;
            }

            $slug = Str::slug($title);

            if (isset($seen[$slug])) {
                $this->report->note(ImportReport::SKIPPED, 'course listed twice', $ref, "same title as row {$seen[$slug]}");

                continue;
            }

            $seen[$slug] = $row['row'];
            $ref = "{$ref} ({$title})";

            $level = $this->level($v['level'] ?? null, $ref);
            $status = $this->status($v['status'] ?? null, $ref);
            $published = $this->publishedOn($v['published'] ?? null, $videos[$slug] ?? [], $ref);
            $price = $this->price($v['single_price'] ?? null, $level, $ref);

            $this->compareWithVimeo($v, $videos[$slug] ?? [], $status, $ref);

            $course = Course::updateOrCreate(['slug' => $slug], [
                'title' => $title,
                'level' => $level,
                'status' => $status,
                'published_on' => $published,
                'single_price_cents' => $price,
            ]);

            Tally::record($this->report, 'courses', $course);
        }
    }

    private function level(mixed $raw, string $ref): ?CourseLevel
    {
        $level = Normalise::level($raw);
        $text = Normalise::text($raw);

        if ($level === null) {
            $this->report->note(ImportReport::REVIEW, 'course level missing or unknown', $ref, $text === null ? 'empty' : "\"{$text}\"");
        } elseif ($text !== $level->value) {
            $this->report->note(ImportReport::FIXED, 'course level synonym', $ref, "\"{$text}\" -> {$level->value}");
        }

        return $level;
    }

    private function status(mixed $raw, string $ref): CourseStatus
    {
        return match (mb_strtolower((string) Normalise::text($raw))) {
            'live' => CourseStatus::Published,
            'retired' => CourseStatus::Archived,
            'draft' => CourseStatus::Draft,
            default => tap(CourseStatus::Draft, fn () => $this->report->note(ImportReport::REVIEW, 'course status unknown, set to draft', $ref, (string) Normalise::text($raw))),
        };
    }

    /** @param list<array<string, string>> $videos */
    private function publishedOn(mixed $raw, array $videos, string $ref): ?CarbonImmutable
    {
        if (Normalise::text($raw) === null) {
            return $this->firstUpload($videos, $ref, 'no publish date');
        }

        [$date, $note] = Normalise::date($raw, $this->snapshot->year, $this->snapshot);

        if ($date === null || ($note !== null && str_contains($note, 'no year'))) {
            return $this->firstUpload($videos, $ref, $note ?? 'unreadable publish date') ?? $date;
        }

        if ($note !== null) {
            $this->report->note(ImportReport::FIXED, 'publish date format', $ref, $note);
        }

        return $date;
    }

    /** @param list<array<string, string>> $videos */
    private function firstUpload(array $videos, string $ref, string $why): ?CarbonImmutable
    {
        $first = collect($videos)->pluck('uploaded')->filter()->sort()->first();

        if ($first === null) {
            $this->report->note(ImportReport::REVIEW, 'publish date unknown', $ref, $why);

            return null;
        }

        $this->report->note(ImportReport::FIXED, 'publish date taken from first Vimeo upload', $ref, "{$why}; first upload {$first}");

        return CarbonImmutable::parse($first);
    }

    private function price(mixed $raw, ?CourseLevel $level, string $ref): int
    {
        $cents = Normalise::cents($raw);

        if ($cents !== null) {
            return $cents;
        }

        // Handbook: single courses are €39, some advanced courses €49.
        $cents = $level === CourseLevel::Advanced ? 4900 : 3900;
        $this->report->note(ImportReport::REVIEW, 'course price missing, handbook price used', $ref, '€'.($cents / 100));

        return $cents;
    }

    /**
     * @param  array<string, mixed>  $v
     * @param  list<array<string, string>>  $videos
     */
    private function compareWithVimeo(array $v, array $videos, CourseStatus $status, string $ref): void
    {
        if ($videos === []) {
            if ($status === CourseStatus::Published) {
                $this->report->note(ImportReport::REVIEW, 'published course without videos on Vimeo', $ref);
            }

            return;
        }

        $listed = Normalise::integer($v['videos'] ?? null);

        if ($listed !== null && $listed !== count($videos)) {
            $this->report->note(ImportReport::REVIEW, 'video count differs from Vimeo', $ref, "catalogue {$listed}, Vimeo ".count($videos));
        }

        $listedSeconds = Normalise::durationSeconds($v['total_duration'] ?? null);
        $realSeconds = array_sum(array_map(fn ($video) => (int) $video['duration_seconds'], $videos));

        if ($listedSeconds === null) {
            $this->report->note(ImportReport::FIXED, 'total duration unreadable, computed from videos', $ref, '"'.Normalise::text($v['total_duration'] ?? null).'"');
        } elseif (abs($listedSeconds - $realSeconds) > max(300, $realSeconds * 0.1)) {
            $this->report->note(ImportReport::REVIEW, 'total duration differs from Vimeo by more than 10%', $ref, sprintf('catalogue %d min, Vimeo %d min', $listedSeconds / 60, $realSeconds / 60));
        }
    }

    /** @param array<string, list<array<string, string>>> $videos */
    private function importVideos(array $videos): void
    {
        $courses = Course::pluck('id', 'slug');

        foreach ($videos as $slug => $rows) {
            $courseId = $courses[$slug] ?? null;

            if ($courseId === null) {
                foreach ($rows as $row) {
                    $this->report->note(ImportReport::SKIPPED, 'Vimeo video in a folder that is not in the catalogue', "Vimeo line {$row['_line']}", $row['folder']);
                }

                continue;
            }

            $positions = [];

            foreach ($rows as $row) {
                $ref = "Vimeo line {$row['_line']} ({$row['title']})";
                $position = preg_match('/(\d+)\s*$/', $row['title'], $m) ? (int) $m[1] : count($positions) + 1;

                if (isset($positions[$position])) {
                    $this->report->note(ImportReport::SKIPPED, 'two Vimeo videos with the same lesson number', $ref, "lesson {$position}");

                    continue;
                }

                $positions[$position] = true;

                if ($row['privacy'] !== 'disable') {
                    $this->report->note(ImportReport::REVIEW, 'video not private on Vimeo', $ref, "privacy \"{$row['privacy']}\": anyone with the link can watch");
                }

                $video = Video::updateOrCreate(['legacy_vimeo_id' => $row['video_id']], [
                    'course_id' => $courseId,
                    'position' => $position,
                    'title' => $row['title'],
                    'duration_seconds' => Normalise::integer($row['duration_seconds']),
                    'has_captions' => strtolower($row['has_captions']) === 'true',
                    'published_at' => Normalise::text($row['uploaded']) === null ? null : CarbonImmutable::parse($row['uploaded']),
                ]);

                Tally::record($this->report, 'videos', $video);
            }
        }

        $this->report->count('videos without captions', Video::where('has_captions', false)->count());
    }
}

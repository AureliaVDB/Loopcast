<?php

namespace App\Mcp\Tools;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\User;
use App\Models\Video;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Search the published courses and lessons (full-text search, English), for "which video explains X?". Returns titles, levels and links to the course pages.')]
class SearchCourses extends StaffTool
{
    protected string $name = 'search_courses';

    protected function allowed(User $user): bool
    {
        return $user->can('viewAny', Course::class);
    }

    protected function answer(Request $request, User $user): Response
    {
        $q = trim((string) $request->validate(['query' => ['required', 'string', 'min:2', 'max:100']])['query']);
        $match = "search_vector @@ websearch_to_tsquery('english', ?)";
        $rank = "ts_rank(search_vector, websearch_to_tsquery('english', ?)) DESC";

        $courses = Course::query()->where('status', CourseStatus::Published)
            ->whereRaw($match, [$q])->orderByRaw($rank, [$q])->limit(5)->get();
        $videos = Video::query()->with('course')
            ->whereHas('course', fn (Builder $c) => $c->where('status', CourseStatus::Published))
            ->whereRaw($match, [$q])->orderByRaw($rank, [$q])->limit(10)->get();

        return Response::json([
            'courses' => $courses->map(fn (Course $c) => [
                'title' => $c->title,
                'level' => $c->level?->value,
                'url' => route('courses.show', $c),
            ])->all(),
            'lessons' => $videos->map(fn (Video $v) => [
                'title' => $v->title,
                'course' => $v->course->title,
                'url' => route('courses.show', $v->course),
            ])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('What the lesson should explain, e.g. "webhooks" or "cron job".')->min(2)->max(100)->required(),
        ];
    }
}

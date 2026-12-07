<?php

namespace App\Http\Controllers\Api;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Published courses (public information only), e.g. for "start here" suggestions in a mail. */
class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'level' => ['nullable', Rule::enum(CourseLevel::class)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $courses = Course::where('status', CourseStatus::Published)
            ->when($data['level'] ?? null, fn ($query, $level) => $query->where('level', $level))
            ->withCount('videos')
            ->orderByDesc('published_on')->orderBy('id')
            ->limit($data['limit'] ?? 5)
            ->get()
            ->map(fn (Course $course) => [
                'title' => $course->title,
                'level' => $course->level?->value,
                'videos' => $course->videos_count,
                'url' => route('courses.show', $course),
            ]);

        return response()->json(['data' => $courses]);
    }
}

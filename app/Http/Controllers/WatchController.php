<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\Access\Access;
use App\Services\Access\VideoUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The player. Access is checked on every page; the video link itself expires after 15 minutes. */
class WatchController extends Controller
{
    public function show(Request $request, Course $course, int $position, Access $access, VideoUrls $urls): View|RedirectResponse
    {
        if (! $access->canWatch($request->user(), $course)) {
            return redirect()->route('courses.show', $course)
                ->with('status', 'Your account has no access to this course. Choose a plan or buy the course to watch it.');
        }

        $videos = $course->videos()->orderBy('position')->get();
        $video = $videos->firstWhere('position', $position);
        abort_if($video === null, 404);

        return view('site.watch', [
            'course' => $course,
            'video' => $video,
            'videos' => $videos,
            'src' => $urls->temporaryUrl($video),
            'previous' => $videos->where('position', '<', $position)->last(),
            'next' => $videos->firstWhere(fn ($v) => $v->position > $position),
        ]);
    }
}

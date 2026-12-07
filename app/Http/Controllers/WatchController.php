<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\VideoProgress;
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

        $progress = VideoProgress::where('user_id', $request->user()?->id)->whereIn('video_id', $videos->pluck('id'))->get()->keyBy('video_id');
        $current = $progress->get($video->id);

        return view('site.watch', [
            'course' => $course,
            'progress' => $progress,
            // Resume where the viewer stopped, unless the video was finished (then start again).
            'startAt' => $current !== null && $current->completed_at === null ? $current->position_seconds : 0,
            'video' => $video,
            'videos' => $videos,
            'src' => $urls->temporaryUrl($video),
            'previous' => $videos->where('position', '<', $position)->last(),
            'next' => $videos->firstWhere(fn ($v) => $v->position > $position),
        ]);
    }
}

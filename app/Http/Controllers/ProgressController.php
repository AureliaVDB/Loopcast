<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Video;
use App\Models\VideoProgress;
use App\Services\Access\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The player reports where the viewer is (every 15 seconds, on pause and at the end).
 * Only for videos the viewer may watch; the position is capped to the video's length.
 * A finished video stays finished when it is watched again.
 */
class ProgressController extends Controller
{
    public function store(Request $request, Access $access): JsonResponse
    {
        $data = $request->validate([
            'video_id' => ['required', 'integer'],
            'position' => ['required', 'integer', 'min:0', 'max:86400'],
            'ended' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $video = Video::with('course')->find($data['video_id']);

        if ($video === null || ! $access->canWatch($user, $video->course)) {
            return response()->json(['message' => 'Not found.'], 404);   // same answer: no probing for video ids
        }

        $position = $video->duration_seconds ? min($data['position'], $video->duration_seconds) : $data['position'];
        $finished = ($data['ended'] ?? false) || ($video->duration_seconds && $position >= 0.9 * $video->duration_seconds);

        $progress = VideoProgress::firstOrNew(['user_id' => $user->id, 'video_id' => $video->id]);
        $progress->position_seconds = $position;
        if ($finished && $progress->completed_at === null) {
            $progress->completed_at = now();
        }
        $progress->save();

        return response()->json(['position' => $progress->position_seconds, 'completed' => $progress->completed_at !== null]);
    }
}

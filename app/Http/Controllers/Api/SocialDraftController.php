<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutomationEvent;
use App\Models\SocialPost;
use App\Models\Video;
use App\Services\Social\SocialDrafter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/social/drafts (ability social:draft): n8n workflow 4 passes on the `video.uploaded`
 * event, and Laravel drafts the posts for that lesson. The answer holds the counts and the mail
 * for marketing; the texts stay in the panel. Safe to call twice: the second call returns the same drafts.
 */
class SocialDraftController extends Controller
{
    public function store(Request $request, SocialDrafter $drafter): JsonResponse
    {
        $data = $request->validate(['event' => ['required', 'uuid']]);

        $event = AutomationEvent::where('uuid', $data['event'])->where('type', 'video.uploaded')->first();
        $video = $event?->subject;
        if (! $video instanceof Video) {
            return response()->json(['message' => 'No lesson for this event.'], 404);
        }

        set_time_limit(180);   // the writing model can take a while
        $posts = $drafter->draft($video, $event);
        $event->update(['processed_at' => now()]);

        $byAi = $posts->where('source', SocialPost::FROM_AI)->count();
        $platforms = $posts->map(fn (SocialPost $p) => SocialPost::label($p->platform))->join(', ');
        $text = "Draft posts for the new lesson \"{$video->title}\" ({$video->course->title}) are ready: {$platforms}.\n\n"
            .($byAi === $posts->count() ? 'All were written by the AI.' : "{$byAi} written by the AI, the rest from the standard text.")
            ." Read and edit them, copy each one to its platform, and mark it as posted:\n"
            .url('/admin/social-posts');

        return response()->json([
            'video_id' => $video->id,
            'drafts' => $posts->count(),
            'by_ai' => $byAi,
            'mail' => ['subject' => "Social posts to check: {$video->title}", 'text' => $text],
        ]);
    }
}

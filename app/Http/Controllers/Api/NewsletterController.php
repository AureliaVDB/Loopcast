<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Newsletter\NewsletterSender;
use Illuminate\Http\JsonResponse;

/**
 * n8n workflow 6 (newsletter), once a minute:
 *   POST /api/newsletters/send-batch   newsletter:send
 *
 * Answers: idle (nothing due), busy (the previous batch still runs), sending, finished (with the
 * summary mail for marketing), or error (503: the mail server refused; n8n's error workflow alerts).
 * Laravel builds and sends the mails itself: each one carries a personal unsubscribe link and the
 * List-Unsubscribe headers, which the n8n mail node cannot set, and the links never pass through n8n.
 */
class NewsletterController extends Controller
{
    public function sendBatch(NewsletterSender $sender): JsonResponse
    {
        $result = $sender->sendBatch();

        return response()->json($result, ($result['status'] ?? null) === 'error' ? 503 : 200);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Support\InboundMail;
use App\Services\Support\SupportTriage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * POST /api/support/inbound (ability tickets:ingest): n8n workflow 3 hands over one mail
 * from the support mailbox. The answer says what happened (created, threaded, duplicate,
 * ignored) without any customer data, so n8n can mark the mail as read.
 *
 * Safe to call twice with the same mail: the Message-ID makes it a duplicate.
 */
class SupportInboundController extends Controller
{
    public function store(Request $request, SupportTriage $triage): JsonResponse
    {
        $data = $request->validate([
            'message_id' => ['required', 'string', 'max:998'],
            'from' => ['required', 'string', 'max:320'],
            'from_name' => ['nullable', 'string', 'max:300'],
            'subject' => ['nullable', 'string', 'max:998'],
            'text' => ['nullable', 'string', 'max:200000'],
            'date' => ['nullable', 'date'],
            'in_reply_to' => ['nullable', 'string', 'max:998'],
            'references' => ['nullable', 'string', 'max:10000'],
            'auto_submitted' => ['nullable', 'string', 'max:100'],
        ]);

        $messageId = InboundMail::normaliseMessageId($data['message_id']);
        if ($messageId === null) {
            return response()->json(['message' => 'message_id is empty.'], 422);
        }

        $date = isset($data['date']) ? Carbon::parse($data['date']) : now();
        $mail = new InboundMail(
            messageId: $messageId,
            fromEmail: $data['from'],
            fromName: $data['from_name'] ?? null,
            subject: $data['subject'] ?? '',
            body: $data['text'] ?? '',
            receivedAt: $date->isFuture() ? now() : $date,   // a sender cannot push the deadline
            inReplyTo: InboundMail::normaliseMessageId($data['in_reply_to'] ?? null),
            references: InboundMail::parseReferences($data['references'] ?? null),
            // "Auto-Submitted: no" is a normal mail; anything else (auto-replied, auto-generated) is a robot
            autoSubmitted: ! in_array(Str::lower(trim($data['auto_submitted'] ?? 'no')), ['', 'no'], true),
        );

        $result = $triage->ingest($mail);

        return response()->json($result->toArray(), $result->outcome === 'created' ? 201 : 200);
    }
}

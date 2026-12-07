<?php

namespace App\Http\Controllers\Api;

use App\Enums\AutomationRunStatus;
use App\Http\Controllers\Controller;
use App\Models\AutomationEvent;
use App\Models\AutomationRun;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * n8n reports how a run ended: workflows at their last step ("success"), the error workflow
 * for any failure ("error"). Failures are shown in the panel and written to the error log.
 */
class AutomationRunController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workflow' => ['required', 'string', 'max:100'],
            'execution_id' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::enum(AutomationRunStatus::class)],
            'event' => ['nullable', 'uuid'],
            'node' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $event = isset($data['event']) ? AutomationEvent::where('uuid', $data['event'])->first() : null;
        $status = AutomationRunStatus::from($data['status']);

        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        $run = AutomationRun::create([
            'workflow' => $data['workflow'],
            'execution_id' => $data['execution_id'] ?? null,
            'status' => $status,
            'automation_event_id' => $event?->id,
            'node' => $data['node'] ?? null,
            'message' => $data['message'] ?? null,
            'token_id' => $token->getKey(),   // API routes accept Sanctum tokens only (no cookie login)
        ]);

        if ($event !== null && $status === AutomationRunStatus::Success) {
            $event->update(['processed_at' => now()]);
        }
        if ($status === AutomationRunStatus::Error) {
            Log::error('n8n workflow failed', ['workflow' => $run->workflow, 'node' => $run->node, 'execution' => $run->execution_id]);
        }

        return response()->json(['id' => $run->id], 201);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the staff AI assistant (/mcp/staff): only an active staff member with an assistant token gets in.
 * The n8n tokens and customer logins are refused. Every tool call goes to the audit log: who, which tool,
 * and which customer, plan or invoice it was about; never the question or the answer.
 */
class StaffAssistantGuard
{
    public const ABILITY = 'assistant:use';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // A personal token only: a logged-in browser session (Sanctum's "transient token") can do everything, so it is refused here.
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        // @phpstan-ignore instanceof.alwaysTrue (the docblock says PersonalAccessToken; a session gives a TransientToken)
        if (! $user instanceof User || ! $token instanceof PersonalAccessToken || $user->disabled_at !== null || ! $user->isStaff() || ! $token->can(self::ABILITY)) {
            return response()->json(['message' => 'Only staff with an assistant token can use this.'], 403);
        }

        if ($request->json('method') === 'tools/call') {
            $arguments = (array) $request->json('params.arguments', []);
            activity('assistant')->causedBy($user)
                ->withProperties(array_filter([
                    'tool' => (string) $request->json('params.name'),
                    'customer_id' => isset($arguments['customer_id']) && is_numeric($arguments['customer_id']) ? (int) $arguments['customer_id'] : null,
                    'plan_id' => isset($arguments['plan_id']) && is_numeric($arguments['plan_id']) ? (int) $arguments['plan_id'] : null,
                    'invoice' => isset($arguments['invoice_number']) && is_string($arguments['invoice_number']) ? mb_substr($arguments['invoice_number'], 0, 20) : null,
                ]))
                ->log('AI assistant used a tool');
        }

        return $next($request);
    }
}

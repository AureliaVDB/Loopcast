<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutomationEvent;
use App\Models\BankStatement;
use App\Services\Payments\BankStatementImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/bank/imports (ability bank:import): n8n workflow 5 passes on the `bank.uploaded`
 * event it received, and Laravel imports that statement. The answer holds the counts and the
 * mail for finance: no customer names or account numbers.
 *
 * Safe to call twice: a finished statement returns its result, a busy one answers 409.
 */
class BankImportController extends Controller
{
    public function store(Request $request, BankStatementImport $import): JsonResponse
    {
        $data = $request->validate(['event' => ['required', 'uuid']]);

        $event = AutomationEvent::where('uuid', $data['event'])->where('type', 'bank.uploaded')->first();
        $statement = $event?->subject;
        if (! $statement instanceof BankStatement) {
            return response()->json(['message' => 'No uploaded bank statement for this event.'], 404);
        }

        set_time_limit(300);   // a half-year export (about 1,500 lines) takes a while to match
        $statement = $import->run($statement);
        $event->update(['processed_at' => now()]);

        if ($statement->status !== BankStatement::DONE) {
            return response()->json(['message' => 'This statement is being imported right now.', 'status' => $statement->status], 409);
        }

        return response()->json([
            'statement_id' => $statement->id,
            'status' => $statement->status,
            'summary' => $statement->summary,
            'mail' => BankStatementImport::mail($statement),
        ]);
    }
}

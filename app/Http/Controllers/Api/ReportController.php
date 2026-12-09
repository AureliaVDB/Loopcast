<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reports\WeeklyReport;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/reports/weekly (reports:read) for n8n workflow 9: the figures plus the mail, ready to send.
 * Counts and amounts only, never customer data.
 */
class ReportController extends Controller
{
    public function weekly(WeeklyReport $report): JsonResponse
    {
        $figures = $report->build();

        return response()->json($figures + ['mail' => $report->mail($figures)]);
    }
}

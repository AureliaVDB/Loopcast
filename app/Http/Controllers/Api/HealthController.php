<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\HealthCheck;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/health for n8n workflow 7. 200 when the platform works (also "degraded": something needs a look),
 * 503 when a part is down. Behind a token: the answer tells how the platform is built.
 * The public GET /up stays for a simple outside ping (does the web server answer at all?).
 */
class HealthController extends Controller
{
    public function show(HealthCheck $health): JsonResponse
    {
        $result = $health->run();

        return response()->json($result, $result['status'] === 'down' ? 503 : 200);
    }
}

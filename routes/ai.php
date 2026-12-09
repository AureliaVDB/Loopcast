<?php

use App\Http\Middleware\StaffAssistantGuard;
use App\Mcp\Servers\StaffAssistant;
use Laravel\Mcp\Facades\Mcp;

/*
| The staff AI assistant (MCP over HTTP). A personal Sanctum token with the "assistant:use" ability,
| created in /admin > Settings > AI assistant. See docs/mcp.md.
*/
Mcp::web('/mcp/staff', StaffAssistant::class)
    ->middleware(['auth:sanctum', StaffAssistantGuard::class, 'throttle:api']);

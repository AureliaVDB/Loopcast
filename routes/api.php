<?php

use App\Http\Controllers\Api\AutomationRunController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\SupportInboundController;
use App\Http\Middleware\ApiGuard;
use Illuminate\Support\Facades\Route;

/*
| The API n8n uses (prefix /api). Every route needs a Sanctum token AND the ability for that
| route: each workflow's token has only the abilities it needs (App\Services\Automation\AutomationTokens).
| See docs/automation.md.
*/
Route::middleware(['auth:sanctum', ApiGuard::class, 'throttle:api'])->group(function () {
    Route::get('/events/{event}', [EventController::class, 'show'])->middleware('abilities:events:read')->name('api.events.show');
    Route::get('/courses', [CourseController::class, 'index'])->middleware('abilities:courses:read')->name('api.courses.index');
    Route::post('/automation-runs', [AutomationRunController::class, 'store'])->middleware('abilities:runs:write')->name('api.automation-runs.store');
    Route::post('/support/inbound', [SupportInboundController::class, 'store'])->middleware('abilities:tickets:ingest')->name('api.support.inbound');
});

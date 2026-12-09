<?php

use App\Http\Controllers\Api\AutomationRunController;
use App\Http\Controllers\Api\BankImportController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\NewsletterController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SocialDraftController;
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

    Route::post('/billing/run', [BillingController::class, 'run'])->middleware('abilities:billing:run')->name('api.billing.run');
    Route::get('/billing/notices', [BillingController::class, 'notices'])->middleware('abilities:notices:read')->name('api.billing.notices');
    Route::post('/billing/notices/{notice}/sent', [BillingController::class, 'sent'])->middleware('abilities:notices:write')->name('api.billing.notices.sent');
    Route::get('/billing/overdue', [BillingController::class, 'overdue'])->middleware('abilities:billing:read')->name('api.billing.overdue');

    // Workflow 4: draft the social posts for a new lesson
    Route::post('/social/drafts', [SocialDraftController::class, 'store'])->middleware('abilities:social:draft')->name('api.social.drafts');

    // Workflow 5: import an uploaded bank statement
    Route::post('/bank/imports', [BankImportController::class, 'store'])->middleware('abilities:bank:import')->name('api.bank.imports');

    // Workflow 6: newsletter, one batch a minute
    Route::post('/newsletters/send-batch', [NewsletterController::class, 'sendBatch'])->middleware('abilities:newsletter:send')->name('api.newsletters.send-batch');

    // Workflow 7: uptime monitoring
    Route::get('/health', [HealthController::class, 'show'])->middleware('abilities:health:read')->name('api.health');

    // Workflow 9: the weekly KPI report
    Route::get('/reports/weekly', [ReportController::class, 'weekly'])->middleware('abilities:reports:read')->name('api.reports.weekly');
});

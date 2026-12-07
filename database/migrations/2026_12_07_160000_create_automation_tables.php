<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - automation_events: the outbox. A domain event (order.paid, ...) is written here in the same
 *   request, then sent to n8n; failed sends are retried by the scheduler. Nothing is lost when
 *   n8n is down. No personal data is stored: n8n fetches the details through the API.
 * - automation_runs: what n8n reports back (success, or an error from the error workflow), so
 *   staff see failed automations in the panel ("nothing fails silently").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type');                         // order.paid, ...
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('status')->default('pending');   // App\Enums\AutomationEventStatus
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('processed_at')->nullable();  // n8n reported the run as successful
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('workflow');
            $table->string('execution_id')->nullable();
            $table->string('status');                       // App\Enums\AutomationRunStatus
            $table->foreignId('automation_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('node')->nullable();             // where it failed
            $table->text('message')->nullable();
            $table->foreignId('token_id')->nullable();      // which n8n credential reported it
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automation_events');
    }
};

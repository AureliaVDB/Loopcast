<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support tickets, replacing the shared Outlook mailbox (no assignment, double or no answers).
 * - tickets: one question from one person, with category, risk, team, SLA and a draft answer
 * - ticket_messages: the thread: mails in, mails out (receipt, answers), internal notes
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();                                          // shown as T-000123, in every mail subject
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('requester_email');
            $table->string('requester_name')->nullable();
            $table->string('subject');
            $table->string('status')->default('new');              // App\Enums\TicketStatus
            $table->string('category');                            // App\Enums\TicketCategory
            $table->string('category_source')->default('rules');  // rules | ai | staff
            $table->string('team');                                // App\Enums\SupportTeam: who picks it up
            $table->json('risk_flags')->nullable();                // why it looks suspicious; null = nothing found
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('draft')->nullable();                     // suggested answer, never sent without a person
            $table->string('draft_source')->nullable();            // template key or "ai"
            $table->timestamp('received_at');
            $table->timestamp('first_response_due_at');            // 1 working day (the promise in the handbook)
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('legacy_ref')->nullable()->unique();    // support-inbox:17 (import, idempotent)
            $table->json('legacy_answered_by')->nullable();        // the old mailbox: who answered
            $table->timestamps();
            $table->index(['status', 'first_response_due_at']);
            $table->index('requester_email');
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('direction');                           // App\Enums\MessageDirection: in | out | note
            $table->string('kind')->nullable();                    // out: receipt | answer
            $table->string('message_id')->nullable()->unique();    // the mail's Message-ID: no double import, threading
            $table->string('from_email')->nullable();
            $table->string('to_email')->nullable();
            $table->string('subject')->nullable();
            $table->text('body');                                  // plain text only: never render customer HTML
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->index(['ticket_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
    }
};

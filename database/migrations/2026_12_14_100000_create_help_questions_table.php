<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Ask LoopCasts": the questions customers ask the help assistant on the website, and what it answered.
 * The question is stored masked (no e-mail addresses, IBANs, phone or VAT numbers). Deleted after a year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('question');                    // masked
            $table->string('topic', 40);                 // a TicketCategory value
            $table->text('answer')->nullable();          // the AI's short answer; null when the rules answered
            $table->json('course_slugs');                // the courses shown, best first
            $table->string('source', 10);                // ai | rules
            $table->boolean('suggest_support')->default(false);
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();   // sent on to support
            $table->boolean('helpful')->nullable();      // the customer's thumbs up or down
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_questions');
    }
};

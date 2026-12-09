<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Newsletter (workflow 6): who may get it and on what basis, what was written, and who it was sent to.
 * An unsubscribed address keeps only its hash, so it is never mailed or imported again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletters', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('newsletter');   // newsletter | reconfirm (the one-time "do you still want this?" mail)
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20)->default('draft');      // draft | scheduled | sending | sent | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('test_sent_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('send_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('recipients')->nullable();
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'send_at']);
        });

        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable()->unique();        // null once unsubscribed
            $table->char('email_hash', 64)->unique();             // sha256 of the lower-case address
            $table->string('first_name')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);                         // pending | subscribed | unsubscribed
            $table->string('source', 30);                         // import_customer | import_reconfirm | signup | account
            $table->string('token', 64)->unique();                // for the confirm and unsubscribe links
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_note')->nullable();
            $table->date('legacy_added_on')->nullable();
            $table->timestamp('confirm_sent_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->string('unsubscribe_reason', 40)->nullable();
            $table->foreignId('unsubscribed_after_id')->nullable()->constrained('newsletters')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'source']);
        });

        Schema::create('newsletter_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('queued');      // queued | sent | failed | skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['newsletter_id', 'subscriber_id']);
            $table->index(['newsletter_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_deliveries');
        Schema::dropIfExists('subscribers');
        Schema::dropIfExists('newsletters');
    }
};

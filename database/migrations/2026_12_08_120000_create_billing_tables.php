<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renewals and payment reminders (n8n workflow 2), replacing 80-100 manual renewal mails a
 * month, a second reminder that was sent "about half the time", and expired accounts that
 * kept working.
 * - subscriptions.renews: false = the customer stopped it; it runs until its end date, no new invoice
 * - subscriptions.grace_until: access after ends_on while a renewal invoice is still within its term
 * - orders.renews_subscription_id / period_ends_on: a renewal order and the end date paying it gives
 * - billing_notices: every reminder the platform decided to send, and whether n8n sent it
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('renews')->default(true)->after('seats');
            $table->date('grace_until')->nullable()->after('ends_on');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('renews_subscription_id')->nullable()->after('course_id')->constrained('subscriptions')->nullOnDelete();
            $table->date('period_ends_on')->nullable()->after('renews_subscription_id');
            $table->index(['renews_subscription_id', 'period_ends_on']);
        });

        Schema::create('billing_notices', function (Blueprint $table) {
            $table->id();
            $table->string('type');                                // App\Enums\NoticeType
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');          // pending | sent | skipped
            $table->string('skip_reason')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'invoice_id']);                // each reminder once per invoice
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_notices');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('renews_subscription_id');
            $table->dropColumn('period_ends_on');
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['renews', 'grace_until']);
        });
    }
};

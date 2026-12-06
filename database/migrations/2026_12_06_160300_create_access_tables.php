<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may watch what, and until when.
 *  - subscriptions: monthly / yearly / team; ends_on drives renewal reminders and automatic expiry
 *  - subscription_seats: the 5 named seats of a team licence (were Excel cell comments)
 *  - course_purchases: single courses, lifetime access
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('active');   // App\Enums\SubscriptionStatus
            $table->date('starts_on');
            $table->date('ends_on')->nullable();           // monthly: paid-until date; null = unknown (legacy)
            $table->unsignedSmallInteger('seats')->default(1);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'ends_on']);
        });

        Schema::create('subscription_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->date('added_on');
            $table->date('removed_on')->nullable();
            $table->timestamps();
        });
        // One active seat per e-mail per licence (a removed seat may be re-added later).
        DB::statement('CREATE UNIQUE INDEX subscription_seats_active_email ON subscription_seats (subscription_id, email) WHERE removed_on IS NULL');

        Schema::create('course_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_purchases');
        Schema::dropIfExists('subscription_seats');
        Schema::dropIfExists('subscriptions');
    }
};
